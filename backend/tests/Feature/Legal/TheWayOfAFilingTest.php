<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Filings\FilingRegister;
use App\Models\AuditLog;
use App\Models\ClosingPeriod;
use App\Models\Company;
use App\Models\LegalFiling;
use App\Models\LegalFilingArtifact;
use App\Models\LegalFilingSubmission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PreparesFilings;
use Tests\Support\WorksTheQueue;
use Tests\TestCase;

/**
 * A return through its real addresses, from being opened to what the authority said: three people
 * with no more than each of them needs, and nobody else on the way.
 *
 * The authority, its form and every figure are invented. Nothing is sent to anybody.
 */
final class TheWayOfAFilingTest extends TestCase
{
    use PreparesFilings;
    use RefreshDatabase;
    use WorksTheQueue;

    private const RECEIPT = ['submitted_at' => '2026-12-10T08:30:00+03:00', 'submission_reference' => 'FX-REF-77'];

    private const LEARNED = ['outcome' => 'accepted', 'outcome_on' => '2026-12-10', 'source' => 'manual_entry'];

    /** What making the document asks for: the figures are in it, and it leaves as a file. */
    private const PREPARES = [
        Permissions::LEGAL_VIEW, Permissions::TAX_PREPARE_RETURNS, Permissions::REPORTS_EXPORT, Permissions::TAX_EXPORT, Permissions::FINANCE_VIEW,
        Permissions::FINANCE_VIEW_TAX, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::TAX_VIEW_REGISTRATIONS, Permissions::TAX_VIEW_EXPOSURE,
    ];

    /** Whoever answers for a return is shown its figures. */
    private const SEES_FIGURES = [Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::TAX_VIEW_EXPOSURE];

    private User $preparer;

    private User $reviewer;

    private User $approver;

    private User $reader;

    private User $stranger;

    private int $form;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAFilingDesk();
        $this->form = $this->adoptedForm();

