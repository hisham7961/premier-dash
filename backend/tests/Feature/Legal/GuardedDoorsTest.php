<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Enterprise\Views\Own\SourcesToday;
use App\Domain\Legal\Closing\ClosingScope;
use App\Domain\Legal\Closing\ClosingWorkspace;
use App\Domain\Legal\Guardrails\IntegrationSignal;
use App\Domain\Legal\Status\EvidenceRegister;
use App\Domain\Reporting\Definition\ReportPackages;
use App\Http\Guardrails\GuardedExport;
use App\Http\Guardrails\GuardrailAnswer;
use App\Models\Approval;
use App\Models\AppSetting;
use App\Models\AppSetting;
use App\Models\CalculationArtifact;
use App\Models\ClosingPeriod;
use App\Models\Company;
use App\Models\ConsolidationGroup;
use App\Models\ConsolidationRun;
use App\Models\ConsolidationRunCompany;
use App\Models\EnterpriseSwitchRow;
use App\Models\LegalAuthority;
use App\Models\LegalEntity;
use App\Models\LegalFiling;
use App\Models\LegalGuardrailDecision;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvidence;
use App\Models\LegalObligationOverride;
use App\Models\RelatedParty;
use App\Models\ReportExport;
use App\Models\SavedAnalysis;
use App\Models\StrategyCompany;
use App\Models\StrategyPaper;
use App\Models\TransferPricingWorkpaper;
use App\Models\User;
use App\Providers\Legal\TaxWorkingRecords;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\GuardrailWorld;
use Tests\Support\StrategyRecords\Chances;
use Tests\TestCase;

/**
 * A file or a signature meets the same policy at every door it can go out through.
 *
 * `GuardrailRoutesTest` covers the reports page and the approvals page. These are the other pages:
 * a legal person's own, a close's, and that of a record somebody decides on while looking at it.
 */
