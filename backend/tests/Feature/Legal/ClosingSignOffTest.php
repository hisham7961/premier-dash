<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Closing\ChecklistRegistry;
use App\Domain\Legal\Closing\ClosingLifecycle;
use App\Domain\Legal\Closing\ClosingReadiness;
use App\Domain\Legal\Closing\ClosingScope;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\ClosingPeriod;
use App\Models\Company;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SyncCheckpoint;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsBooks;
use Tests\Support\SignsInAfresh;
use Tests\TestCase;

/**
 * Who puts their name to a close, to exactly what, and what takes it away again.
 *
 * Everything goes through the wire and over real books, because the questions are about what the
 * two ends of a signature can do to each other: the person who asked, the person who decides, and
 * the ledger that keeps moving between them.
 */
final class ClosingSignOffTest extends TestCase
{
    use KeepsBooks;
    use RefreshDatabase;
    use SignsInAfresh;

    private const URL = '/api/v1/legal/closing/periods/';

    private Company $company;

    private Company $other;

    private User $closer;

    private User $reviewer;

    private User $approver;

    private User $second;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Kuwait'));
        $this->seedPermissions();
        [, $this->company, $this->other] = $this->seedCompanies();

        $this->openBook($this->company);
        $this->booksRead($this->company, '2026-12-09 22:00:00');
        $this->journalEntry($this->company, '2026-11-02', [['1010', '9000', '0'], ['3000', '0', '9000']], 'bank');
        $this->document($this->company, '2026-11-05', '1000.000', '50.000');

