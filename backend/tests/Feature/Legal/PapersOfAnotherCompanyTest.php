<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Documents\CorrespondenceVocabulary;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\NotificationTypes;
use App\Models\LegalCase;
use App\Models\LegalCorrespondence;
use App\Models\LegalDocument;
use App\Models\LegalEntityCompany;
use App\Models\LegalObligationEvidence;
use App\Models\LegalTaxRefundStep;
use App\Models\User;
use App\Providers\Legal\DatedNotices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FilesUnderTwoCompanies;
use Tests\TestCase;

/**
 * A paper and a letter filed under a company somebody does not hold, wherever something names them.
 *
 * Their own page is closed (`AccessEndsEverywhereTest`). A title is as telling beside a tax, on the
 * calendar or in a notice as it is there. So everywhere else it is said that something is on file, with
 * its number and its day, and the words are kept back.
 */
final class PapersOfAnotherCompanyTest extends TestCase
{
    use FilesUnderTwoCompanies;
    use RefreshDatabase;

    /** What the paper, the privileged advice and the letter are called, and nothing else is. */
    private const WORDS = ['Kestrel', 'Merlin', 'Osprey'];

    private LegalDocument $paper;

    private LegalDocument $advice;

    private LegalCorrespondence $letter;

    /** Has no file, so it was filed under no company and both people open it. */
    private LegalDocument $open;

    private int $case;

    private int $entry;

    private int $duty;