final class GuardedDoorsTest extends TestCase
{
    use GuardrailWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildGuardrailWorld();
        $this->app->instance(IntegrationSignal::class, new IntegrationSignal);
        Storage::fake((string) config('premier.exports.disk', 'local'));
    }

    // ------------------------------------------------------------------ files

    /** @return array<string, array{0: string, 1: array<string, string>}> */
    public static function files(): array
    {
        return [
            'a compliance report' => [GuardedExport::COMPLIANCE_REPORT, ['report' => 'compliance_report', 'format' => 'csv']],
            'the audit findings' => [GuardedExport::AUDIT_FINDINGS, ['report' => 'audit_findings', 'format' => 'xlsx']],
            'a transfer pricing paper' => [GuardedExport::WORKPAPER, ['report' => 'transfer_pricing_workpaper', 'format' => 'csv', 'from' => '2026-01-01', 'to' => '2026-12-31']],
            'a report somebody put together' => [GuardedExport::CUSTOM_REPORT, ['report' => 'custom_report', 'format' => 'csv', 'from' => '2026-11-01', 'to' => '2026-11-30']],
            'the package of a close' => [GuardedExport::CLOSING_PACKAGE, ['report' => 'audit_package', 'format' => 'zip', 'from' => '2026-11-01', 'to' => '2026-11-30']],
            'the document of a filing' => [GuardedExport::FILING_DOCUMENT, ['report' => 'filing_document', 'format' => 'pdf', 'from' => '2026-11-01', 'to' => '2026-11-30']],
            'a kept tax working' => [GuardedExport::TAX_WORKPAPER, ['report' => 'tax_workpaper', 'format' => 'zip', 'from' => '2026-11-01', 'to' => '2026-11-30']],
            'the evidence behind the registers' => [GuardedExport::EVIDENCE_PACKAGE, ['report' => 'evidence_package', 'format' => 'zip']],
            'the pack for an advisor' => [GuardedExport::ADVISOR_PACK, ['report' => 'advisor_pack', 'format' => 'zip', 'from' => '2026-11-01', 'to' => '2026-11-30']],
            'the report of a group' => [GuardedExport::CONSOLIDATION, ['report' => 'consolidation', 'format' => 'csv', 'from' => '2026-11-01', 'to' => '2026-11-30']],
            'a statement out of the books kept here' => [GuardedExport::OWN_BOOKS, ['report' => 'own_books', 'format' => 'csv', 'from' => '2026-11-01', 'to' => '2026-11-30']],
            'a page of the connectivity center' => [GuardedExport::ENTERPRISE_VIEW, ['report' => 'enterprise_view', 'format' => 'csv', 'from' => '2026-11-01', 'to' => '2026-11-30']],
            'a feasibility paper' => [GuardedExport::FEASIBILITY_PAPER, ['report' => 'feasibility_paper', 'format' => 'xlsx']],
        ];
    }

    /** @param  array<string, string>  $told */
    #[Test]
    #[DataProvider('files')]
    public function a_file_waits_for_its_release_whichever_page_asks_for_it(string $file, array $told): void
    {
        $clerk = $this->clerk();
        $address = $this->addressOf($file, $clerk);
        $this->policyInForce($this->about(), self::says('approval', ['trigger' => 'every_time']));

        $held = $this->actingAs($clerk)->postJson(...$address)->assertStatus(409)
            ->assertJsonPath('error', GuardrailAnswer::HELD)->assertJsonPath('guardrail.operation', 'export.produce');

        self::assertSame(0, ReportExport::query()->count());
        self::assertEquals($told, $this->approvalOf($held)->payload['summary'], 'whoever releases it reads what it is and the days it covers');
    }

    /** The policy names the first company alone, and the file is about it as much as about the other. */
    #[Test]
    public function a_report_about_several_companies_is_held_by_the_policy_of_any_of_them(): void
    {
        $this->policyInForce($this->about(), self::says('approval', ['trigger' => 'every_time']));
        $reader = $this->userWith([
            Permissions::LEGAL_VIEW, Permissions::REPORTS_VIEW, Permissions::REPORTS_EXPORT, Permissions::REPORTS_VIEW_COMBINED,
        ], [$this->company->id, $this->otherCompany->id]);
        $about = static fn (LegalEntity ...$which): array => ['/api/v1/legal/compliance-reports/exports', [
            'dataset' => 'requirements', 'format' => 'csv', 'entities' => array_map(static fn (LegalEntity $entity): int => (int) $entity->id, $which),
        ]];

        $held = $this->actingAs($reader)->postJson(...$about($this->otherEntity, $this->entity))->assertStatus(409)->assertJsonPath('guardrail.operation', 'export.produce');
        self::assertSame(0, ReportExport::query()->count());
        $this->release($held);

        // Released for the two of them, which says nothing about a file on the first alone.
        $this->actingAs($reader)->postJson(...$about($this->entity))->assertStatus(409);
        $this->actingAs($reader)->postJson(...$about($this->entity, $this->otherEntity))->assertCreated();
        $this->actingAs($reader)->postJson(...$about($this->otherEntity))->assertCreated();
    }

    #[Test]
    public function a_released_file_goes_out_once_and_only_as_it_was_asked_for(): void
    {
        $clerk = $this->clerk();
        [$url, $asked] = $this->addressOf(GuardedExport::COMPLIANCE_REPORT, $clerk);
        $this->policyInForce($this->about(), self::says('approval', ['trigger' => 'every_time']));

        $this->release($this->actingAs($clerk)->postJson($url, $asked)->assertStatus(409));

        $this->actingAs($clerk)->postJson($url, ['format' => 'xlsx'] + $asked)->assertStatus(409);
        self::assertSame(0, ReportExport::query()->count(), 'another file is another question');

        $this->actingAs($clerk)->postJson($url, $asked)->assertCreated();
        $this->actingAs($clerk)->postJson($url, $asked)->assertStatus(409);
        self::assertSame(1, ReportExport::query()->count());
    }

    #[Test]
    public function a_report_changed_after_its_release_is_another_report(): void
    {
        $clerk = $this->clerk();
        [$url] = $this->addressOf(GuardedExport::CUSTOM_REPORT, $clerk);
        $this->policyInForce($this->about(), self::says('approval', ['trigger' => 'every_time']));
        $this->release($this->actingAs($clerk)->postJson($url)->assertStatus(409));

        $kept = SavedAnalysis::query()->sole();
        $kept->forceFill(['definition' => ['end' => '2026-12-31'] + $kept->definition])->save();

        $this->actingAs($clerk)->postJson($url)->assertStatus(409);
        self::assertSame(0, ReportExport::query()->count());
    }

    #[Test]
    public function a_page_that_finds_nothing_says_that_and_names_no_policy(): void
    {
        $clerk = $this->clerk();
        $entity = '/api/v1/legal/entities/'.$this->entity->id;
        $this->policyInForce($this->about(), self::says('approval', ['trigger' => 'every_time']));

        $theirs = $this->workpaper($this->otherEntity);
        $private = $this->customReport($this->owner);

        $this->actingAs($clerk)->postJson($entity.'/books-audit/export', ['company_id' => $this->otherCompany->id, 'format' => 'csv'])->assertNotFound();
        $this->postJson($entity.'/transfer-pricing/'.$theirs->id.'/export', ['format' => 'csv'])->assertNotFound();
        $this->postJson('/api/v1/legal/custom-reports/'.$private->id.'/export')->assertNotFound();
        $this->postJson($entity.'/compliance-reports/exports', ['dataset' => 'requirements', 'format' => 'zip'])->assertUnprocessable();
        // A month is not a year, whatever a policy would say about a year.
        $this->postJson('/api/v1/legal/closing/periods/'.$this->openMonth()->id.'/packages', ['kind' => ReportPackages::ANNUAL])->assertUnprocessable();
        // Given whole or not at all, so somebody who may not see a name in it is not asked to wait for it.
        $this->actingAs($this->userWith([Permissions::LEGAL_VIEW, Permissions::REPORTS_EXPORT], [$this->company->id]))
            ->postJson($entity.'/compliance-reports/evidence-package')->assertForbidden();

        self::assertSame(0, LegalGuardrailDecision::query()->withoutGlobalScopes()->count());
    }

    #[Test]
    public function a_filing_that_cannot_be_written_as_asked_says_that_and_names_no_policy(): void
    {
        $clerk = $this->clerk();
        $this->policyInForce($this->about(), self::says('approval', ['trigger' => 'every_time']));
        $filing = '/api/v1/legal/filings/'.$this->filing($this->entity, $this->company)->id.'/documents';

        $this->actingAs($clerk)->postJson('/api/v1/legal/filings/'.$this->filing($this->otherEntity, $this->otherCompany)->id.'/documents', ['format' => 'pdf'])->assertNotFound();
        $this->postJson($filing, ['format' => 'zip'])->assertUnprocessable();
        // An instance is written against a taxonomy, and none is named here or on record.
        $this->postJson($filing, ['format' => 'xbrl'])->assertUnprocessable();
        $this->postJson($filing, ['format' => 'xbrl', 'taxonomy_id' => 999999])->assertUnprocessable();
        // The same for a layout of the authority's own, which says itself which format it is in.
        $this->postJson($filing, ['layout_id' => 999999])->assertUnprocessable();
        $this->postJson($filing, ['format' => 'txt'])->assertUnprocessable();

        self::assertSame(0, LegalGuardrailDecision::query()->withoutGlobalScopes()->count());
    }

    // ------------------------------------------------------------------ signatures

    #[Test]
    public function evidence_is_not_accepted_on_its_own_page_while_a_policy_refuses(): void
    {
        $evidence = $this->evidenceWaiting();
        $address = '/api/v1/legal/obligations/'.$evidence->legal_obligation_id.'/evidence/'.$evidence->id;
        $this->refuses();

        // With no request raised for it, which is how evidence stands after a week.
        $this->actingAs($this->worker())->postJson($address.'/accept')->assertStatus(423)->assertJsonPath('guardrail.operation', 'approval.grant');
        self::assertSame(LegalObligationEvidence::AWAITING, $evidence->fresh()?->review_state);

        // And with one.
        $this->actAs($this->owner);
        [, $problems] = app(EvidenceRegister::class)->ask($evidence, $this->owner);
        self::assertSame([], $problems);
        $this->actingAs($this->worker())->postJson($address.'/accept')->assertStatus(423);
        self::assertSame(LegalObligationEvidence::AWAITING, $evidence->fresh()?->review_state);

        // Saying no puts nothing in force, and a policy never stands in its way.
        $this->postJson($address.'/reject', ['reason' => 'The paper is about another year.'])->assertOk();
    }

    #[Test]
    public function a_status_put_by_hand_waits_for_the_same_policy(): void
    {
        $evidence = $this->evidenceWaiting();
        $this->actingAs($this->worker())->postJson('/api/v1/legal/obligations/'.$evidence->legal_obligation_id.'/overrides', [
            'judged_as' => LegalObligation::AT_RISK, 'override_reason' => 'The authority telephoned about it.',
        ])->assertCreated();
        $override = LegalObligationOverride::query()->withoutLegalEntityScope()->sole();
        $this->refuses();

        $this->actingAs($this->owner)->postJson('/api/v1/legal/obligations/'.$override->legal_obligation_id.'/overrides/'.$override->id.'/approve')
            ->assertStatus(423)->assertJsonPath('guardrail.operation', 'approval.grant');
        self::assertSame(LegalObligationOverride::AWAITING, $override->fresh()?->state);
        self::assertSame(Approval::PENDING, $override->approval()->withoutGlobalScopes()->sole()->status);
    }

    #[Test]
    public function a_close_is_not_signed_on_its_own_page_either_not_even_by_its_named_reviewer(): void
    {
        $period = $this->openMonth();
        $reviewer = $this->userWith([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::LEGAL_REVIEW_CLOSING], [$this->company->id]);
        $approves = fn (): User => $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_CLOSING], [$this->company->id]);
        $worked = $approves();
        $period->forceFill([
            'reviewer_id' => $reviewer->id, 'reviewer_assigned_at' => now(), 'prepared_by' => [...$period->preparers(), (int) $worked->id],
        ])->save();
        $waiting = [
            'review' => $this->signatureOn($period, ApprovalOperation::CLOSING_REVIEW),
            'approval' => $this->signatureOn($period, ApprovalOperation::CLOSING_APPROVE),
        ];
        $this->refuses();

        // Neither the owner, who asked for both, nor somebody who did some of the work could sign it anyway. They
        // are told that, and learn of no policy.
        foreach ([[$this->owner, ['needs_a_second_person', 'you_prepared_it']], [$worked, ['you_prepared_it']]] as [$person, $why]) {
            $told = $this->actingAs($person)->postJson('/api/v1/legal/closing/periods/'.$period->id.'/approval/decision', [
                'decision' => 'approve', 'seen_digest' => $waiting['approval']->payload_digest, 'qualification' => 'Fixture accountant',
            ])->assertUnprocessable()->assertJsonPath('problems', $why);
            self::assertNull($told->json('guardrail'));
        }

        foreach (['review' => $reviewer, 'approval' => $approves()] as $stage => $signer) {
            $this->actingAs($signer)->postJson('/api/v1/legal/closing/periods/'.$period->id.'/'.$stage.'/decision', [
                'decision' => 'approve', 'seen_digest' => $waiting[$stage]->payload_digest, 'qualification' => 'Fixture accountant',
            ])->assertStatus(423)->assertJsonPath('guardrail.operation', 'approval.grant');
            self::assertSame(Approval::PENDING, $waiting[$stage]->fresh()?->status, $stage);
        }

        // The approvals page asks the same of the person named on the period.
        $this->actingAs($reviewer)->postJson('/api/v1/legal/approvals/'.$waiting['review']->id.'/approval', [
            'seen_digest' => $waiting['review']->payload_digest, 'qualification' => 'Fixture accountant',
        ])->assertStatus(423);

        $this->actingAs($reviewer)->postJson('/api/v1/legal/closing/periods/'.$period->id.'/review/decision', [
            'decision' => 'refuse', 'seen_digest' => $waiting['review']->payload_digest, 'note' => 'The bank is not reconciled.',
        ])->assertOk();
    }

    #[Test]
    public function a_filing_is_neither_reviewed_nor_approved_on_its_own_page_while_a_policy_refuses(): void
    {
        $filing = $this->filing($this->entity, $this->company);
        $waiting = [
            'review' => $this->signatureOn($filing, ApprovalOperation::FILING_REVIEW),
            'approval' => $this->signatureOn($filing, ApprovalOperation::FILING_APPROVE),
        ];
        $this->refuses();
        // The owner asked for both, so neither is theirs to give.
        $approver = $this->userWith([Permissions::LEGAL_VIEW, Permissions::TAX_APPROVE_RETURNS], [$this->company->id]);

        foreach (['review' => $this->worker(), 'approval' => $approver] as $stage => $signer) {
            $address = '/api/v1/legal/filings/'.$filing->id.'/'.$stage.'/decision';
            $seen = ['seen_digest' => $waiting[$stage]->payload_digest];

            $this->actingAs($signer)->postJson($address, ['decision' => 'approve', 'qualification' => 'Fixture accountant', ...$seen])
                ->assertStatus(423)->assertJsonPath('guardrail.operation', 'approval.grant');
            self::assertSame(Approval::PENDING, $waiting[$stage]->fresh()?->status, $stage);

            // Sending it back is not a signature.
            self::assertNotSame(423, $this->postJson($address, ['decision' => 'refuse', 'note' => 'The bank is not reconciled.', ...$seen])->getStatusCode(), $stage);
        }
    }

    // ------------------------------------------------------------------ helpers

    private function clerk(): User
    {
        // Enough for the package of a close and for the document of a filing, which take the most.
        return $this->userWith([
            Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_MANAGE_OBLIGATIONS,
            Permissions::REPORTS_VIEW, Permissions::REPORTS_EXPORT, Permissions::SALES_VIEW,
            Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_PROFIT, Permissions::FINANCE_VIEW_EXPENSES, Permissions::FINANCE_VIEW_PAYROLL_EXPENSES,
            Permissions::FINANCE_VIEW_RECEIVABLES, Permissions::FINANCE_VIEW_PAYABLES, Permissions::FINANCE_VIEW_BANK_BALANCES, Permissions::FINANCE_VIEW_TAX,
            Permissions::FINANCE_VIEW_CONSOLIDATION, Permissions::INVENTORY_VIEW_VALUATION, ...Permissions::overJournals(),
            Permissions::BOOKS_VIEW_STATEMENTS, Permissions::BOOKS_EXPORT,
            Permissions::TAX_VIEW_EXPOSURE, Permissions::TAX_VIEW_REGISTRATIONS, Permissions::TAX_EXPORT, Permissions::TAX_PREPARE_RETURNS,
            Permissions::STRATEGY_VIEW, Permissions::STRATEGY_VIEW_FINANCE, Permissions::STRATEGY_EXPORT, Permissions::ENTERPRISE_VIEW,
        ], [$this->company->id]);
    }

    private function worker(): User
    {
        return $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS, Permissions::TAX_PREPARE_RETURNS], [$this->company->id]);
    }

    /** @return array{0: string, 1?: array<string, mixed>} */
    private function addressOf(string $file, User $clerk): array
    {
        $entity = '/api/v1/legal/entities/'.$this->entity->id;

        return match ($file) {
            GuardedExport::COMPLIANCE_REPORT => [$entity.'/compliance-reports/exports', ['dataset' => 'requirements', 'format' => 'csv']],
            GuardedExport::AUDIT_FINDINGS => [$entity.'/books-audit/export', ['company_id' => $this->company->id, 'format' => 'xlsx']],
            GuardedExport::WORKPAPER => [$entity.'/transfer-pricing/'.$this->workpaper($this->entity)->id.'/export', ['format' => 'csv']],
            GuardedExport::CUSTOM_REPORT => ['/api/v1/legal/custom-reports/'.$this->customReport($clerk)->id.'/export'],
            GuardedExport::CLOSING_PACKAGE => ['/api/v1/legal/closing/periods/'.$this->openMonth()->id.'/packages', ['kind' => ReportPackages::AUDIT]],
            GuardedExport::FILING_DOCUMENT => ['/api/v1/legal/filings/'.$this->filing($this->entity, $this->company)->id.'/documents', ['format' => 'pdf']],
            GuardedExport::TAX_WORKPAPER => ['/api/v1/legal/tax-workings/'.$this->taxWorking()->id.'/workpaper'],
            GuardedExport::EVIDENCE_PACKAGE => [$entity.'/compliance-reports/evidence-package'],
            GuardedExport::ADVISOR_PACK => [$entity.'/advisor-packs', ['purpose' => 'audit', 'from' => '2026-11-01', 'to' => '2026-11-30']],
            GuardedExport::CONSOLIDATION => [$this->reportOfAGroup($clerk), ['format' => 'csv']],
            GuardedExport::FEASIBILITY_PAPER => ['/api/v1/strategy/companies/'.$this->entity->id.'/opportunities/papers/'.$this->feasibilityPaper()->id.'/versions/1/export', ['format' => 'xlsx']],
            GuardedExport::ENTERPRISE_VIEW => [$this->pageOfTheCenter(), ['format' => 'csv', 'start' => '2026-11-01', 'end' => '2026-11-30']],
            GuardedExport::OWN_BOOKS => [$entity.'/books/statements/profit_and_loss/export', ['format' => 'csv', 'from' => '2026-11-01', 'to' => '2026-11-30']],
        };
    }

    /** The center is on for the first legal person, and the page is one every reader of it has. */
    private function pageOfTheCenter(): string
    {
        AppSetting::set('enterprise.center', ['on' => true, 'since' => now()->toIso8601String(), 'by' => $this->owner->id, 'reason' => null], 'enterprise');
        EnterpriseSwitchRow::query()->withoutLegalEntityScope()->create(['legal_entity_id' => $this->entity->id, 'is_on' => true, 'turned_at' => now(), 'turned_by' => $this->owner->id]);

        return '/api/v1/enterprise/views/'.SourcesToday::KEY.'/file?companies='.$this->entity->id;
    }

    private function approvalOf(TestResponse $held): Approval
    {
        return Approval::query()->withoutGlobalScopes()->findOrFail($held->json('guardrail.release.approval_id'));
    }

    private function release(TestResponse $held): void
    {
        $approval = $this->approvalOf($held);

        $this->actingAs($this->officer())->postJson('/api/v1/legal/approvals/'.$approval->id.'/approval', [
            'seen_digest' => $approval->payload_digest,
        ])->assertOk();
    }

    /** From here on nobody grants an approval about the first legal person or its company. */
    private function refuses(): void
    {
        $rule = $this->ruleInForce();
        $this->establishedBreach($rule);
        $this->policyInForce($this->about('approval.grant', ['legal_rule_version_id' => $rule->id]), self::says('enforcement'));
    }

    private function openMonth(): ClosingPeriod
    {
        [$period, $problems] = app(ClosingWorkspace::class)->open(
            $this->company, ClosingScope::MONTH, CarbonImmutable::parse('2026-11-15'), $this->actAs($this->owner),
        );
        self::assertSame([], $problems);

        /** @var ClosingPeriod $period */
        return $period;
    }

    private function signatureOn(ClosingPeriod|LegalFiling $record, string $stage): Approval
    {
        $asker = $this->actAs($this->owner);
        [$approval, $problems] = app(ApprovalGate::class)->request(
            operation: $stage, by: $asker, payload: ['fixture' => $stage], companyId: (int) $record->company_id,
            subjectType: $record instanceof ClosingPeriod ? $record->approvalSubjectType() : $record::class, subjectId: (int) $record->id, subjectVersion: 'fixture',
        );
        self::assertSame([], $problems);

        /** @var Approval $approval */
        return $approval;
    }

    private function duty(LegalEntity $of, string $key): LegalObligation
    {
        return LegalObligation::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $of->id, 'jurisdiction_id' => $this->country->id,
            'obligation_key' => $key, 'period_key' => '2026', 'trigger_key' => '', 'topic' => 'record_keeping', 'recurrence' => 'annual',
            'origin' => LegalObligation::MANUAL, 'manual_provenance' => 'Written by a test.', 'applicability' => 'yes',
            'compliance_status' => LegalObligation::PENDING, 'computed_status' => LegalObligation::PENDING, 'lifecycle_state' => LegalObligation::DRAFT, 'determined_at' => now(),
        ]);
    }

    /** November's return, on no form: every figure of the tax position is on it. */
    private function filing(LegalEntity $of, Company $books): LegalFiling
    {
        $authority = LegalAuthority::query()->firstOrCreate(
            ['jurisdiction_id' => $this->country->id, 'code' => 'FTA'],
            ['kind' => 'tax', 'name' => 'Fixture Tax Authority', 'name_ar' => 'هيئة الضرائب التجريبية'],
        );

        return LegalFiling::query()->withoutGlobalScopes()->create([
            'legal_entity_id' => $of->id, 'company_id' => $books->id, 'jurisdiction_id' => $this->country->id, 'authority_id' => $authority->id,
            'legal_obligation_id' => $this->duty($of, 'fixture:return')->id, 'period_from' => '2026-11-01', 'period_to' => '2026-11-30', 'status' => LegalFiling::DRAFT,
        ]);
    }

    private function evidenceWaiting(): LegalObligationEvidence
    {
        $duty = $this->duty($this->entity, 'fixture:records');

        /** @var LegalObligationEvidence $evidence */
        $evidence = LegalObligationEvidence::query()->withoutLegalEntityScope()->create([
            'legal_obligation_id' => $duty->id, 'legal_entity_id' => $duty->legal_entity_id,
            'kind' => LegalObligationEvidence::DOCUMENT, 'reference' => 'FIX-PAPER', 'recorded_at' => now(),
        ]);

        return $evidence->refresh();
    }

    private function customReport(User $author): SavedAnalysis
    {
        /** @var SavedAnalysis $report */
        $report = SavedAnalysis::query()->create([
            'user_id' => $author->id, 'kind' => SavedAnalysis::KIND_CUSTOM, 'name' => 'Levies', 'definition_version' => 1,
            'definition' => ['figures' => ['tax_collected'], 'grouping' => ['company'], 'range' => 'custom', 'start' => '2026-11-01', 'end' => '2026-11-30', 'format' => 'csv'],
        ]);

        return $report;
    }

    /** Of both companies, which somebody has to hold to see it, while the policy names the first alone. */
    private function reportOfAGroup(User $clerk): string
    {
        $clerk->companies()->syncWithoutDetaching([$this->otherCompany->id]);
        $clerk->load('companies');
        $this->actAs($this->owner);
        $group = ConsolidationGroup::query()->create(['name' => 'Fixture group', 'company_id' => $this->company->id, 'created_by' => $this->owner->id]);
        $both = [$this->company->id, $this->otherCompany->id];
        $group->companies()->createMany(array_map(static fn (int $company): array => ['company_id' => $company], $both));
        $run = ConsolidationRun::query()->create([
            'consolidation_group_id' => $group->id, 'kind' => ConsolidationRun::COMBINED, 'reach' => ConsolidationRun::WHOLE_GROUP,
            'period_from' => '2026-11-01', 'period_to' => '2026-11-30', 'state' => ConsolidationRun::COMPLETED, 'currency_code' => 'KWD',
            'asked_digest' => str_repeat('a', 64), 'digest' => str_repeat('b', 64), 'totals' => [], 'is_complete' => true, 'is_reconciled' => true,
        ]);

        foreach ($both as $company) {
            ConsolidationRunCompany::query()->create(['consolidation_run_id' => $run->id, 'company_id' => $company, 'method' => 'full', 'share' => '100']);
        }

        return '/api/v1/finance/consolidation/groups/'.$group->id.'/reports/'.$run->id.'/export';
    }

    /** November's sales tax as it was worked out and kept. */
    private function feasibilityPaper(): StrategyPaper
    {
        AppSetting::set('strategy.center', ['on' => true, 'since' => now()->toIso8601String(), 'by' => (int) $this->owner->id, 'reason' => null], 'strategy');

        return app(LegalEntityContext::class)->runOnly((int) $this->entity->id, function (): StrategyPaper {
            StrategyCompany::query()->updateOrCreate(['legal_entity_id' => $this->entity->id], ['is_on' => true, 'turned_at' => now(), 'turned_by' => $this->owner->id]);
            (new Chances)->makeFor($this->entity, $this->owner);

            return StrategyPaper::query()->latest('id')->firstOrFail();
        });
    }

    private function taxWorking(): CalculationArtifact
    {
        return app(TaxWorkingRecords::class)->keep(
            'vat_return', $this->entity, $this->company, '2026-11-01', '2026-11-30', $this->actAs($this->owner),
        );
    }

    private function workpaper(LegalEntity $entity): TransferPricingWorkpaper
    {
        /** @var RelatedParty $party */
        $party = RelatedParty::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id, 'name' => 'Fernhollow Holdings', 'basis' => 'control', 'provenance' => 'asserted', 'effective_from' => '2025-01-01', 'recorded_at' => now(),
        ]);

        /** @var TransferPricingWorkpaper $paper */
        $paper = TransferPricingWorkpaper::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id, 'related_party_id' => $party->id, 'category' => 'services',
            'period_from' => '2026-01-01', 'period_to' => '2026-12-31', 'tested_transactions' => [], 'rule_version_ids' => [],
        ]);

        return $paper;
    }
}
