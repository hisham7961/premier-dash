<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\Documents\DocumentDuties;
use App\Domain\Legal\Documents\Reading\Clause;
use App\Models\AuditLog;
use App\Models\LegalDocument;
use App\Models\LegalDocumentFinding;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvaluation;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsLegalDocuments;
use Tests\TestCase;

/**
 * What a contract is read for, and what it takes for a clause to become a duty with a date.
 */
final class DocumentClauseTest extends TestCase
{
    use KeepsLegalDocuments;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->keepLegalDocuments();
    }

    #[Test]
    public function every_clause_found_is_quoted_from_its_place_and_none_is_made_up(): void
    {
        $contract = $this->contract();
        $found = collect($contract['clauses'])->where('found', true);

        self::assertEqualsCanonicalizing(
            [Clause::OBLIGATION, Clause::AUTO_RENEWAL, Clause::PENALTY, Clause::INDEMNITY],
            $found->pluck('clause')->unique()->values()->all(),
        );

        $renewal = $found->firstWhere('clause', Clause::AUTO_RENEWAL);
        self::assertSame(['1.2', 1], [$renewal['cited_section'], $renewal['cited_page']]);
        self::assertStringContainsString('ninety (90) days written notice before 31 March 2029', $renewal['quote']);
        self::assertSame(['2029-03-31', 90], [$renewal['stated_on'], $renewal['stated_days']]);

        $indemnity = $found->firstWhere('clause', Clause::INDEMNITY);
        self::assertSame(['7.2', 2], [$indemnity['cited_section'], $indemnity['cited_page']]);
        self::assertTrue($indemnity['risky']);

        // Every quotation is a piece of the words that were read, and not a description of them.
        $words = (string) LegalDocument::query()->withoutLegalEntityScope()->sole()->latestExtraction->text;
        foreach ($found as $clause) {
            self::assertStringContainsString($clause['quote'], $words, $clause['clause']);
            self::assertSame('proposed', $clause['review_state']);
        }
    }

    #[Test]
    public function a_clause_that_is_not_there_is_recorded_as_looked_for_and_not_found(): void
    {
        $contract = $this->contract();
        $termination = collect($contract['clauses'])->where('clause', Clause::TERMINATION);

        self::assertCount(1, $termination);
        self::assertFalse($termination->first()['found']);
        self::assertNull($termination->first()['quote']);
        self::assertContains(Clause::TERMINATION, $contract['clauses_looked_for']);

        // Absence is a finding like any other: somebody reads it and agrees, or finds the clause.
        $this->review($contract, $termination->first(), false, 'It is in the schedule, on paper')->assertOk();
        self::assertSame('It is in the schedule, on paper', LegalDocumentFinding::query()->withoutLegalEntityScope()->find($termination->first()['id'])->review_note);
    }

    #[Test]
    public function the_table_refuses_a_found_clause_with_no_passage_and_an_absent_one_with_words(): void
    {
        $contract = $this->contract();
        $reading = (int) DB::table('legal_document_extractions')->value('id');
        $row = [
            'legal_entity_id' => $this->cedar->id, 'legal_document_id' => $contract['id'], 'legal_document_extraction_id' => $reading,
            'method' => 'patterns', 'method_version' => '1', 'review_state' => 'proposed', 'created_at' => now(), 'updated_at' => now(),
        ];

        foreach ([
            'a clause with no words' => ['clause' => Clause::TERMINATION, 'found' => true],
            'words for a clause that is absent' => ['clause' => Clause::TERMINATION, 'found' => false, 'quote' => 'Either party may end this.', 'cited_line' => 3],
        ] as $what => $claim) {
            try {
                DB::transaction(static fn () => DB::table('legal_document_findings')->insert($row + $claim));
                self::fail('The table took '.$what);
            } catch (QueryException $e) {
                self::assertStringContainsString('violates check constraint', $e->getMessage());
            }
        }
    }

    #[Test]
    public function a_clause_becomes_a_duty_only_after_a_person_agreed_it_says_so(): void
    {
        $contract = $this->contract();
        $renewal = collect($contract['clauses'])->firstWhere('clause', Clause::AUTO_RENEWAL);
        $url = $this->documentsUrl().'/'.$contract['id'].'/clauses/'.$renewal['id'].'/obligation';

        $this->actingAs($this->clerk())->postJson($url, ['due_on' => '2028-12-31'])
            ->assertStatus(422)->assertJsonPath('problems', ['unconfirmed:clause']);
        self::assertSame(0, LegalObligation::query()->withoutLegalEntityScope()->count());

        $this->review($contract, $renewal, true)->assertOk();

        $duty = $this->actingAs($this->clerk())->postJson($url, ['due_on' => '2028-12-31'])->assertCreated()->json('data');
        self::assertSame('Contract: automatic renewal', $duty['title']);
        self::assertSame('عقد: تجديد تلقائي', $duty['title_ar']);
        self::assertSame('2028-12-31', $duty['due_on']);
        self::assertSame(LegalObligation::PENDING, $duty['compliance_status'], 'a recorded duty is not a discharged one');

        $row = LegalObligation::query()->withoutLegalEntityScope()->sole();
        self::assertSame(LegalObligation::MANUAL, $row->origin);
        self::assertSame(DocumentDuties::CONTRACT_TOPIC, $row->topic);
        self::assertStringContainsString('Clause 1.2 on page 1 of document '.$contract['id'], (string) $row->manual_provenance);
        self::assertSame('Asia/Kuwait', $row->due_timezone);
        self::assertSame($contract['id'], (int) $row->due_document_id, 'the date names the paper that states it');

        // Its history begins with the day it was recorded, like that of a duty a rule derived.
        $history = LegalObligationEvaluation::query()->withoutLegalEntityScope()->where('legal_obligation_id', $row->id)->sole();
        self::assertSame(
            [1, LegalObligationEvaluation::FIRST, LegalObligation::PENDING, '2028-12-31', null],
            [$history->sequence, $history->cause, $history->compliance_status, $history->due_on?->toDateString(), $history->rule_version_id],
        );

        // Once is enough.
        $this->actingAs($this->clerk())->postJson($url, ['due_on' => '2028-12-31'])
            ->assertStatus(422)->assertJsonPath('problems', ['already_recorded:obligation']);
        self::assertSame(1, LegalObligation::query()->withoutLegalEntityScope()->count());

        $shown = $this->actingAs($this->clerk())->getJson($this->documentsUrl().'/'.$contract['id'])->json('data.clauses');
        $recorded = collect($shown)->firstWhere('id', $renewal['id']);
        self::assertSame([$duty['id'], '2028-12-31'], [$recorded['legal_obligation_id'], $recorded['obligation_due_on']]);
        self::assertSame(1, AuditLog::query()->where('action', 'legal.obligation.recorded_from_document')->count());
    }

    #[Test]
    public function an_absent_clause_and_a_refused_one_make_no_duty(): void
    {
        $contract = $this->contract();
        $clauses = collect($contract['clauses']);
        $absent = $clauses->firstWhere('found', false);
        $refused = $clauses->firstWhere('clause', Clause::PENALTY);
        $this->review($contract, $refused, false)->assertOk();

        foreach ([[$absent, 'nothing_found:clause'], [$refused, 'unconfirmed:clause']] as [$clause, $problem]) {
            $this->actingAs($this->clerk())
                ->postJson($this->documentsUrl().'/'.$contract['id'].'/clauses/'.$clause['id'].'/obligation', ['due_on' => '2028-01-01'])
                ->assertStatus(422)
                ->assertJsonPath('problems', [$problem]);
        }
    }

    #[Test]
    public function a_clause_that_already_made_a_duty_cannot_be_taken_back_quietly(): void
    {
        $contract = $this->contract();
        $renewal = collect($contract['clauses'])->firstWhere('clause', Clause::AUTO_RENEWAL);
        $this->review($contract, $renewal, true)->assertOk();
        $this->actingAs($this->clerk())
            ->postJson($this->documentsUrl().'/'.$contract['id'].'/clauses/'.$renewal['id'].'/obligation', ['due_on' => '2028-12-31'])
            ->assertCreated();

        $this->review($contract, $renewal, false)->assertStatus(422)->assertJsonPath('problems', ['already_recorded:obligation']);
    }

    #[Test]
    public function renewing_a_document_is_a_duty_once_somebody_stands_behind_its_end_date(): void
    {
        $licence = $this->file($this->licencePaper(), 'licence.pdf', ['classification' => DocumentCategory::COMMERCIAL_LICENCE]);
        $this->cedarFollowsALaw();
        $url = $this->documentsUrl().'/'.$licence['id'];

        // Read off the paper and looked at by nobody.
        $this->actingAs($this->clerk())->postJson($url.'/renewal-obligation', ['due_on' => '2027-01-01'])
            ->assertStatus(422)->assertJsonPath('problems', ['unconfirmed:expires_on']);

        $ends = collect($licence['values'])->firstWhere('kind', 'expires');
        $this->actingAs($this->clerk())->postJson($url.'/values/'.$ends['id'].'/confirmation', ['value_sha256' => $ends['value_sha256']])->assertOk();

        $duty = $this->actingAs($this->clerk())->postJson($url.'/renewal-obligation', ['due_on' => '2027-01-01'])->assertCreated()->json('data');
        self::assertSame('Renew a document before it ends', $duty['title']);
        self::assertSame('2027-01-01', $duty['due_on']);

        // The paper says so, so nobody records it twice. A renewal of a date since corrected is not a
        // renewal of the date it ends on now.
        $renewal = fn (): ?array => $this->actingAs($this->clerk())->getJson($url)->assertOk()->json('data.renewal');
        self::assertSame(['obligation_id' => $duty['id'], 'due_on' => '2027-01-01'], $renewal());
        $this->actingAs($this->clerk())->patchJson($url, ['expires_on' => '2027-06-30'])->assertOk();
        self::assertNull($renewal());

        // It appears in the register of what the entity owes, called what it is.
        $listed = $this->actingAs($this->clerk())->getJson('/api/v1/legal/obligations?legal_entity_id='.$this->cedar->id)->assertOk()->json('data');
        self::assertSame([$duty['id']], array_column($listed, 'id'));
        self::assertSame('Renew a document before it ends', $listed[0]['manual_title']);
        self::assertSame('تجديد مستند قبل انتهائه', $listed[0]['manual_title_ar']);

        // On the calendar too, and never by the key it is filed under.
        $called = ['en' => 'Renew a document before it ends', 'ar' => 'تجديد مستند قبل انتهائه'];
        $due = $this->actingAs($this->clerk())
            ->getJson('/api/v1/legal/calendar?entities='.$this->cedar->id.'&from=2026-12-01&to=2027-06-30&kinds[]=duty')
            ->assertOk()->json('data.entries');
        self::assertSame([$called], array_column($due, 'title'));
        self::assertSame($called, $listed[0]['title']);
    }

    #[Test]
    public function a_date_on_a_duty_names_a_rule_or_a_document_and_a_derived_duty_only_a_rule(): void
    {
        $contract = $this->contract();
        $renewal = collect($contract['clauses'])->firstWhere('clause', Clause::AUTO_RENEWAL);
        $this->review($contract, $renewal, true)->assertOk();
        $this->actingAs($this->clerk())
            ->postJson($this->documentsUrl().'/'.$contract['id'].'/clauses/'.$renewal['id'].'/obligation', ['due_on' => '2028-12-31'])
            ->assertCreated();

        foreach ([['due_document_id' => null], ['origin' => 'derived']] as $change) {
            try {
                DB::transaction(static fn () => DB::table('legal_obligations')->update($change));
                self::fail('A date was left with nothing that states it: '.json_encode($change));
            } catch (QueryException $e) {
                self::assertStringContainsString('violates check constraint', $e->getMessage());
            }
        }
    }

    #[Test]
    public function a_duty_has_to_be_owed_under_somebodys_law(): void
    {
        $licence = $this->file($this->licencePaper(), 'licence.pdf', [
            'classification' => DocumentCategory::COMMERCIAL_LICENCE, 'expires_on' => '2027-01-31', 'expiry_provenance' => LegalDocument::ASSERTED,
        ]);

        $this->actingAs($this->clerk())
            ->postJson($this->documentsUrl().'/'.$licence['id'].'/renewal-obligation', ['due_on' => '2027-01-01'])
            ->assertStatus(422)
            ->assertJsonPath('problems', ['required:jurisdiction']);
    }

    #[Test]
    public function recording_a_duty_costs_the_grant_the_register_of_duties_costs(): void
    {
        $contract = $this->contract();
        $filer = $this->person([Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_MANAGE_DOCUMENTS]);
        $url = $this->documentsUrl().'/'.$contract['id'];

        $this->actingAs($filer)->postJson($url.'/clauses/'.$contract['clauses'][0]['id'].'/obligation', ['due_on' => '2027-01-01'])->assertForbidden();
        $this->actingAs($filer)->postJson($url.'/renewal-obligation', ['due_on' => '2027-01-01'])->assertForbidden();
        $this->actingAs($filer)->postJson($url.'/clauses/'.$contract['clauses'][0]['id'].'/review', ['confirmed' => true])->assertOk();
    }

    #[Test]
    public function a_clause_is_shown_by_place_to_a_reader_who_may_not_see_what_it_names(): void
    {
        $contract = $this->contract();
        $answer = $this->actingAs($this->onlooker())->getJson($this->documentsUrl().'/'.$contract['id'])->assertOk();
        $indemnity = collect($answer->json('data.clauses'))->firstWhere('clause', Clause::INDEMNITY);

        self::assertNull($indemnity['quote']);
        self::assertTrue($indemnity['quote_withheld']);
        self::assertSame('7.2', $indemnity['cited_section']);
        self::assertStringNotContainsString('hold harmless', (string) $answer->getContent());
    }

    /** @return array<string, mixed> */
    private function contract(): array
    {
        $this->cedarFollowsALaw();

        return $this->file($this->contractPaper(), 'contract.pdf', ['classification' => DocumentCategory::CONTRACT, 'title' => 'Distribution agreement']);
    }

    /**
     * @param  array<string, mixed>  $document
     * @param  array<string, mixed>  $clause
     */
    private function review(array $document, array $clause, bool $confirmed, ?string $note = null): TestResponse
    {
        return $this->actingAs($this->clerk())->postJson(
            $this->documentsUrl().'/'.$document['id'].'/clauses/'.$clause['id'].'/review',
            ['confirmed' => $confirmed, 'note' => $note],
        );
    }
}