        $here = [(int) $this->company->id];
        $this->preparer = $this->userWith(self::PREPARES, $here);
        $this->reviewer = $this->userWith([Permissions::LEGAL_VIEW, Permissions::TAX_PREPARE_RETURNS, ...self::SEES_FIGURES], $here);
        $this->approver = $this->userWith([Permissions::LEGAL_VIEW, Permissions::TAX_APPROVE_RETURNS, ...self::SEES_FIGURES], $here);
        $this->reader = $this->userWith([Permissions::LEGAL_VIEW], $here);
        $this->stranger = $this->userWithEverything([(int) Company::query()->whereKeyNot($this->company->id)->sole()->id]);
    }

    #[Test]
    public function it_goes_from_opened_to_accepted_with_the_very_file_that_was_approved(): void
    {
        $this->signedPeriod($this->owner, $this->company, 'month', '2026-11-30');
        $id = (int) $this->opened()
            ->assertJsonStructure(['data' => ['id', 'version', 'status', 'authority', 'authority_ar', 'period_from', 'period_to', 'readiness', 'lines', 'documents', 'waiting', 'submissions', 'may']])
            ->assertJsonPath('data.status', LegalFiling::DRAFT)->json('data.id');
        $this->assertDatabaseHas('legal_filings', [
            'id' => $id, 'legal_entity_id' => $this->entity->id, 'company_id' => $this->company->id, 'legal_obligation_id' => $this->duty->id,
            'status' => LegalFiling::DRAFT, 'prepared_by' => json_encode([$this->preparer->id]),
        ]);

        $this->on($id, 'answers', ['answers' => ['C1' => 'Fixture Accountant']], method: 'PUT')->assertOk();
        $document = $this->on($id, 'documents', ['format' => 'csv'])->assertCreated()
            ->assertJsonPath('data.documents.0.is_current', true)->assertJsonPath('data.documents.0.is_approved', false)->json('data.documents.0');
        self::assertSame($document['sha256'], $this->lastDocumentOf($id)->content_sha256);
        self::assertStringContainsString('Fixture Accountant', $this->bytesOf($this->lastDocumentOf($id)));

        // Read by a second person and agreed to by a third, each on what they were shown.
        $digest = $this->on($id, 'review')->assertCreated()->assertJsonPath('data.waiting.operation', 'legal.filing.review')->json('data.waiting.digest');
        $this->agrees($id, 'review', $digest, $this->reviewer)->assertOk()->assertJsonPath('data.status', LegalFiling::IN_REVIEW);
        $digest = $this->on($id, 'approval')->assertCreated()->assertJsonPath('data.waiting.operation', 'legal.filing.approve')->json('data.waiting.digest');
        $this->agrees($id, 'approval', $digest, $this->approver)->assertOk()->assertJsonPath('data.status', LegalFiling::APPROVED);

        // A person hands it in and writes that down, and later what came of it.
        $submission = (int) $this->on($id, 'submissions', self::RECEIPT)->assertCreated()
            ->assertJsonPath('data.status', LegalFiling::SUBMITTED)->assertJsonPath('data.submissions.0.channel', 'manual')
            ->assertJsonPath('data.submissions.0.document_id', $document['id'])->json('data.submissions.0.id');
        $this->callAs($this->preparer, 'PUT', self::FILINGS.'/submissions/'.$submission.'/outcome', self::LEARNED)->assertOk()
            ->assertJsonPath('data.status', LegalFiling::ACCEPTED);

        $this->assertDatabaseHas('legal_filings', ['id' => $id, 'status' => LegalFiling::ACCEPTED]);
        $this->assertDatabaseHas('legal_filing_submissions', [
            'id' => $submission, 'legal_filing_id' => $id, 'artifact_id' => $document['id'], 'channel' => 'manual', 'submission_reference' => 'FX-REF-77',
            'submitted_by' => $this->preparer->id, 'outcome' => 'accepted', 'outcome_source' => 'manual_entry', 'outcome_recorded_by' => $this->preparer->id,
        ]);

        $steps = [
            'legal.filing_opened' => $this->preparer, 'legal.filing_answered' => $this->preparer, 'legal.filing_document_made' => $this->preparer,
            'legal.filing_reviewed' => $this->reviewer, 'legal.filing_approved' => $this->approver,
            'legal.filing_submission_recorded' => $this->preparer, 'legal.filing_outcome_recorded' => $this->preparer,
        ];
        self::assertSame(
            array_map(static fn (string $step, User $who): array => [$step, $who->id], array_keys($steps), array_values($steps)),
            AuditLog::query()->whereIn('action', array_keys($steps))->orderBy('id')->get()->map(static fn (AuditLog $entry): array => [$entry->action, $entry->user_id])->all(),
        );
    }

    #[Test]
    public function every_step_is_shut_to_whoever_lacks_its_permission_and_nobody_else_finds_the_return(): void
    {
        $id = (int) $this->opened()->json('data.id');
        $this->on($id, 'answers', ['answers' => ['C1' => 'Fixture Accountant']], method: 'PUT')->assertOk();
        $document = $this->on($id, 'documents', ['format' => 'csv'])->assertCreated()->json('data.documents.0.id');
        $steps = [
            'answers' => ['PUT', ['answers' => ['C1' => 'Somebody else']]], 'documents' => ['POST', ['format' => 'csv']],
            'review' => ['POST', []], 'approval' => ['POST', []], 'submissions' => ['POST', self::RECEIPT],
        ];

        // Whoever approves returns does not prepare them, and whoever prepares one does not approve it.
        foreach ($steps as $step => [$method, $said]) {
            foreach ([$this->reader, $this->approver] as $who) {
                $this->on($id, $step, $said, $who, $method)->assertForbidden()->assertJsonStructure(['error', 'message', 'message_ar']);
            }

            $this->on($id, $step, $said, $this->stranger, $method)->assertNotFound();
        }

        $digest = $this->on($id, 'review')->assertCreated()->json('data.waiting.digest');
        $this->agrees($id, 'review', $digest, $this->reader)->assertForbidden();
        $this->agrees($id, 'review', $digest, $this->approver)->assertForbidden();
        $this->agrees($id, 'review', $digest, $this->stranger)->assertNotFound();
        $this->agrees($id, 'approval', $digest, $this->preparer)->assertForbidden();

        $this->opened($this->reader)->assertForbidden();
        $this->opened($this->stranger)->assertUnprocessable()->assertJsonPath('problems', ['unknown:obligation']);
        self::assertSame(LegalFiling::IN_REVIEW, $this->statusOf($id));
        self::assertSame(1, LegalFiling::query()->withoutGlobalScopes()->count());
        self::assertSame(0, LegalFilingSubmission::query()->withoutGlobalScopes()->count());

        // Reading that there is a return is not reading what is in it.
        $seen = $this->filingSeenBy($this->reader, $id);
        self::assertNull($seen['lines']);
        self::assertNotEmpty($seen['withheld']['ar']);
        $file = self::FILINGS.'/documents/'.$document.'/download';
        $this->callAs($this->reader, 'GET', $file)->assertForbidden();
        $this->callAs($this->stranger, 'GET', $file)->assertNotFound();
        $this->callAs($this->stranger, 'GET', self::FILINGS.'/'.$id)->assertNotFound();
        $this->callAs($this->stranger, 'GET', self::FILINGS)->assertOk()->assertJsonPath('data', []);
    }

    /** Take any one of them away, and there is no document. */
    #[Test]
    public function the_document_is_made_by_whoever_may_read_all_of_it_and_take_it_out(): void
    {
        $id = (int) $this->opened()->json('data.id');
        $this->on($id, 'answers', ['answers' => ['C1' => 'Fixture Accountant']], method: 'PUT')->assertOk();

        foreach (self::PREPARES as $taken) {
            $who = $this->userWith(array_values(array_diff(self::PREPARES, [$taken])), [(int) $this->company->id]);
            $this->on($id, 'documents', ['format' => 'csv'], $who)->assertForbidden();
        }

        $this->assertDatabaseCount('legal_filing_artifacts', 0);
        $this->on($id, 'documents', ['format' => 'csv'])->assertCreated();
        $this->assertDatabaseCount('legal_filing_artifacts', 1);
    }

    /** Nobody opens it, and the register says so all the same. */
    #[Test]
    public function a_worker_takes_back_an_approved_return_when_the_close_under_it_is_reopened(): void
    {
        $id = $this->approvedFiling($this->form);
        $this->reopenPeriod($this->owner, (int) ClosingPeriod::query()->withoutGlobalScopes()->sole()->id, 'A late supplier invoice');
        self::assertSame(LegalFiling::APPROVED, $this->statusOf($id));

        $this->workWaits();
        $this->nobodyIsSignedIn();
        $this->artisan('premier:recheck-filings')->assertSuccessful();
        self::assertSame(['RecheckFiling'], $this->waitingWork());
        self::assertSame(LegalFiling::APPROVED, $this->statusOf($id));

        $this->aWorkerComes();

        self::assertSame(LegalFiling::DRAFT, $this->statusOf($id));
        $entry = AuditLog::query()->where('action', FilingRegister::RETURNED)->sole();
        self::assertSame([null, 'held_by_closes'], [$entry->user_id, $entry->changes['because']]);
        self::assertSame(LegalFiling::DRAFT, $this->filingSeenBy($this->reader, $id)['status']);

        // What was approved may have been handed in before anybody looked, and is written down as that. What says something else is not.
        $this->on($id, 'answers', ['answers' => ['C1' => 'Another Accountant']], method: 'PUT')->assertOk();
        $this->on($id, 'documents', ['format' => 'csv'])->assertCreated();
        $made = (int) LegalFilingArtifact::query()->withoutGlobalScopes()->where('legal_filing_id', $id)->max('id');
        $this->on($id, 'submissions', ['document_id' => $made] + self::RECEIPT)->assertUnprocessable()->assertJsonPath('problems', ['not_approved']);
    }

    private function opened(?User $by = null): TestResponse
    {
        $answer = $this->callAs($by ?? $this->preparer, 'POST', self::FILINGS, [
            'legal_obligation_id' => $this->duty->id, 'authority_id' => $this->authority->id, 'form_definition_id' => $this->form,
        ]);

        return $by === null ? $answer->assertCreated() : $answer;
    }

    /** @param  array<string, mixed>  $said */
    private function on(int $filing, string $step, array $said = [], ?User $by = null, string $method = 'POST'): TestResponse
    {
        return $this->callAs($by ?? $this->preparer, $method, self::FILINGS.'/'.$filing.'/'.$step, $said);
    }

    private function agrees(int $filing, string $stage, string $digest, User $who): TestResponse
    {
        return $this->on($filing, $stage.'/decision', ['decision' => 'approve', 'qualification' => 'Tax agent', 'seen_digest' => $digest], $who);
    }
}
