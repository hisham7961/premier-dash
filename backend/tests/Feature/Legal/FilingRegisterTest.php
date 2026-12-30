<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Filings\FilingReadiness;
use App\Domain\Legal\Filings\FilingRegister;
use App\Domain\Support\ArtifactClass;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\ClosingPeriod;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\LegalFiling;
use App\Models\LegalFilingArtifact;
use App\Models\LegalFormDefinition;
use App\Models\LegalRuleVersion;
use App\Models\ReportExport;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Reporting\RequiresPdfToolchain;
use Tests\Support\PreparesFilings;
use Tests\TestCase;

/**
 * A filing from the day it is opened to its final approval.
 *
 * What is tested is what the approval rests on: every reason it is held, the file it was given to,
 * and that neither can change underneath it without the filing going back to a draft.
 */
final class FilingRegisterTest extends TestCase
{
    use PreparesFilings;
    use RefreshDatabase;
    use RequiresPdfToolchain;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAFilingDesk();
    }

    // ── Opening one ───────────────────────────────────────────────────────────────────

    #[Test]
    public function a_filing_is_opened_for_a_duty_with_an_authority_that_can_take_it(): void
    {
        $id = (int) $this->opening()->assertCreated()->json('data.id');
        $row = $this->callAs($this->owner, 'GET', self::FILINGS.'?legal_entity_id='.$this->entity->id)->assertOk()->json();

        self::assertSame([$id], array_column($row['data'], 'id'));
        self::assertSame(
            ['draft', 1, 'Fixture Tax Authority', 'هيئة الضرائب التجريبية', '2026-11-01', '2026-11-30', null],
            array_map(static fn (string $key) => $row['data'][0][$key], ['status', 'version', 'authority', 'authority_ar', 'period_from', 'period_to', 'form']),
        );
        self::assertFalse($row['meta']['sending_is_open']);

        // Once for a duty and a period. What comes after it is an amendment of it.
        $this->opening()->assertUnprocessable()->assertJsonPath('problems', ['already_open']);

        // An authority somewhere else does not take this duty, and a duty has its own period.
        $elsewhere = $this->authorityIn($this->placeCalled('YY', 'country', 'Elsewhere', 'مكان آخر'), 'ELSE');
        $duty = $this->dutyIn($this->jurisdiction, from: '2026-10-01', to: '2026-10-31');
        $this->opening(['legal_obligation_id' => $duty->id, 'authority_id' => $elsewhere->id, 'period_from' => '2026-10-02'])
            ->assertUnprocessable()->assertJsonPath('problems', ['unknown:authority', 'period_not_the_obligations']);
    }

    /** The next one to hand in heads the register, whatever the list is narrowed to. */
    #[Test]
    public function what_is_due_next_comes_first_and_what_was_handed_in_last(): void
    {
        $filed = $this->approvedFiling();
        $this->handedIn($filed)->assertCreated();
        $form = LegalFormDefinition::query()->sole()->id;
        $due = function (string $from, string $to, string $on) use ($form): int {
            $duty = $this->dutyIn($this->jurisdiction, from: $from, to: $to);
            // A date is a rule's to give. This one stands in for it.
            DB::table('legal_obligations')->where('id', $duty->id)->update([
                'due_on' => $on, 'due_rule_version_id' => LegalRuleVersion::query()->value('id'), 'due_timezone' => 'Asia/Kuwait',
            ]);

            return (int) $this->opening(['legal_obligation_id' => $duty->id, 'form_definition_id' => $form])->assertCreated()->json('data.id');
        };
        $undated = (int) $this->opening(['legal_obligation_id' => $this->dutyIn($this->jurisdiction, from: '2026-12-01', to: '2026-12-31')->id])->assertCreated()->json('data.id');
        $later = $due('2026-10-01', '2026-10-31', '2027-01-20');
        $sooner = $due('2026-09-01', '2026-09-30', '2026-12-01');

        $register = $this->callAs($this->owner, 'GET', self::FILINGS)->assertOk()->json();
        self::assertSame([$sooner, $later, $undated, $filed], array_column($register['data'], 'id'));
        self::assertSame([$sooner, '2026-12-01', 'September 2026'], [$register['meta']['next']['id'], $register['meta']['next']['due_on'], $register['meta']['next']['period']]);

        $narrowed = $this->callAs($this->owner, 'GET', self::FILINGS.'?status=submitted')->assertOk()->json();
        self::assertSame([[$filed], $sooner], [array_column($narrowed['data'], 'id'), $narrowed['meta']['next']['id']]);
    }

    /** Two duties in two places, each with its own authority and the country's as well. */
    #[Test]
    public function the_choices_offered_are_the_ones_opening_accepts(): void
    {
        $north = $this->placeCalled('ZZ-N', 'state', 'Northshire', 'الشمال', $this->jurisdiction);
        $south = $this->placeCalled('ZZ-S', 'state', 'Southshire', 'الجنوب', $this->jurisdiction);
        $northern = $this->authorityIn($north, 'NTA', 'Northern Revenue');
        $this->authorityIn($south, 'STA', 'Southern Revenue');
        $inTheNorth = $this->dutyIn($north);
        $this->dutyIn($south);
        $this->dutyIn($this->jurisdiction, from: '2026-09-01', to: '2026-09-30', applies: 'no');
        $form = $this->adoptedForm();
        // It came into use after this period, so it is not a form of this period.
        $this->adoptedForm(with: ['version' => '2027.1', 'effective_from' => '2026-12-01']);

        $options = $this->callAs($this->owner, 'GET', '/api/v1/legal/entities/'.$this->entity->id.'/filing-options')->assertOk()->json('data');

        self::assertFalse($options['planned']);
        self::assertSame([(int) $this->company->id], array_column($options['books'], 'id'));
        // The one that does not apply is not offered.
        self::assertCount(3, $options['obligations']);

        $offered = collect($options['obligations'])->firstWhere('id', $inTheNorth->id);
        self::assertSame(['Northern Revenue', 'Fixture Tax Authority'], array_column($offered['authorities'], 'name'));
        self::assertSame([$form], array_column($offered['authorities'][1]['forms'], 'id'));

        $this->opening(['legal_obligation_id' => $inTheNorth->id, 'authority_id' => $northern->id])->assertCreated();
    }

    /** One that is not on Odoo files from its own books, and what their entries do not say is typed by hand. */
    #[Test]
    public function an_entity_that_is_not_on_odoo_files_from_its_own_books(): void
    {
        // Only an owner sees an entity that no company is linked to.
        $owner = $this->userWith([], [], true);
        $planned = $this->entityCalled('Not formed yet', ['kind' => 'planned']);
        $duty = $this->dutyIn($this->jurisdiction, $planned);
        $this->opening(['legal_obligation_id' => $duty->id], $owner)->assertUnprocessable()->assertJsonPath('problems', ['entity_is_planned']);

        $bare = $this->entityCalled('Formed and not connected', ['functional_currency' => 'KWD']);
        $duty = $this->dutyIn($this->jurisdiction, $bare);
        $books = $this->callAs($owner, 'GET', '/api/v1/legal/entities/'.$bare->id.'/filing-options')->assertOk()->json('data.books');
        self::assertSame([[null, 'Formed and not connected']], array_map(static fn (array $one): array => [$one['id'], $one['name']], $books));

        // A company's books are no books of an entity that it is not linked to.
        $this->opening(['legal_obligation_id' => $duty->id, 'company_id' => $this->company->id], $owner)
            ->assertUnprocessable()->assertJsonPath('problems', ['unknown:company']);

        $filing = $this->opening(['legal_obligation_id' => $duty->id], $owner)->assertCreated()->json('data');
        self::assertSame([null, 'Formed and not connected'], [$filing['company_id'], $filing['company']]);

        // No entry was ever kept: the lines are unknown, never nought, and a person may type them.
        $lines = array_column($filing['lines'], null, 'key');
        self::assertSame([['unavailable', null, true], ['unavailable', null, false]], array_map(
            static fn (string $key): array => [$lines[$key]['state'], $lines[$key]['value'], $lines[$key]['may_be_typed']], ['output_tax_recorded', 'net_tax_recorded'],
        ));
        self::assertNotSame($lines['output_tax_recorded']['why'], $lines['output_tax_recorded']['why_ar']);

        $answers = self::FILINGS.'/'.$filing['id'].'/answers';
        $this->callAs($owner, 'PUT', $answers, ['answers' => ['net_tax_recorded' => '1']])
            ->assertUnprocessable()->assertJsonPath('problems', ['not_typed_here:net_tax_recorded']);
        $this->callAs($owner, 'PUT', $answers, ['answers' => ['output_tax_recorded' => '45.0001']])
            ->assertUnprocessable()->assertJsonPath('problems', ['answer_not_readable:output_tax_recorded']);
        $typed = $this->callAs($owner, 'PUT', $answers, ['answers' => ['output_tax_recorded' => '45', 'input_tax_recorded' => '6']])->assertOk()->json('data.lines');
        $lines = array_column($typed, null, 'key');

        self::assertSame(['45.000', '6.000', '39.000'], array_map(static fn (string $key) => $lines[$key]['value'], ['output_tax_recorded', 'input_tax_recorded', 'net_tax_recorded']));
        self::assertStringStartsWith('Typed by hand.', $lines['output_tax_recorded']['basis']);
        self::assertStringStartsWith('مكتوب يدوياً.', $lines['output_tax_recorded']['basis_ar']);

        // Somebody with a company and no word about this entity is not told that it is there.
        $this->callAs($this->owner, 'GET', self::FILINGS.'/'.$filing['id'])->assertNotFound();
    }

    /** Two sets of books are two filings. Nothing here adds them together to make one. */
    #[Test]
    public function an_entity_with_two_sets_of_books_says_which_ones_it_files(): void
    {
        $second = $this->anotherBookOf($this->entity);
        $both = $this->userWithEverything([(int) $this->company->id, (int) $second->id]);
        $across = fn (array $with) => $this->callAs($both, 'POST', $this->acrossCompanies(self::FILINGS), [
            'legal_obligation_id' => $this->duty->id, 'authority_id' => $this->authority->id, ...$with,
        ]);

        $across([])->assertUnprocessable()->assertJsonPath('problems', ['name_the_books']);
        $across(['company_id' => $second->id])->assertCreated()->assertJsonPath('data.company_id', (int) $second->id);
        $across(['company_id' => $this->company->id])->assertCreated();

        // Granted, and not among the ones this reader is looking at.
        $this->callAs($both, 'POST', self::FILINGS.'?companies='.$this->company->id, [
            'legal_obligation_id' => $this->duty->id, 'authority_id' => $this->authority->id, 'company_id' => $second->id,
        ])->assertUnprocessable()->assertJsonPath('problems', ['company_not_chosen']);

        // Each reader sees the filings of the books they hold.
        $listed = $this->callAs($this->owner, 'GET', self::FILINGS)->assertOk()->json('data');
        self::assertSame([(int) $this->company->id], array_column($listed, 'company_id'));
    }

    // ── What holds it ─────────────────────────────────────────────────────────────────

    /** Every reason, in words, and never a score. */
    #[Test]
    public function a_filing_names_everything_that_holds_it(): void
    {
        $id = (int) $this->opening(['form_definition_id' => $this->adoptedForm($this->fields([
            ['key' => 'D1', 'label' => 'Stamp duty', 'label_ar' => 'رسم الطوابع', 'type' => 'money', 'source' => 'none', 'from' => null, 'required' => true],
        ]))])->assertCreated()->json('data.id');

        $filing = $this->filingSeenBy($this->owner, $id);
        $checks = array_column($filing['readiness']['checks'], null, 'key');

        self::assertSame('held', $filing['readiness']['state']);
        self::assertSame(['fields', 'document', 'validation', 'closes'], $filing['readiness']['holding']);
        self::assertSame(['unanswered:C1', 'unmapped:D1'], array_column($checks['fields']['reasons'], 'code'));
        self::assertSame(['no_document'], array_column($checks['document']['reasons'], 'code'));
        self::assertSame(['No close has been opened for November 2026.'], array_column($checks['closes']['reasons'], 'message'));
        self::assertSame(['لم يُفتح إقفال لدفاتر نوفمبر 2026.'], array_column($checks['closes']['reasons'], 'message_ar'));

        // The figures are there with it, and the ones a rule gave say how.
        $lines = array_column($filing['lines'], null, 'key');
        self::assertSame(['FIX-100200300', '45.000', '6.000', '39.000', null, null], array_map(static fn (string $key) => $lines[$key]['value'], ['A1', 'B1', 'B2', 'B3', 'C1', 'D1']));
        self::assertSame(['Not filled in', 'Unmapped'], [$lines['C1']['state_label'], $lines['D1']['state_label']]);

        $said = json_encode($filing['readiness'], JSON_THROW_ON_ERROR);
        self::assertDoesNotMatchRegularExpression('/"(score|percent|percentage|progress)"|\d\s?%/', $said);

        foreach (['review', 'approval'] as $stage) {
            $this->asked($id, $stage)->assertUnprocessable();
        }

        self::assertSame(0, Approval::query()->withoutGlobalScopes()->forSubject(LegalFiling::class, $id)->count());
    }

    /** One figure nobody can settle holds the whole filing, and no file prints a nought for it. */
    #[Test]
    public function a_period_with_one_unknown_is_not_ready(): void
    {
        $form = $this->adoptedForm();
        // Nothing says what share of a tax on purchases comes back in a year with no approved rule.
        $duty = $this->dutyIn($this->jurisdiction, from: '2025-11-01', to: '2025-11-30');
        $old = $this->adoptedForm(with: ['version' => '2025.1', 'effective_from' => '2025-01-01', 'effective_to' => '2025-12-31']);
        $id = (int) $this->opening(['legal_obligation_id' => $duty->id, 'form_definition_id' => $old])->assertCreated()->json('data.id');

        $filing = $this->filingSeenBy($this->owner, $id);
        $net = array_column($filing['lines'], null, 'key')['B3'];
        self::assertSame(['unavailable', null], [$net['state'], $net['value']]);
        self::assertContains('fields', $filing['readiness']['holding']);

        $refused = $this->made($id)->assertUnprocessable();
        self::assertContains('unavailable:B3', $refused->json('problems'));
        self::assertStringContainsString('Net tax: ', implode(' ', array_column($refused->json('details'), 'en')));
        self::assertSame(0, ReportExport::query()->withoutGlobalScopes()->count());

        // A form of another year is not used for it.
        $this->callAs($this->owner, 'PATCH', self::FILINGS.'/'.$id, ['form_definition_id' => $form])
            ->assertUnprocessable()->assertJsonPath('problems', ['form_not_for_this_period']);
    }

    /** A review can be asked for while the books are still being closed. The last word cannot. */
    #[Test]
    public function an_approval_waits_for_the_books_to_be_closed_and_signed(): void
    {
        $id = $this->reviewedFiling();
        $refused = $this->asked($id, 'approval')->assertUnprocessable();
        self::assertSame(['held_by_closes'], $refused->json('problems'));

        // Being closed is not closed.
        $period = $this->openedPeriod($this->owner, $this->company, 'month', '2026-11-30');
        $reasons = collect($this->filingSeenBy($this->owner, $id)['readiness']['checks'])->firstWhere('key', 'closes')['reasons'];
        self::assertSame(['close_not_approved'], array_column($reasons, 'code'));
        $this->asked($id, 'approval')->assertUnprocessable();

        $this->callAs($this->owner, 'POST', '/api/v1/legal/closing/periods/'.$period.'/reopening', ['reason' => 'Not signed yet'])->assertUnprocessable();
    }

    /** A return of three months says how far the books of each of them are. */
    #[Test]
    public function each_part_of_the_period_that_is_not_closed_is_named(): void
    {
        $duty = $this->dutyIn($this->jurisdiction, from: '2026-10-01', to: '2026-12-31');
        $this->openedPeriod($this->owner, $this->company, 'month', '2026-10-31');
        $this->openedPeriod($this->owner, $this->company, 'month', '2026-11-30');

        $filing = $this->opening(['legal_obligation_id' => $duty->id])->assertCreated()->json('data');
        $said = array_column(collect($filing['readiness']['checks'])->firstWhere('key', 'closes')['reasons'], 'message');

        self::assertCount(3, $said);
        self::assertStringStartsWith('The close of October 2026 is not approved.', $said[0]);
        self::assertStringStartsWith('The close of November 2026 is not approved.', $said[1]);
        self::assertSame('No close has been opened for December 2026.', $said[2]);
        self::assertSame(['October 2026' => true, 'November 2026' => true], array_column($filing['readiness']['closes'], 'holds', 'name'));
        self::assertSame(['October to December 2026', 'أكتوبر إلى ديسمبر 2026'], [$filing['period'], $filing['period_ar']]);
    }

    // ── What was approved ─────────────────────────────────────────────────────────────

    #[Test]
    public function an_approval_names_the_file_it_was_given_to(): void
    {
        $id = $this->approvedFiling();
        $document = $this->lastDocumentOf($id);
        $filing = $this->filingSeenBy($this->owner, $id);

        self::assertSame(['approved', 'ready_to_submit'], [$filing['status'], $filing['readiness']['state']]);
        self::assertSame(hash('sha256', $this->bytesOf($document)), $document->content_sha256);

        $approval = Approval::query()->withoutGlobalScopes()->where('operation', 'legal.filing.approve')->sole();
        self::assertSame($document->content_sha256, $approval->payload['content_sha256']);
        self::assertSame($document->content_sha256, $approval->subject_version);
        self::assertSame('Tax agent', $approval->decider_qualification);
        // Whoever may see the request and not the books learns no amount from it.
        self::assertStringNotContainsString('39.000', json_encode($approval->payload, JSON_THROW_ON_ERROR));

        self::assertSame([true, true], [$filing['documents'][0]['is_current'], $filing['documents'][0]['is_approved']]);
        self::assertSame([true, true], array_column($filing['requests'], 'stands'));
    }

    /** Making the document again makes another document, and the approval was not of that one. */
    #[Test]
    public function making_the_document_again_takes_the_approval_away(): void
    {
        $id = $this->approvedFiling();
        $first = $this->lastDocumentOf($id);
        $this->travel(1)->minutes();
        $this->made($id, 'json')->assertCreated()->assertJsonPath('data.status', 'draft');

        $filing = $this->filingSeenBy($this->owner, $id);
        self::assertSame('ready_for_review', $filing['readiness']['state']);
        self::assertSame([false, false], array_column($filing['requests'], 'stands'));
        // The first one is still there, still approved, and no longer the one the filing stands on.
        self::assertNotNull(LegalFilingArtifact::query()->withoutGlobalScopes()->find($first->id));
        self::assertSame([[true, false], [false, true]], array_map(static fn (array $one): array => [$one['is_current'], $one['is_approved']], $filing['documents']));
    }

    #[Test]
    public function a_file_that_is_not_the_one_that_was_made_cannot_be_approved(): void
    {
        $this->signedPeriod($this->owner, $this->company, 'month', '2026-11-30');
        $id = $this->reviewedFiling();
        $this->asked($id, 'approval')->assertCreated();

        // Nobody can approve on a fingerprint other than the one that was asked about.
        $this->decided($id, 'approval', ['seen_digest' => str_repeat('a', 64)])->assertConflict()->assertJsonPath('problems', ['digest_mismatch']);

        // And the bytes are read again at the moment of the decision.
        $path = (string) $this->exportOf($this->lastDocumentOf($id))->file_path;
        Storage::disk((string) config('premier.exports.disk'))->append($path, 'one more line');
        $this->decided($id, 'approval')->assertConflict()->assertJsonPath('problems', ['document_changed']);

        self::assertSame('in_review', $this->statusOf($id));
        self::assertSame(['document'], $this->filingSeenBy($this->owner, $id)['readiness']['holding']);
    }

    /** An entry posted in November after the document was made. */
    #[Test]
    public function figures_that_moved_send_an_approved_filing_back(): void
    {
        $id = $this->approvedFiling();
        $this->document($this->company, '2026-11-25', '200.000', '10.000');

        $filing = $this->filingSeenBy($this->owner, $id);
        self::assertTrue($filing['readiness']['figures_moved']);
        self::assertContains('document', $filing['readiness']['holding']);
        // What the document says is still there beside what the books say now.
        $sales = array_column($filing['lines'], null, 'key')['B1'];
        self::assertSame(['55.000', '45.000'], [$sales['value'], $sales['differs_from']['value']]);

        // The register says so as well, for whoever does not open it.
        $this->lookedAtOnTheHour();
        self::assertSame('draft', $this->statusOf($id));

        $entry = AuditLog::query()->where('action', FilingRegister::RETURNED)->sole();
        self::assertNull($entry->user_id);
        self::assertSame('held_by_document', $entry->changes['because']);
    }

    #[Test]
    public function a_refusal_gives_the_work_back_with_the_reason(): void
    {
        $id = $this->filledFiling();
        $this->made($id)->assertCreated();
        $this->asked($id, 'review')->assertCreated();
        // One question at a time.
        $this->asked($id, 'review')->assertUnprocessable()->assertJsonPath('problems', ['already_waiting']);

        $this->decided($id, 'review', ['decision' => 'refuse'])->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->decided($id, 'review', ['decision' => 'refuse', 'note' => 'The declarant has left the company.'])
            ->assertOk()->assertJsonPath('data.status', 'draft')->assertJsonPath('data.requests.0.note', 'The declarant has left the company.');

        // Asked again about the very same file, and granted this time.
        $this->asked($id, 'review')->assertCreated();
        $this->decided($id, 'review')->assertOk()->assertJsonPath('data.status', 'in_review');
    }

    /** What a person typed is part of what was signed. */
    #[Test]
    public function changing_an_answer_takes_the_filing_back_to_a_draft(): void
    {
        $id = $this->reviewedFiling();
        $this->callAs($this->owner, 'PUT', self::FILINGS.'/'.$id.'/answers', ['answers' => ['C1' => 'Somebody else']])
            ->assertOk()->assertJsonPath('data.status', 'draft');

        // The trail says which field, and not what was typed into it.
        $entry = AuditLog::query()->where('action', FilingRegister::ANSWERED)->latest('id')->firstOrFail();
        self::assertSame(['C1'], $entry->changes['fields']);
        self::assertStringNotContainsString('Somebody else', json_encode($entry->getAttributes(), JSON_THROW_ON_ERROR));

        $this->callAs($this->owner, 'PUT', self::FILINGS.'/'.$id.'/answers', ['answers' => ['B1' => '1.000', 'Z9' => 'x']])
            ->assertUnprocessable()->assertJsonPath('problems', ['answer_unknown:B1', 'answer_unknown:Z9']);
    }

    // ── Who ───────────────────────────────────────────────────────────────────────────

    #[Test]
    public function whoever_may_not_read_the_figures_is_told_so_and_shown_none(): void
    {
        $id = $this->filledFiling();
        $this->made($id)->assertCreated();
        $document = $this->lastDocumentOf($id);
        $clerk = $this->userWith([Permissions::LEGAL_VIEW, Permissions::TAX_PREPARE_RETURNS], [(int) $this->company->id]);

        $seen = $this->filingSeenBy($clerk, $id);
        self::assertNull($seen['lines']);
        self::assertNotEmpty($seen['withheld']['ar']);
        self::assertTrue($seen['documents'][0]['withheld']);
        self::assertNull($seen['documents'][0]['download_url']);
        self::assertFalse($seen['may']['make_document']);
        foreach (['45.000', '6.000', '39.000'] as $amount) {
            self::assertStringNotContainsString($amount, json_encode($seen, JSON_THROW_ON_ERROR));
        }

        $this->callAs($clerk, 'GET', self::FILINGS.'/documents/'.$document->id.'/download')->assertForbidden();
        $this->callAs($clerk, 'POST', self::FILINGS.'/'.$id.'/documents', ['format' => 'csv'])
            ->assertForbidden()->assertJsonPath('problems', ['not_permitted']);
    }

    #[Test]
    public function each_act_asks_for_its_own_permission_and_a_signature_for_the_password(): void
    {
        $id = $this->filledFiling();
        $this->made($id)->assertCreated();
        $reader = $this->userWith([Permissions::LEGAL_VIEW], [(int) $this->company->id]);
        $this->callAs($reader, 'POST', self::FILINGS.'/'.$id.'/review')->assertForbidden();
        $this->callAs($reader, 'POST', self::FILINGS.'/'.$id.'/submissions', [])->assertForbidden();

        $this->asked($id, 'review')->assertCreated();
        $this->callAs($this->owner, 'POST', self::FILINGS.'/'.$id.'/review/decision', ['decision' => 'approve', 'seen_digest' => str_repeat('0', 64)], freshPassword: false)
            ->assertForbidden()->assertJsonPath('error', 'reauth_required');

        // Reviewing one is not approving one.
        $reviewer = $this->userWith([Permissions::LEGAL_VIEW, Permissions::TAX_PREPARE_RETURNS], [(int) $this->company->id]);
        $this->decided($id, 'approval', by: $reviewer)->assertForbidden();
    }

    /** One business never reads another's filings, whichever way it asks. */
    #[Test]
    public function a_filing_stays_with_its_own_books(): void
    {
        $id = $this->filledFiling();
        $this->made($id)->assertCreated();
        $document = $this->lastDocumentOf($id);
        $other = Company::query()->whereKeyNot($this->company->id)->firstOrFail();
        $stranger = $this->userWithEverything([(int) $other->id]);

        self::assertSame([], $this->callAs($stranger, 'GET', self::FILINGS)->assertOk()->json('data'));
        $this->callAs($stranger, 'GET', self::FILINGS.'/'.$id)->assertNotFound();
        $this->callAs($stranger, 'GET', self::FILINGS.'/documents/'.$document->id.'/download')->assertNotFound();
        $this->callAs($stranger, 'POST', self::FILINGS.'/'.$id.'/review')->assertNotFound();
        $this->callAs($stranger, 'GET', '/api/v1/legal/entities/'.$this->entity->id.'/filing-options')->assertNotFound();

        // And the database keeps a document with the filing it was made for.
        $this->expectException(QueryException::class);
        DB::table('legal_filings')->where('id', $id)->update(['company_id' => null]);
    }

    /** The books went to somebody else. Whoever reads them now has no claim on what was filed before. */
    #[Test]
    public function a_filing_stays_with_its_entity_when_the_books_leave_it(): void
    {
        $id = $this->filledFiling();
        $reader = $this->userWithEverything([(int) $this->company->id]);
        $this->callAs($reader, 'GET', self::FILINGS.'/'.$id)->assertOk();

        LegalEntityCompany::query()->withoutLegalEntityScope()->where('company_id', '=', $this->company->id)->delete();
        $this->link($this->entityCalled('Whoever took them over'), $this->company);

        $this->callAs($reader, 'GET', self::FILINGS.'/'.$id)->assertNotFound();
        self::assertSame([], $this->callAs($reader, 'GET', self::FILINGS)->assertOk()->json('data'));
    }

    // ── Another version of one that was handed in ─────────────────────────────────────

    #[Test]
    public function an_amendment_is_another_filing_and_the_first_one_stays_as_it_was(): void
    {
        $id = $this->approvedFiling();
        $this->callAs($this->owner, 'POST', self::FILINGS.'/'.$id.'/amendments', ['reason' => 'Too soon'])
            ->assertUnprocessable()->assertJsonPath('problems', ['not_filed_yet']);
        $this->handedIn($id)->assertCreated();
        $before = LegalFiling::query()->withoutGlobalScopes()->findOrFail($id)->getAttributes();
        $document = $this->lastDocumentOf($id);
        $bytes = $this->bytesOf($document);

        // The books move after it was handed in. The filing says what was handed in, and what differs.
        $this->document($this->company, '2026-11-25', '200.000', '10.000');
        $filing = $this->filingSeenBy($this->owner, $id);
        self::assertSame('as_filed', $filing['lines_are']);
        self::assertSame(['45.000', '55.000'], [
            array_column($filing['lines'], null, 'key')['B1']['value'], array_column($filing['lines'], null, 'key')['B1']['differs_from']['value'],
        ]);

        $next = (int) $this->callAs($this->owner, 'POST', self::FILINGS.'/'.$id.'/amendments', ['reason' => 'An invoice was posted late.'])
            ->assertCreated()->json('data.id');

        $amendment = $this->filingSeenBy($this->owner, $next);
        self::assertSame([2, $id, 'An invoice was posted late.', 'draft'], [$amendment['version'], $amendment['supersedes_id'], $amendment['amendment_reason'], $amendment['status']]);
        self::assertSame('55.000', array_column($amendment['lines'], null, 'key')['B1']['value']);
        self::assertSame('Fixture Accountant', array_column($amendment['lines'], null, 'key')['C1']['value']);
        self::assertSame([[1, 'submitted'], [2, 'draft']], array_map(static fn (array $row): array => [$row['version'], $row['status']], $amendment['versions']));

        self::assertSame($before, LegalFiling::query()->withoutGlobalScopes()->findOrFail($id)->getAttributes());
        self::assertSame($bytes, $this->callAs($this->owner, 'GET', self::FILINGS.'/documents/'.$document->id.'/download')->assertOk()->streamedContent());

        // Its next document says which version it is and why there is one.
        $this->made($next)->assertCreated();
        self::assertStringContainsString('Version 2 of this filing. It replaces the version before it, because: An invoice was posted late.', $this->bytesOf($this->lastDocumentOf($next)));

        // Nothing changes the one that was handed in, and it has one amendment and not two.
        $this->made($id)->assertUnprocessable()->assertJsonPath('problems', ['already_filed']);
        $this->callAs($this->owner, 'PUT', self::FILINGS.'/'.$id.'/answers', ['answers' => ['C1' => 'x']])->assertUnprocessable();
        $this->callAs($this->owner, 'POST', self::FILINGS.'/'.$id.'/amendments', ['reason' => 'Again'])
            ->assertUnprocessable()->assertJsonPath('problems', ['already_amended']);
    }

    // ── Keeping it ────────────────────────────────────────────────────────────────────

    #[Test]
    public function a_document_of_a_filing_is_kept_when_an_ordinary_export_is_cleared_away(): void
    {
        $id = $this->filledFiling();
        $this->made($id)->assertCreated();
        $kept = $this->exportOf($this->lastDocumentOf($id));
        self::assertSame([ReportExport::HELD_FOR_FILING, null], [$kept->held_for, $kept->expires_at]);

        $ordinary = (int) $this->callAs($this->owner, 'POST', '/api/v1/exports', [
            'report' => 'vat_return', 'format' => 'csv', 'from' => '2026-11-01', 'to' => '2026-11-30', 'mode' => 'sync',
        ])->assertSuccessful()->json('data.id');

        $this->travel(400)->days();
        $this->artisan('premier:prune-exports')->assertSuccessful();

        $gone = ReportExport::query()->withoutGlobalScopes()->find($ordinary);
        self::assertNotSame(ReportExport::COMPLETED, $gone?->status);
        self::assertSame(ReportExport::COMPLETED, $kept->refresh()->status);
        self::assertTrue(Storage::disk((string) config('premier.exports.disk'))->exists((string) $kept->file_path));
    }

    #[Test]
    public function every_document_says_it_is_a_draft_and_that_nothing_was_sent(): void
    {
        $id = $this->filledFiling();
        $disclaimer = FilingReadiness::disclaimer();

        foreach (['csv', 'xml', 'json'] as $format) {
            $this->travel(1)->minutes();
            $this->made($id, $format, locale: 'ar')->assertCreated();
            $written = $this->bytesOf($this->lastDocumentOf($id));
            self::assertStringContainsString($disclaimer['ar'], $format === 'json' ? json_encode(json_decode($written, true), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : $written, $format);
        }

        $document = $this->callAs($this->owner, 'GET', self::FILINGS.'/'.$id)->json('data.documents.0');
        self::assertSame(['draft', 'complete'], [$document['class'], $document['validation']['outcome']]);
        self::assertNotEmpty($document['class_label_ar']);
    }

    /** A page is printed and handed over on its own, so each one says it and not only the first. */
    #[Test]
    public function every_printed_page_and_the_sheet_say_it_is_a_draft(): void
    {
        config(['premier.exports.chromium_binary' => null]);
        $this->requireHeadlessBrowser();
        $this->requirePdfText();
        // Long enough to run over a page.
        $id = $this->filledFiling($this->adoptedForm($this->fields(array_map(static fn (int $n): array => [
            'key' => 'D'.$n, 'label' => 'A question nobody has answered, number '.$n, 'label_ar' => 'سؤال لم يُجب عنه أحد رقم '.$n,
            'type' => 'text', 'source' => 'answer', 'from' => null, 'required' => false,
        ], range(1, 60)))));

        foreach (['en', 'ar'] as $language) {
            $this->travel(1)->minutes();
            $this->made($id, 'pdf', locale: $language)->assertCreated();
            $pages = $this->pagesOf($this->bytesOf($this->lastDocumentOf($id)));
            self::assertGreaterThanOrEqual(2, count($pages));
            $said = self::letters(ArtifactClass::label(ArtifactClass::DRAFT)[$language]);

            foreach ($pages as $number => $page) {
                self::assertStringContainsString($said, self::letters($page), $language.', page '.($number + 1));
            }
        }

        $this->travel(1)->minutes();
        $this->made($id, 'xlsx')->assertCreated();
        $sheets = $this->sheetsOf($this->bytesOf($this->lastDocumentOf($id)));
        self::assertCount(1, $sheets);

        foreach ($sheets as $rows) {
            // Its name, and nothing between that and what it is not.
            self::assertSame(ArtifactClass::describe(ArtifactClass::DRAFT)['en'], $rows[1][0]);
            // A line without its figure is a cell that says so. It is not an empty one, and it is not nought.
            $blank = array_values(array_filter($rows, static fn (array $row): bool => ($row[0] ?? '') === 'D1'))[0];
            self::assertStringContainsString('Not filled in', implode(' ', $blank));
        }
    }

    /** What nobody touched stays where it is, and the hour after changes nothing either. */
    #[Test]
    public function a_filing_that_still_stands_is_left_alone(): void
    {
        $id = $this->approvedFiling();
        $this->lookedAtOnTheHour();
        self::assertSame('approved', $this->statusOf($id));

        // The close under it was reopened. The filing was approved on top of it.
        $period = (int) ClosingPeriod::query()->withoutGlobalScopes()->sole()->id;
        $this->reopenPeriod($this->owner, $period, 'A late supplier invoice');
        $this->lookedAtOnTheHour();
        self::assertSame('draft', $this->statusOf($id));
        self::assertSame('held_by_closes', AuditLog::query()->where('action', FilingRegister::RETURNED)->sole()->changes['because']);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────────────

    /** The way the schedule does it: nobody is signed in, and no company or entity is chosen. */
    /** Letters alone. The extractor puts spaces of its own into Arabic, and moves the marks above it. */
    private static function letters(string $text): string
    {
        return (string) preg_replace('/[^\p{L}]/u', '', $text);
    }

    /** @return list<string> the text of each page */
    private function pagesOf(string $pdf): array
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'filing');
        file_put_contents($path, $pdf);
        $text = (string) shell_exec('pdftotext -layout '.escapeshellarg($path).' - 2>/dev/null');
        unlink($path);

        return array_values(array_filter(explode("\f", $text), static fn (string $page): bool => trim($page) !== ''));
    }

    /** @return list<list<list<string>>> the rows of each sheet */
    private function sheetsOf(string $xlsx): array
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'filing');
        file_put_contents($path, $xlsx);
        $reader = new XlsxReader;
        $reader->open($path);
        $sheets = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            $rows = [];

            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = array_map(strval(...), $row->toArray());
            }

            $sheets[] = $rows;
        }

        $reader->close();
        unlink($path);

        return $sheets;
    }

    private function lookedAtOnTheHour(): void
    {
        $this->app->forgetScopedInstances();
        $this->app['auth']->forgetGuards();
        $this->app->instance('request', Request::create('/'));
        $this->artisan('premier:recheck-filings')->assertSuccessful();
    }

    /** @param  array<string, mixed>  $with */
    private function entityCalled(string $name, array $with = []): LegalEntity
    {
        return LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => $name, 'country_code' => 'ZZ', 'jurisdiction_id' => $this->jurisdiction->id, 'functional_currency' => 'KWD', ...$with,
        ]);
    }

    private function anotherBookOf(LegalEntity $entity): Company
    {
        $second = Company::query()->create([
            'odoo_connection_id' => $this->company->odoo_connection_id, 'odoo_id' => 77, 'name' => 'Second set of books',
            'currency_code' => $this->company->currency_code, 'country_code' => $this->company->country_code, 'is_active' => true,
        ]);
        $this->link($entity, $second);

        return $second;
    }
}