        $here = [(int) $this->company->id];
        // Prepares the period. They may review one as well, and never this one.
        $this->closer = $this->userWith([
            Permissions::LEGAL_VIEW, Permissions::LEGAL_PREPARE_CLOSING, Permissions::LEGAL_REVIEW_CLOSING, Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE, Permissions::FINANCE_VIEW_EXPENSES, Permissions::FINANCE_VIEW_PAYABLES,
            Permissions::FINANCE_VIEW_RECEIVABLES, Permissions::FINANCE_VIEW_BANK_BALANCES,
        ], $here);
        // Reads the figures, and was given the review of these books. Being named is what sends it to them.
        $this->reviewer = $this->userWith([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::LEGAL_REVIEW_CLOSING], $here);
        $this->approver = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_CLOSING], $here);
        // Opening a period again takes two of them.
        $this->second = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_CLOSING], $here);
    }

    // ── The two signatures ────────────────────────────────────────────────────────────

    #[Test]
    public function the_named_reviewer_reviews_and_the_approver_signs(): void
    {
        $id = $this->readyNovember();
        $this->nameTheReviewer($id);

        $this->callAs($this->closer, 'POST', self::URL.$id.'/review')->assertCreated();
        self::assertSame(ClosingLifecycle::IN_REVIEW, $this->period($id)->status);

        $review = $this->decide($this->reviewer, $id, 'review', note: 'Agreed to the statements.')->assertOk()->json('data');

        self::assertSame(ClosingReadiness::REVIEW_RECORDED, $review['state']);
        self::assertSame($this->reviewer->name, $review['approval']['chain'][0]['decided_by']);
        self::assertSame($this->closer->name, $review['approval']['chain'][0]['requested_by']);
        self::assertSame('Agreed to the statements.', $review['approval']['chain'][0]['note']);

        // Whoever does the work asks for the approval. Only the approver can give it.
        $this->callAs($this->closer, 'POST', self::URL.$id.'/approval')->assertCreated();
        $this->decide($this->closer, $id, 'approval')->assertForbidden();
        self::assertSame(ClosingLifecycle::IN_REVIEW, $this->period($id)->status);

        $signed = $this->decide($this->approver, $id, 'approval')->assertOk()->json('data');

        self::assertSame(ClosingReadiness::APPROVAL_RECORDED, $signed['state']);
        self::assertSame(ClosingLifecycle::APPROVED, $this->period($id)->status);
    }

    /** However many periods are signed, the ones still to do are the first on the list. */
    #[Test]
    public function the_list_begins_with_what_is_open_and_names_who_signed_the_rest(): void
    {
        $signed = $this->signedNovember();
        $open = (int) $this->callAs($this->closer, 'POST', self::URL, [
            'company_id' => $this->company->id, 'scope' => ClosingScope::MONTH, 'as_of' => '2026-10-15',
        ])->assertCreated()->json('data.id');

        $answer = $this->callAs($this->closer, 'GET', self::URL)->assertOk()->json();
        [$first, $second] = $answer['data']['periods'];

        self::assertSame([$open, null, 'October 2026', 'أكتوبر 2026'], [$first['id'], $first['approved'], $first['name'], $first['name_ar']]);
        self::assertSame([$signed, $this->approver->name, null], [$second['id'], $second['approved']['by'], $second['open_work']]);
        self::assertNotNull($second['approved']['at']);
        self::assertSame(2, $answer['meta']['total']);
    }

    /** The page offers what the server takes, to whoever it would take it from, and nothing else. */
    #[Test]
    public function what_a_reader_is_offered_is_what_they_may_do_next(): void
    {
        $reader = $this->userWith([Permissions::LEGAL_VIEW], [(int) $this->company->id]);
        $id = $this->readyNovember();
        $this->nameTheReviewer($id);

        self::assertSame(['work', 'request_review', 'ask_exception'], $this->offeredTo($this->closer, $id));
        self::assertCount(count(ChecklistRegistry::forScope(ClosingScope::MONTH)), $this->callAs($this->closer, 'GET', self::URL.$id)->json('data.may.steps'));

        // What is not offered is refused, whoever tries it.
        $this->callAs($this->closer, 'POST', self::URL.$id.'/approval')->assertUnprocessable();

        foreach ([$this->reviewer, $this->approver, $reader] as $person) {
            // An approver may ask that something be accepted as missing. The others may only look.
            self::assertSame($person === $this->approver ? ['ask_exception'] : [], $this->offeredTo($person, $id));

            foreach (['review', 'approval', 'reopening'] as $act) {
                $answer = $this->callAs($person, 'POST', self::URL.$id.'/'.$act, ['reason' => 'Trying']);
                self::assertContains($answer->status(), [403, 422], $act);
            }
        }

        $this->callAs($this->closer, 'POST', self::URL.$id.'/review')->assertCreated();
        // The review is not the closer's to give, though they hold the permission: they prepared it.
        self::assertSame(['work', 'ask_exception'], $this->offeredTo($this->closer, $id));
        self::assertSame('you_prepared_it', $this->callAs($this->closer, 'GET', self::URL.$id)->json('data.waiting.why_not.code'));
        self::assertSame(['decide_review'], $this->offeredTo($this->reviewer, $id));
        self::assertSame(['ask_exception'], $this->offeredTo($this->approver, $id));
        self::assertSame($this->waiting($id)->payload_digest, $this->callAs($this->reviewer, 'GET', self::URL.$id)->json('data.waiting.digest'));

        $this->decide($this->reviewer, $id, 'review')->assertOk();
        self::assertSame(['work', 'request_approval', 'ask_exception'], $this->offeredTo($this->closer, $id));

        $this->callAs($this->closer, 'POST', self::URL.$id.'/approval')->assertCreated();
        self::assertSame(['work', 'ask_exception'], $this->offeredTo($this->closer, $id));
        self::assertSame(['ask_exception', 'decide_approval'], $this->offeredTo($this->approver, $id));
        self::assertSame([], $this->offeredTo($reader, $id));
        self::assertFalse($this->callAs($this->approver, 'GET', self::URL.$id)->json('data.waiting.overtaken'));

        // The books move while the signature is awaited: what waits is about figures that are gone.
        $this->document($this->company, '2026-11-21', '10.000', '0.500');
        self::assertTrue($this->callAs($this->approver, 'GET', self::URL.$id)->json('data.waiting.overtaken'));
    }

    #[Test]
    public function a_signed_period_offers_only_its_reopening(): void
    {
        $id = $this->signedNovember();

        // Whoever finds the mistake asks, and that is often whoever prepared the books.
        self::assertSame(['reopen'], $this->offeredTo($this->closer, $id));
        self::assertSame([], $this->callAs($this->closer, 'GET', self::URL.$id)->json('data.may.steps'));
        self::assertSame(['reopen'], $this->offeredTo($this->approver, $id));

        // Asking opens nothing. Two approvers do, one after the other.
        $this->callAs($this->approver, 'POST', self::URL.$id.'/reopening', ['reason' => 'A late invoice'], freshPassword: true)->assertCreated();
        self::assertSame([], $this->offeredTo($this->closer, $id));
        self::assertSame(['decide_reopening'], $this->offeredTo($this->approver, $id));

        $this->agree($this->approver, $id)->assertOk();
        self::assertSame(ClosingLifecycle::APPROVED, $this->period($id)->status);
        self::assertSame([], $this->offeredTo($this->approver, $id));
        self::assertSame(['decide_second_reopening'], $this->offeredTo($this->second, $id));

        $this->agree($this->second, $id)->assertOk();
        self::assertSame(['work', 'request_review', 'ask_exception'], $this->offeredTo($this->closer, $id));
        self::assertSame(['ask_exception'], $this->offeredTo($this->approver, $id));
    }

    #[Test]
    public function only_the_named_reviewer_or_a_holder_of_the_review_permission_may_review(): void
    {
        $id = $this->readyNovember();
        $twin = $this->userWith([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW], [(int) $this->company->id]);
        $this->nameTheReviewer($id);
        $this->callAs($this->closer, 'POST', self::URL.$id.'/review')->assertCreated();

        // Reads the same figures, and was not given the review.
        $this->decide($twin, $id, 'review')->assertForbidden()->assertJsonPath('problems', ['not_permitted']);

        // Named, and the review was taken from them since.
        $this->loses($this->reviewer, Permissions::LEGAL_REVIEW_CLOSING);
        $this->decide($this->reviewer, $id, 'review')->assertForbidden();

        // Not named, and trusted with every review.
        $anyReview = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_REVIEW_CLOSING], [(int) $this->company->id]);
        $this->decide($anyReview, $id, 'review')->assertOk();
    }

    /** The second person is never of the first one's choosing: an owner gives the review, and naming somebody does not. */
    #[Test]
    public function only_somebody_who_was_given_the_review_can_be_named(): void
    {
        $id = $this->readyNovember();
        $reads = $this->userWith([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW], [(int) $this->company->id]);

        $this->callAs($this->closer, 'PUT', self::URL.$id.'/reviewer', ['reviewer_id' => $reads->id])
            ->assertStatus(422)->assertJsonPath('problems', ['reviewer_may_not_review']);
        self::assertNotContains($reads->id, array_column($this->callAs($this->closer, 'GET', self::URL.$id.'/reviewers')->json('data'), 'id'));

        // Named while they could, and refused once it was taken back: the name alone opens nothing.
        ClosingPeriod::query()->withoutGlobalScopes()->whereKey($id)->update(['reviewer_id' => $reads->id, 'reviewer_assigned_at' => now()]);
        $this->callAs($this->closer, 'POST', self::URL.$id.'/review')->assertCreated();
        $this->decide($reads, $id, 'review')->assertForbidden();
    }

    #[Test]
    public function being_named_reviewer_lets_somebody_review_and_not_approve(): void
    {
        $id = $this->reviewedNovember();
        $this->callAs($this->closer, 'POST', self::URL.$id.'/approval')->assertCreated();

        $this->decide($this->reviewer, $id, 'approval')->assertForbidden();

        // Nor through the approvals page, where the operation alone decides.
        $waiting = $this->waiting($id);
        $this->callAs($this->reviewer, 'POST', '/api/v1/legal/approvals/'.$waiting->id.'/approval', [
            'seen_digest' => $waiting->payload_digest, 'qualification' => 'Accountant',
        ])->assertForbidden();
    }

    #[Test]
    public function somebody_who_cannot_read_the_figures_cannot_be_named(): void
    {
        $id = $this->readyNovember();
        $blind = $this->userWith([Permissions::LEGAL_VIEW], [(int) $this->company->id]);
        $elsewhere = $this->userWith([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW], [(int) $this->other->id]);

        // Nor somebody who is not there at all, and the answer does not tell which of them it was.
        foreach ([$blind->id, $elsewhere->id, (int) User::query()->max('id') + 1] as $person) {
            $this->callAs($this->closer, 'PUT', self::URL.$id.'/reviewer', ['reviewer_id' => $person])
                ->assertStatus(422)->assertJsonPath('problems', ['reviewer_cannot_read_the_figures']);
        }

        $offered = array_column($this->callAs($this->closer, 'GET', self::URL.$id.'/reviewers')->assertOk()->json('data'), 'id');
        self::assertContains($this->reviewer->id, $offered);
        self::assertNotContains($blind->id, $offered);
        self::assertNotContains($elsewhere->id, $offered);
    }

    /** Nobody signs a close until the owner says who may. */
    #[Test]
    public function no_role_ships_with_the_final_approval(): void
    {
        $holders = Role::query()
            ->whereHas('permissions', static fn ($q) => $q->where('key', Permissions::LEGAL_APPROVE_CLOSING))
            ->pluck('key')->all();

        self::assertSame([], array_values(array_diff($holders, ['owner'])));

        // Holding every other approval in the legal section does not include it.
        $id = $this->reviewedNovember();
        $this->callAs($this->closer, 'POST', self::URL.$id.'/approval')->assertCreated();
        $legal = $this->userWith(
            [Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_ACTIONS, Permissions::LEGAL_MANAGE_OBLIGATIONS, Permissions::LEGAL_REVIEW_CLOSING],
            [(int) $this->company->id],
        );
        $this->decide($legal, $id, 'approval')->assertForbidden();
        $this->callAs($legal, 'POST', self::URL.$id.'/reopening', ['reason' => 'x'])->assertForbidden();
    }

    #[Test]
    public function every_signature_asks_for_the_password_again_whichever_page_it_is_given_on(): void
    {
        $id = $this->readyNovember();
        $this->nameTheReviewer($id);
        $this->callAs($this->closer, 'POST', self::URL.$id.'/review')->assertCreated();
        $waiting = $this->waiting($id);
        $body = ['decision' => 'approve', 'seen_digest' => $waiting->payload_digest, 'qualification' => 'Accountant'];

        $this->callAs($this->reviewer, 'POST', self::URL.$id.'/review/decision', $body, freshPassword: false)
            ->assertForbidden()->assertJsonPath('error', 'reauth_required');
        $this->callAs($this->reviewer, 'POST', '/api/v1/legal/approvals/'.$waiting->id.'/approval', $body, freshPassword: false)
            ->assertForbidden()->assertJsonPath('error', 'reauth_required');

        self::assertSame(Approval::PENDING, $waiting->fresh()?->status);
    }

    // ── Bound to exactly what was seen ────────────────────────────────────────────────

    #[Test]
    public function a_decision_on_something_else_than_what_is_waiting_is_a_conflict(): void
    {
        $id = $this->readyNovember();
        $this->nameTheReviewer($id);
        $this->callAs($this->closer, 'POST', self::URL.$id.'/review')->assertCreated();

        $this->callAs($this->reviewer, 'POST', self::URL.$id.'/review/decision', [
            'decision' => 'approve', 'seen_digest' => str_repeat('0', 64), 'qualification' => 'Accountant',
        ])->assertStatus(409)->assertJsonPath('problems', ['digest_mismatch']);

        self::assertSame(Approval::PENDING, $this->waiting($id)->status);
    }

    /** The request says what it said. The books behind it do not, and that is what matters. */
    #[Test]
    public function a_period_that_moved_since_it_was_asked_about_cannot_be_signed(): void
    {
        $id = $this->reviewedNovember();
        $this->callAs($this->closer, 'POST', self::URL.$id.'/approval')->assertCreated();
        $waiting = $this->waiting($id);

        $this->document($this->company, '2026-11-28', '10.000', '0.500');

        $this->decide($this->approver, $id, 'approval')
            ->assertStatus(409)->assertJsonPath('problems', ['state_moved']);

        // The approvals page is the same gate, so it is no way round.
        $this->callAs($this->approver, 'POST', '/api/v1/legal/approvals/'.$waiting->id.'/approval', [
            'seen_digest' => $waiting->payload_digest, 'qualification' => 'Accountant',
        ])->assertStatus(422)->assertJsonPath('problems', ['state_moved']);

        self::assertSame(ClosingLifecycle::IN_REVIEW, $this->period($id)->status);
        self::assertSame(0, $this->audited('legal.closing_approved'));
    }

    /** Nothing a signature covers has changed, and a check that ran before cannot run now. */
    #[Test]
    public function a_period_held_since_it_was_asked_about_cannot_be_signed(): void
    {
        $id = $this->reviewedNovember();
        $this->callAs($this->closer, 'POST', self::URL.$id.'/approval')->assertCreated();

        SyncCheckpoint::query()->where('step_key', 'reconciliations')->delete();

        $this->decide($this->approver, $id, 'approval')
            ->assertStatus(422)->assertJsonPath('problems', ['blocked']);
    }

    #[Test]
    public function a_signature_given_on_the_approvals_page_signs_the_period_too(): void
    {
        $id = $this->reviewedNovember();
        $this->callAs($this->closer, 'POST', self::URL.$id.'/approval')->assertCreated();
        $waiting = $this->waiting($id);

        $this->callAs($this->approver, 'POST', '/api/v1/legal/approvals/'.$waiting->id.'/approval', [
            'seen_digest' => $waiting->payload_digest, 'qualification' => 'Accountant',
        ])->assertOk();

        self::assertSame(ClosingLifecycle::APPROVED, $this->period($id)->status);
        self::assertSame(1, $this->audited('legal.closing_approved'));
    }

    #[Test]
    public function sending_a_period_back_needs_a_reason_and_returns_it_to_work(): void
    {
        $id = $this->readyNovember();
        $this->callAs($this->closer, 'POST', self::URL.$id.'/review')->assertCreated();
        $seen = $this->waiting($id)->payload_digest;

        $this->callAs($this->closer, 'POST', self::URL.$id.'/review/decision', ['decision' => 'refuse', 'seen_digest' => $seen])
            ->assertStatus(422)->assertJsonValidationErrors(['note']);

        $answer = $this->callAs($this->closer, 'POST', self::URL.$id.'/review/decision', [
            'decision' => 'refuse', 'seen_digest' => $seen, 'note' => 'The rent bill is missing.',
        ])->assertOk()->json('data');

        self::assertSame(ClosingLifecycle::IN_PROGRESS, $this->period($id)->status);
        self::assertSame('The rent bill is missing.', $answer['approval']['chain'][0]['note']);
        self::assertSame(1, $this->audited('legal.closing_review_refused'));
        self::assertSame(ClosingReadiness::READY_FOR_REVIEW, $answer['state']);
    }

    // ── Answering for what a check found ──────────────────────────────────────────────

    #[Test]
    public function an_explained_finding_stays_a_finding_and_stops_holding_the_close(): void
    {
        $this->journalEntry($this->company, '2026-11-25', [['1010', '40', '0'], ['4900', '0', '30']], 'bank', 'BNK1/2026/11/7');
        $id = $this->readyNovember();
        $found = $this->finding($id, 'entries_balance');

        self::assertContains('entries_balance', $this->holds($id));
        // A dinar is written with three decimals, on the finding and on the entry behind it.
        self::assertSame([3, 3], [$found['decimals'], $found['evidence'][0]['decimals']]);

        $this->callAs($this->closer, 'PUT', self::URL.$id.'/findings/entries_balance/explanation', [
            'finding_digest' => $found['finding_digest'],
            'explanation' => 'A rounding entry the auditor asked for.',
        ])->assertOk();

        $after = $this->finding($id, 'entries_balance');
        self::assertNotContains('entries_balance', $this->holds($id));
        self::assertSame($found['status'], $after['status']);
        self::assertSame($found['evidence'], $after['evidence']);
        self::assertSame('A rounding entry the auditor asked for.', $after['explanation']['explanation']);
        self::assertSame($this->closer->name, $after['explanation']['explained_by']);

        // The accountant is told how many findings were answered for rather than corrected.
        $this->callAs($this->closer, 'POST', self::URL.$id.'/review')->assertCreated();
        self::assertSame(1, $this->waiting($id)->payload['findings_explained']);

        // Taking it back puts the finding in the way again.
        $this->callAs($this->closer, 'DELETE', self::URL.$id.'/findings/entries_balance/explanation')->assertOk();
        self::assertContains('entries_balance', $this->holds($id));
    }

    /** Whoever reviewed it read these words and this paper. Others take the review with them. */
    #[Test]
    public function the_words_and_the_papers_somebody_reviewed_are_the_ones_that_are_signed(): void
    {
        Storage::fake('local');
        $this->journalEntry($this->company, '2026-11-25', [['1010', '40', '0'], ['4900', '0', '30']], 'bank', 'BNK1/2026/11/7');
        $id = $this->readyNovember();
        $found = $this->finding($id, 'entries_balance');
        $says = fn (string $words): TestResponse => $this->callAs($this->closer, 'PUT', self::URL.$id.'/findings/entries_balance/explanation', [
            'finding_digest' => $found['finding_digest'], 'explanation' => $words,
        ])->assertOk();
        $attaches = fn (string $name): int => (int) $this->actingAs($this->closer)->post(self::URL.$id.'/documents', [
            'file' => UploadedFile::fake()->createWithContent($name, 'Written for this test: '.$name),
        ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
        $state = fn (): string => $this->callAs($this->closer, 'GET', self::URL.$id)->assertOk()->json('data.readiness.state');
        $review = function () use ($id): void {
            $this->callAs($this->closer, 'POST', self::URL.$id.'/review')->assertCreated();
            $this->decide($this->reviewer, $id, 'review')->assertOk();
        };

        $says('A rounding entry the auditor asked for.');
        $letter = $attaches('letter.txt');
        $this->nameTheReviewer($id);
        $review();

        // The same words again are the same words.
        $says('A rounding entry the auditor asked for.');
        self::assertSame(ClosingReadiness::REVIEW_RECORDED, $state());

        $says('Nobody knows what it is.');
        self::assertNotSame(ClosingReadiness::REVIEW_RECORDED, $state());
        $review();

        $this->callAs($this->closer, 'DELETE', '/api/v1/legal/closing/documents/'.$letter)->assertSuccessful();
        self::assertNotSame(ClosingReadiness::REVIEW_RECORDED, $state());
        $review();

        // What the approver read is what they sign, and not what was written meanwhile.
        $this->callAs($this->closer, 'POST', self::URL.$id.'/approval')->assertCreated();
        $says('Something else again.');
        $this->decide($this->approver, $id, 'approval')->assertConflict();
        self::assertNotSame(ClosingLifecycle::APPROVED, $this->period($id)->status);
    }

    /** The words were about one entry. There are two now. */
    #[Test]
    public function an_explanation_does_not_cover_what_the_check_finds_later(): void
    {
        $this->journalEntry($this->company, '2026-11-25', [['1010', '40', '0'], ['4900', '0', '30']], 'bank', 'BNK1/2026/11/7');
        $id = $this->readyNovember();
        $seen = $this->finding($id, 'entries_balance')['finding_digest'];
        $explain = ['finding_digest' => $seen, 'explanation' => 'A rounding entry.'];
        $this->callAs($this->closer, 'PUT', self::URL.$id.'/findings/entries_balance/explanation', $explain)->assertOk();

        $this->journalEntry($this->company, '2026-11-26', [['1010', '90', '0'], ['4900', '0', '10']], 'bank', 'BNK1/2026/11/8');

        $now = $this->finding($id, 'entries_balance');
        self::assertNull($now['explanation']);
        self::assertSame('A rounding entry.', $now['explained_before']['explanation']);
        self::assertContains('entries_balance', $this->holds($id));

        // Nor can the old finding be explained from a screen that has not been refreshed.
        $this->callAs($this->closer, 'PUT', self::URL.$id.'/findings/entries_balance/explanation', $explain)
            ->assertStatus(409)->assertJsonPath('problems', ['finding_changed']);
    }

    #[Test]
    public function a_check_that_could_not_run_cannot_be_explained_away(): void
    {
        SyncCheckpoint::query()->where('step_key', 'reconciliations')->delete();
        $id = $this->readyNovember();
        $unrun = $this->callAs($this->closer, 'GET', self::URL.$id)->json('data.readiness.reconciliation.not_checked');
        self::assertNotSame([], $unrun);

        $this->callAs($this->closer, 'PUT', self::URL.$id.'/findings/'.$unrun[0]['key'].'/explanation', [
            'finding_digest' => str_repeat('a', 64), 'explanation' => 'It is fine.',
        ])->assertStatus(422)->assertJsonPath('problems', ['unknown:finding']);
    }

    #[Test]
    public function explaining_a_finding_costs_what_reading_it_costs(): void
    {
        $this->journalEntry($this->company, '2026-11-25', [['1010', '40', '0'], ['4900', '0', '30']], 'bank');
        $id = $this->readyNovember();
        $seen = $this->finding($id, 'entries_balance')['finding_digest'];
        $blind = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_PREPARE_CLOSING], [(int) $this->company->id]);

        $this->callAs($blind, 'PUT', self::URL.$id.'/findings/entries_balance/explanation', [
            'finding_digest' => $seen, 'explanation' => 'It is fine.',
        ])->assertForbidden();
    }

    // ── What takes a signature away ───────────────────────────────────────────────────

    /** Nobody opens the period, and the list of periods still has to be right about it. */
    #[Test]
    public function a_signed_period_whose_books_moved_goes_back_to_review_without_anybody_opening_it(): void
    {
        $id = $this->signedNovember();
        $approval = Approval::query()->withoutGlobalScopes()->where('operation', ApprovalOperation::CLOSING_APPROVE)->sole();

        // Nothing has moved, so nothing happens.
        $this->recheckAsTheScheduler();
        self::assertSame(ClosingLifecycle::APPROVED, $this->period($id)->status);

        $this->document($this->company, '2026-11-28', '10.000', '0.500');
        $this->recheckAsTheScheduler();

        self::assertSame(ClosingLifecycle::IN_REVIEW, $this->period($id)->status);

        $entry = AuditLog::query()->where('action', 'legal.closing_approval_lapsed')->sole();
        self::assertNull($entry->user_id, 'nobody did this');
        self::assertSame((int) $this->company->id, (int) $entry->company_id);

        // The signature is kept as it was given.
        $kept = $approval->fresh();
        self::assertSame(Approval::APPROVED, $kept?->status);
        self::assertSame($approval->payload_digest, $kept->payload_digest);

        // Running it again finds nothing left to do.
        $this->recheckAsTheScheduler();
        self::assertSame(1, $this->audited('legal.closing_approval_lapsed'));
    }

    /** A person may not do quietly what the books may do by themselves. */
    #[Test]
    public function a_signed_period_is_opened_again_only_by_reopening_it(): void
    {
        $id = $this->signedNovember();

        $this->callAs($this->closer, 'PATCH', self::URL.$id, ['status' => ClosingLifecycle::IN_REVIEW])
            ->assertStatus(422)->assertJsonPath('problems', ['cannot_move:approved:in_review']);
        $this->callAs($this->closer, 'PUT', self::URL.$id.'/reviewer', ['reviewer_id' => null])
            ->assertStatus(422)->assertJsonPath('problems', ['period_is_approved']);
        $this->callAs($this->closer, 'POST', self::URL.$id.'/review')
            ->assertStatus(422)->assertJsonPath('problems', ['period_is_approved']);

        $this->callAs($this->closer, 'POST', self::URL.$id.'/reopening', ['reason' => 'A late supplier bill.'])->assertCreated();
        $this->agree($this->approver, $id)->assertOk();
        self::assertSame(ClosingLifecycle::APPROVED, $this->period($id)->status, 'one approver alone opened it again');
        // The same person is not the second of them.
        $this->agree($this->approver, $id)->assertUnprocessable()->assertJsonPath('problems', ['needs_a_second_person', 'you_signed_first']);

        $this->agree($this->second, $id)->assertOk();
        self::assertSame(ClosingLifecycle::REOPENED, $this->period($id)->status);
        self::assertSame([(int) $this->closer->id, 'A late supplier bill.'], [(int) $this->period($id)->reopened_by, $this->period($id)->reopen_reason]);
    }

    // ── The record of it ──────────────────────────────────────────────────────────────

    #[Test]
    public function every_act_leaves_one_audit_entry_naming_the_company(): void
    {
        $id = $this->signedNovember();
        $this->callAs($this->closer, 'POST', self::URL.$id.'/reopening', ['reason' => 'A late supplier bill.'])->assertCreated();
        $this->agree($this->approver, $id)->assertOk();
        $this->agree($this->second, $id)->assertOk();
        $raised = $this->callAs($this->closer, 'POST', self::URL.$id.'/missing-data', [
            'subject' => 'A bill', 'subject_ar' => 'فاتورة', 'affects' => 'Rent', 'affects_ar' => 'الإيجار',
        ])->assertCreated()->json('data.missing_data.0.id');
        $this->callAs($this->closer, 'POST', '/api/v1/legal/closing/missing-data/'.$raised, ['status' => 'answered', 'answer' => 'It came.'])->assertOk();

        $items = count(ChecklistRegistry::forScope(ClosingScope::MONTH));

        self::assertSame([
            'legal.closing_approved' => 1,
            // The first of the two who let it be opened again. Nothing changed by it.
            'legal.closing_first_signature' => 1,
            'legal.closing_item_completed' => $items,
            'legal.closing_missing_data_answered' => 1,
            'legal.closing_missing_data_raised' => 1,
            'legal.closing_period_opened' => 1,
            'legal.closing_period_reopened' => 1,
            'legal.closing_reopening_asked' => 1,
            'legal.closing_review_recorded' => 1,
            'legal.closing_reviewer_assigned' => 1,
            'legal.closing_stage_requested' => 2,
        ], AuditLog::query()->where('action', 'like', 'legal.closing_%')->orderBy('action')->pluck('action')->countBy()->all());

        self::assertSame(
            [(int) $this->company->id],
            AuditLog::query()->where('action', 'like', 'legal.closing_%')->distinct()->pluck('company_id')->map(intval(...))->all(),
        );
    }

    // ── Fixtures ──────────────────────────────────────────────────────────────────────

    /** November, opened with every step of its checklist done. */
    private function readyNovember(): int
    {
        $id = (int) $this->callAs($this->closer, 'POST', '/api/v1/legal/closing/periods', [
            'company_id' => $this->company->id, 'scope' => ClosingScope::MONTH, 'as_of' => '2026-11-15',
        ])->assertCreated()->json('data.id');

        foreach (array_keys(ChecklistRegistry::forScope(ClosingScope::MONTH)) as $key) {
            $this->callAs($this->closer, 'PUT', self::URL.$id.'/checklist/'.$key)->assertOk();
        }

        return $id;
    }

    private function nameTheReviewer(int $id): void
    {
        $this->callAs($this->closer, 'PUT', self::URL.$id.'/reviewer', ['reviewer_id' => $this->reviewer->id])
            ->assertOk()->assertJsonPath('data.approval.reviewer.id', $this->reviewer->id);
    }

    private function reviewedNovember(): int
    {
        $id = $this->readyNovember();
        $this->nameTheReviewer($id);
        $this->callAs($this->closer, 'POST', self::URL.$id.'/review')->assertCreated();
        $this->decide($this->reviewer, $id, 'review')->assertOk();

        return $id;
    }

    private function signedNovember(): int
    {
        $id = $this->reviewedNovember();
        $this->callAs($this->closer, 'POST', self::URL.$id.'/approval')->assertCreated();
        $this->decide($this->approver, $id, 'approval')->assertOk();

        return $id;
    }

    /** Say yes to whatever is waiting, having seen exactly that. */
    private function decide(User $by, int $id, string $stage, ?string $note = null): TestResponse
    {
        return $this->callAs($by, 'POST', self::URL.$id.'/'.$stage.'/decision', array_filter([
            'decision' => 'approve',
            'seen_digest' => $this->waiting($id)->payload_digest,
            'qualification' => 'Chartered accountant',
            'note' => $note,
        ]));
    }

    /** The same yes on the page where everything that waits is decided, for what has no address of its own. */
    private function agree(User $by, int $id): TestResponse
    {
        $waiting = $this->waiting($id);

        return $this->callAs($by, 'POST', '/api/v1/legal/approvals/'.$waiting->id.'/approval', [
            'seen_digest' => $waiting->payload_digest, 'qualification' => 'Chartered accountant',
        ]);
    }

    private function waiting(int $id): Approval
    {
        return Approval::query()->withoutGlobalScopes()
            ->where('subject_type', ClosingPeriod::class)->where('subject_id', $id)
            ->where('status', Approval::PENDING)->orderByDesc('id')->firstOrFail();
    }

    /** @return list<string> what the page would let this person do */
    private function offeredTo(User $person, int $id): array
    {
        $data = $this->callAs($person, 'GET', self::URL.$id)->assertOk()->json('data');

        return [
            ...array_keys(array_filter($data['may'], static fn (mixed $may): bool => $may === true)),
            ...($data['waiting']['may_decide'] ?? false ? ['decide_'.$data['waiting']['stage']] : []),
        ];
    }

    private function period(int $id): ClosingPeriod
    {
        return ClosingPeriod::query()->withoutGlobalScopes()->findOrFail($id);
    }

    /** @return list<string> */
    private function holds(int $id): array
    {
        return array_column(
            $this->callAs($this->closer, 'GET', self::URL.$id)->assertOk()->json('data.readiness.holding_the_close'),
            'subject',
        );
    }

    /** @return array<string, mixed> */
    private function finding(int $id, string $check): array
    {
        $findings = $this->callAs($this->closer, 'GET', self::URL.$id)->assertOk()->json('data.readiness.reconciliation.findings');

        return collect($findings)->firstWhere('key', $check);
    }

    /** With no request and nobody signed in, which is how the scheduler finds the application. */
    private function recheckAsTheScheduler(): void
    {
        $this->app->instance('request', Request::create('/'));
        $this->app['auth']->forgetGuards();
        $this->artisan('premier:recheck-closes')->assertSuccessful();
    }

    private function loses(User $user, string $permission): void
    {
        $user->permissionOverrides()->detach(Permission::query()->where('key', $permission)->pluck('id')->all());
        $user->refresh();
    }

    private function audited(string $action): int
    {
        return AuditLog::query()->where('action', $action)->count();
    }
}