    protected function setUp(): void
    {
        parent::setUp();
        $this->keepBooksInTwoCompanies();

        $this->paper = $this->filedPaper('Kestrel', $this->holdsBoth, ['issued_on' => '2026-01-05', 'expires_on' => '2027-01-10', 'expiry_provenance' => 'asserted']);
        $this->letter = $this->filedLetter('Osprey', $this->holdsBoth, [
            'response_due_state' => CorrespondenceVocabulary::DEADLINE_STATED, 'response_due_at' => '2027-01-12 09:00:00', 'response_due_zone' => 'Asia/Kuwait',
        ]);
        $this->case = (int) LegalCase::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'type' => 'dispute', 'forum' => 'between_the_parties', 'posture' => 'brought_against_us',
            'title' => 'Fixture dispute', 'title_ar' => 'نزاع اختباري', 'description' => 'Invented.', 'description_ar' => 'مُختلَق.', 'recorded_at' => now(),
        ])->id;
        $this->advice = $this->filedPaper('Merlin', $this->holdsBoth, [
            'classification' => DocumentCategory::LEGAL_OPINION, 'privileged_at' => now(), 'privileged_by' => $this->holdsBoth->id,
            'privilege_reason' => 'Advice on Merlin', 'privileged_for_case_id' => $this->case,
        ]);
        $this->open = $this->paperOf($this->entity);
        $this->restThingsOnThem();
    }

    #[Test]
    public function nothing_that_names_them_tells_their_words_to_somebody_who_could_not_open_them(): void
    {
        foreach ($this->places() as $place => [$address, $words]) {
            [$told, $kept] = array_map(fn (User $who): string => (string) $this->read($who, $address)->getContent(), [$this->holdsBoth, $this->holdsTheFirst]);

            foreach ($words as $word) {
                self::assertStringContainsString($word, $told, "{$place} does not name {$word} to somebody who may open it, so this shows nothing");
            }
            foreach (self::WORDS as $word) {
                self::assertStringNotContainsString($word, $kept, "{$place} tells of {$word}");
            }
        }
    }

    /** Dropped without a word, a tax would look unproven, a day would look free and a conclusion would rest on nothing. */
    #[Test]
    public function that_there_is_something_is_still_said_with_its_day_and_its_number(): void
    {
        $day = collect($this->calendar())->keyBy('key');
        foreach (["document:{$this->paper->id}:runs_out" => '2027-01-10', "letter:{$this->letter->id}:answer_by" => '2027-01-12'] as $key => $on) {
            self::assertSame([$on, null, true, null, null], [$day[$key]['on'], $day[$key]['title'], $day[$key]['is_title_withheld'], $day[$key]['link'], $day[$key]['company']], $key);
        }

        $tax = $this->read($this->holdsTheFirst, $this->places()['the record of a tax'][0])->json('data');
        $paper = ['id' => null, 'title' => null, 'title_ar' => null, 'withheld' => true];
        // The list of letters gives the number of each, also of one that is kept back. That of a paper is kept back with it.
        $letter = ['id' => (int) $this->letter->id, 'subject' => null, 'subject_ar' => null, 'reference' => null, 'withheld' => true];
        self::assertSame([$paper, $letter, $paper, $letter], [
            $tax['payments'][0]['paper'], $tax['claims'][0]['correspondence'], $tax['events'][0]['paper'], $tax['events'][0]['correspondence'],
        ]);

        $piece = $this->read($this->holdsTheFirst, "legal/obligations/{$this->duty}")->json('data.evidence.0');
        self::assertSame([(int) $this->paper->id, true, null], [$piece['document']['id'], $piece['document']['withheld'], $piece['sha256']]);

        $entry = $this->read($this->holdsTheFirst, "legal/entities/{$this->entity->id}/compliance-records/{$this->entry}")->json('data.document');
        self::assertSame([(int) $this->paper->id, true, 1, null], [$entry['id'], $entry['withheld'], $entry['version'], $entry['expires_on']]);

        $skipped = collect($this->read($this->holdsTheFirst, "legal/entities/{$this->entity->id}/legal-knowledge?q=licence")->json('data.not_searched'))->keyBy('what');
        self::assertSame(2, $skipped['documents_of_another_company']['count'], 'a search that left papers out says how many');
    }

    /** By the fingerprint somebody with a file in hand could tell that it is the paper that is kept from them. */
    #[Test]
    public function a_report_of_what_was_relied_on_says_nothing_of_the_file_either(): void
    {
        $rows = function (User $who): array {
            $report = $this->read($who, $this->places()['what the registers rest on'][0])->json('data');

            return array_intersect_key(array_combine(array_column($report['columns'], 'key'), $report['rows'][0]), array_flip(['version', 'sha256', 'retain_until', 'on_hold', 'linked_on']));
        };

        self::assertSame(['version' => 1, 'retain_until' => '2036-12-31', 'on_hold' => true, 'linked_on' => '2026-12-10', 'sha256' => hash('sha256', 'Kestrel')], $rows($this->holdsBoth));
        self::assertSame(['version' => 1, 'retain_until' => null, 'on_hold' => null, 'linked_on' => '2026-12-10', 'sha256' => null], $rows($this->holdsTheFirst));
    }

    /** A link says what the letter is called, and a mark decides who else may open the paper. */
    #[Test]
    public function nobody_links_to_one_or_marks_one_that_they_could_not_open(): void
    {
        [$told, $nobodys] = array_map(fn (int $number): TestResponse => $this->send(
            $this->holdsTheFirst, 'POST', "documents/{$this->open->id}/links", ['kind' => 'correspondence', 'record_id' => $number],
        )->assertUnprocessable()->assertJsonPath('problems', ['unknown:record']), [(int) $this->letter->id, 999999]);
        self::assertSame($nobodys->json(), $told->json());

        $this->send($this->holdsTheFirst, 'POST', "documents/{$this->paper->id}/privilege", ['reason' => 'Part of the advice'])->assertForbidden()->assertJsonPath('data.withheld', true);
        $this->send($this->holdsTheFirst, 'POST', "documents/{$this->advice->id}/privilege-lift", ['reason' => 'No longer part of it'])->assertForbidden()->assertJsonPath('data.withheld', true);
        self::assertSame([null, true], [$this->paper->fresh()->privileged_at, $this->advice->fresh()->privileged_at !== null]);

        // The case keeps its list whole, because a file that looks thinner than it is misleads whoever works on it.
        $this->read($this->holdsTheFirst, $this->places()['the papers of a case'][0])
            ->assertJsonPath('data.0.id', (int) $this->advice->id)->assertJsonPath('data.0.title', DocumentDisclosure::MASK)->assertJsonPath('data.0.privilege_reason', DocumentDisclosure::MASK);
    }

    /** One notice goes to everybody who may open the entity, and they do not all hold the same companies. */
    #[Test]
    public function a_notice_names_a_paper_only_where_everybody_it_goes_to_could_open_it(): void
    {
        // As the schedule asks, which is nobody.
        $told = fn (): string => implode(' ', array_map(static fn (Candidate $one): string => $one->body, app(LegalEntityContext::class)->runUnscoped(
            fn (): array => app(DatedNotices::class)->of($this->entity->fresh(), NotificationTypes::LEGAL_RENEWAL_DUE),
        )));

        self::assertStringContainsString('10 January 2027', $told());
        self::assertStringNotContainsString('Kestrel', $told());

        LegalEntityCompany::query()->withoutLegalEntityScope()->where('company_id', $this->second->id)
            ->update(['link_state' => LegalEntityCompany::PROPOSED, 'verified_by' => null, 'verified_at' => null]);
        self::assertStringNotContainsString('Kestrel', $told(), 'the file is still one of the company that has left');

        $this->paper->attachment()->update(['company_ids' => json_encode([(int) $this->first->id])]);
        self::assertStringContainsString('Kestrel licence', $told());
    }

    /** @return array<string, array{0: string, 1: list<string>}> where something is read, and what it names to whoever may open that */
    private function places(): array
    {
        $entity = "legal/entities/{$this->entity->id}";

        return [
            'the list of papers' => ["{$entity}/documents", ['Kestrel', 'Merlin']],
            'the papers of every entity' => ['legal/documents', ['Kestrel', 'Merlin']],
            'the list of letters' => ["{$entity}/correspondence", ['Osprey']],
            'the letters of every entity' => ['legal/correspondence', ['Osprey']],
            'the links of a paper that is open' => ["{$entity}/documents/{$this->open->id}", ['Osprey']],
            'what a paper can be linked to' => ["{$entity}/documents/link-targets?kind=correspondence", ['Osprey']],
            // By another word of the title, because the answer repeats what was typed.
            'the search box, for a paper' => ['search?q=licence', ['Kestrel']],
            'the search box, for a letter' => ['search?q=records', ['Osprey']],
            'the calendar' => ['legal/calendar?from=2026-12-01&to=2027-02-28', ['Kestrel', 'Osprey']],
            'the record of a tax' => ["{$entity}/tax-settlements?company_id={$this->first->id}&from=2026-01-01&to=2026-12-31", ['Kestrel', 'Osprey']],
            'the papers of a case' => ["{$entity}/cases/{$this->case}/privileged-documents", ['Merlin']],
            'an entry of a register' => ["{$entity}/compliance-records/{$this->entry}", ['Kestrel']],
            'what the registers rest on' => ["{$entity}/compliance-reports/evidence?module=".ComplianceModuleRegistry::CONTRACTS, ['Kestrel']],
            'the evidence of a duty' => ["legal/obligations/{$this->duty}", ['Kestrel']],
            'what the entity knows of its law' => ["{$entity}/legal-knowledge?q=licence", ['Kestrel']],
            'what happened to the entity' => ["{$entity}/memory", ['Kestrel', 'Osprey']],
        ];
    }

    private function read(User $who, string $address): TestResponse
    {
        return $this->callAs($who->fresh(), 'GET', $this->acrossCompanies('/api/v1/'.$address))->assertOk();
    }

    /** @return list<array<string, mixed>> */
    private function calendar(): array
    {
        $shown = $this->read($this->holdsTheFirst, $this->places()['the calendar'][0])->json('data');

        return [...$shown['missed'], ...$shown['entries'], ...$shown['undated']];
    }

    /** A tax, a claim, a change of a tax, an entry of a register, a duty and a link, each naming the paper or the letter. */
    private function restThingsOnThem(): void
    {
        [$entity, $paper, $by] = [(int) $this->entity->id, (int) $this->paper->id, (int) $this->holdsBoth->id];
        $print = hash('sha256', 'Kestrel');
        $written = ['created_at' => now(), 'updated_at' => now()];
        $tax = $written + [
            'legal_entity_id' => $entity, 'company_id' => $this->first->id, 'jurisdiction_id' => $this->place->id, 'tax_domain' => 'vat',
            'period_from' => '2026-01-01', 'period_to' => '2026-03-31', 'amount' => 10, 'currency_code' => 'KWD', 'recorded_at' => now(), 'recorded_by' => $by,
        ];
        DB::table('legal_documents')->where('id', $paper)->update([
            'retain_until' => '2036-12-31', 'legal_hold' => true, 'legal_hold_reason' => 'An invented dispute', 'legal_hold_by' => $by, 'legal_hold_at' => now(),
        ]);

        DB::table('legal_tax_payments')->insert($tax + ['paid_on' => '2026-04-10', 'reference' => 'EX-1', 'document_id' => $paper]);
        $claim = (int) DB::table('legal_tax_refund_claims')->insertGetId($tax + ['basis' => 'Paid twice over', 'correspondence_id' => $this->letter->id]);
        // It has been there since its first step.
        DB::table('legal_tax_refund_steps')->insert($written + [
            'claim_id' => $claim, 'legal_entity_id' => $entity, 'company_id' => $this->first->id, 'state' => LegalTaxRefundStep::PREPARED,
            'happened_on' => '2026-04-20', 'recorded_by' => $by, 'recorded_at' => now(),
        ]);
        DB::table('legal_tax_liability_events')->insert($tax + [
            'kind' => 'penalty', 'happened_on' => '2026-05-01', 'reason' => 'Late by a month', 'document_id' => $paper, 'correspondence_id' => $this->letter->id, 'state' => 'stands',
        ]);

        $this->entry = (int) DB::table('compliance_records')->insertGetId($written + [
            'legal_entity_id' => $entity, 'module_key' => ComplianceModuleRegistry::CONTRACTS, 'kind' => 'contract', 'label' => 'Fixture entry', 'legal_document_id' => $paper,
        ]);
        DB::table('compliance_evidence')->insert($written + [
            'legal_entity_id' => $entity, 'compliance_record_id' => $this->entry, 'legal_document_id' => $paper, 'document_version' => 1, 'document_sha256' => $print,
            'linked_by' => $by, 'linked_at' => now(),
        ]);

        $this->duty = (int) DB::table('legal_obligations')->insertGetId($written + [
            'legal_entity_id' => $entity, 'jurisdiction_id' => $this->place->id, 'obligation_key' => 'manual:permit', 'topic' => 'licensing', 'trigger_key' => '',
            'period_key' => '2026', 'period_start' => '2026-01-01', 'period_end' => '2026-12-31', 'recurrence' => 'periodic', 'origin' => 'manual',
            'manual_provenance' => 'Entered by the fixture.', 'determined_at' => now(), 'applicability' => 'yes', 'applicability_reason' => '{}',
            'compliance_status' => 'pending', 'lifecycle_state' => 'draft',
        ]);
        DB::table('legal_obligation_evidence')->insert($written + [
            'legal_entity_id' => $entity, 'legal_obligation_id' => $this->duty, 'kind' => 'document', 'shows' => LegalObligationEvidence::FULFILMENT, 'provenance' => 'asserted',
            'reference' => 'EX-1', 'legal_document_id' => $paper, 'sha256' => $print, 'recorded_by' => $by, 'recorded_at' => now(),
            'review_state' => LegalObligationEvidence::AWAITING, 'version' => 1,
        ]);

        DB::table('legal_document_links')->insert([
            'legal_entity_id' => $entity, 'legal_document_id' => $this->open->id, 'legal_correspondence_id' => $this->letter->id, 'linked_by' => $by, 'linked_at' => now(),
        ]);
    }
}
