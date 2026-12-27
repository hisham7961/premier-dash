<?php

declare(strict_types=1);

namespace App\Http\Support\Requests;

use App\Domain\Access\CompanyContext;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Capabilities\PagesOfParts;
use App\Domain\Strategy\Approval\WhatIsApproved;
use App\Http\Support\RecordNames;
use App\Models\Approval;
use App\Models\User;

/**
 * What a request for approval is about, in words: what, whose, for when, which version and which figures.
 *
 * Said from what was signed, so nobody agrees to a sentence the request does not hold. The records it
 * names are named by what they are called today, and only to a reader who may open them.
 */
final readonly class RequestInWords
{
    /** @var array<string, class-string<SaysWhatIsAsked>> */
    private const SAID_BY = [
        ApprovalOperation::RULE_ACTIVATE => AboutTheLaw::class,
        ApprovalOperation::RULE_MERGE => AboutTheLaw::class,
        ApprovalOperation::COUNTRY_PACK_PUBLISH => AboutTheLaw::class,
        ApprovalOperation::SOURCE_ACCEPT => AboutTheLaw::class,
        ApprovalOperation::SOURCE_CHANGE_ACCEPT => AboutTheLaw::class,
        ApprovalOperation::JURISDICTION_CERTIFY => AboutTheLaw::class,
        ApprovalOperation::TREATY_ACTIVATE => AboutTheLaw::class,
        ApprovalOperation::EXCHANGE_RATES_APPROVE => AboutTheLaw::class,
        ApprovalOperation::FILING_FORM_ADOPT => AboutTheLaw::class,
        ApprovalOperation::TAXONOMY_ADOPT => AboutTheLaw::class,
        ApprovalOperation::FILING_LAYOUT_ADOPT => AboutTheLaw::class,

        ApprovalOperation::OBLIGATION_CLOSE => AboutARecord::class,
        ApprovalOperation::EVIDENCE_ACCEPT => AboutARecord::class,
        ApprovalOperation::STATUS_OVERRIDE => AboutARecord::class,
        ApprovalOperation::RISK_CLOSE => AboutARecord::class,
        ApprovalOperation::RISK_FINE_LOWER => AboutARecord::class,
        ApprovalOperation::COMPLIANCE_RECORD_DECIDE => AboutARecord::class,
        ApprovalOperation::COMPLIANCE_NOTICE_RELEASE => AboutARecord::class,
        ApprovalOperation::WORKFLOW_STEP_APPROVE => AboutARecord::class,
        ApprovalOperation::PRODUCT_CLAIM_DECIDE => AboutARecord::class,
        ApprovalOperation::RECALL_TEXT_APPROVE => AboutARecord::class,
        ApprovalOperation::CONTRACT_TEXT_APPROVE => AboutARecord::class,
        ApprovalOperation::GOVERNANCE_ACT_RECORD => AboutARecord::class,
        ApprovalOperation::GOVERNANCE_ACT_WITHDRAW => AboutARecord::class,
        ApprovalOperation::GOVERNANCE_REGISTRATION_ATTEST => AboutARecord::class,
        ApprovalOperation::GOVERNANCE_REGISTRATION_WITHDRAW => AboutARecord::class,
        ApprovalOperation::INTERCOMPANY_RELATE => AboutARecord::class,

        ApprovalOperation::TAX_PROVISION_APPROVE => AboutFigures::class,
        ApprovalOperation::TAX_CREDIT_APPROVE => AboutFigures::class,
        ApprovalOperation::TAX_PERIOD_RESULT_APPROVE => AboutFigures::class,
        ApprovalOperation::TAX_LEDGER_RELEASE => AboutFigures::class,
        ApprovalOperation::TAX_LIABILITY_RESOLVE => AboutFigures::class,
        ApprovalOperation::OWN_BOOKS_RECORD => AboutFigures::class,
        ApprovalOperation::OWN_BOOKS_COMPLETE => AboutFigures::class,
        ApprovalOperation::CLOSING_REVIEW => AboutFigures::class,
        ApprovalOperation::CLOSING_APPROVE => AboutFigures::class,
        ApprovalOperation::CLOSING_COUNTERSIGN => AboutFigures::class,
        ApprovalOperation::CLOSING_REOPEN => AboutFigures::class,
        ApprovalOperation::CLOSING_EXCEPTION => AboutFigures::class,
        ApprovalOperation::TRANSFER_PRICING_APPROVE => AboutFigures::class,
        ApprovalOperation::ESTABLISHMENT_CONCLUDE => AboutFigures::class,
        ApprovalOperation::TAX_STANDING_CONCLUDE => AboutFigures::class,
        ApprovalOperation::PLANNING_SCENARIO_APPROVE => AboutFigures::class,
        ApprovalOperation::FILING_REVIEW => AboutFigures::class,
        ApprovalOperation::FILING_APPROVE => AboutFigures::class,
        ApprovalOperation::FILING_SUBMIT_EXTERNAL => AboutFigures::class,

        ApprovalOperation::CORRESPONDENCE_SEND => AboutTheOutside::class,
        ApprovalOperation::DOCUMENT_SHARE_EXTERNAL => AboutTheOutside::class,
        ApprovalOperation::PAYMENT_AUTHORISE => AboutTheOutside::class,
        ApprovalOperation::CONTRACT_SIGN => AboutTheOutside::class,
        ApprovalOperation::PROCEDURE_PERFORM => AboutTheOutside::class,
        ApprovalOperation::AI_PROPOSAL_ACCEPT => AboutTheOutside::class,

        ApprovalOperation::CONSOLIDATION_STRUCTURE_APPROVE => AboutAGroup::class,
        ApprovalOperation::CONSOLIDATION_POLICY_APPROVE => AboutAGroup::class,
        ApprovalOperation::CONSOLIDATION_CHART_APPROVE => AboutAGroup::class,
        ApprovalOperation::CONSOLIDATION_ADJUSTMENT_APPROVE => AboutAGroup::class,

        ApprovalOperation::TAX_SETTINGS_CHANGE => AboutTaxSetUp::class,
        ApprovalOperation::TAX_REGISTRATION_CHANGE => AboutTaxSetUp::class,
        ApprovalOperation::TAX_REGISTER_SWITCH => AboutTaxSetUp::class,

        ApprovalOperation::POLICY_CHANGE => AboutWhoMayDoWhat::class,
        ApprovalOperation::ENFORCEMENT_ACTIVATE => AboutWhoMayDoWhat::class,
        ApprovalOperation::GUARDRAIL_RELEASE => AboutWhoMayDoWhat::class,
        ApprovalOperation::ADVISER_ENGAGE => AboutWhoMayDoWhat::class,
        ApprovalOperation::ADVISER_RULE_SIGN_OFF => AboutWhoMayDoWhat::class,
        ApprovalOperation::ADVISER_REPORT_APPROVAL => AboutWhoMayDoWhat::class,
        ApprovalOperation::ACCOUNT_RECOVER => AboutWhoMayDoWhat::class,

        ApprovalOperation::PLANNED_CASH_APPROVE => AboutPlans::class,
        ApprovalOperation::EXPENSE_KIND_APPROVE => AboutPlans::class,
        ApprovalOperation::REORDER_APPROVE => AboutPlans::class,

        ApprovalOperation::STRATEGY_PLAN_APPROVE => AboutTheStrategy::class,
        ApprovalOperation::STRATEGY_DECISION_APPROVE => AboutTheStrategy::class,
        ApprovalOperation::STRATEGY_OPPORTUNITY_ADVANCE => AboutTheStrategy::class,
        ApprovalOperation::STRATEGY_SCORE_MODEL_CHANGE => AboutTheStrategy::class,
        ApprovalOperation::STRATEGY_OFFICER_MANDATE => AboutTheStrategy::class,
        ApprovalOperation::STRATEGY_GUARDIAN_CHANGE => AboutTheStrategy::class,
        ApprovalOperation::STRATEGY_REMEDY_APPROVE => AboutTheStrategy::class,
        ApprovalOperation::RESEARCH_BUDGET_APPROVE => AboutABudget::class,
        ApprovalOperation::WORKFORCE_BUDGET_RAISE => AboutAnOfficeBudget::class,
        ApprovalOperation::ENTERPRISE_AUTHORITY_APPROVE => AboutWhoIsBelieved::class,
        ApprovalOperation::ENTERPRISE_CONNECTOR_APPROVE => AboutAConnector::class,
        ApprovalOperation::ENTERPRISE_PLAN_APPROVE => AboutWhatIsWritten::class,
        ApprovalOperation::ENTERPRISE_PROCEDURE_APPROVE => AboutWhatIsWritten::class,
        ApprovalOperation::ENTERPRISE_ASKING_BUDGET => AboutWhatAskingCosts::class,
        ApprovalOperation::ENTERPRISE_PROCESS_AGREE => AboutHowWorkRuns::class,
        ApprovalOperation::ENTERPRISE_IMPROVEMENT_APPROVE => AboutWhatIsImproved::class,
        ApprovalOperation::ENTERPRISE_LEAK_ACCEPT => AboutWhatIsImproved::class,
        ApprovalOperation::ENTERPRISE_BUDGET_APPROVE => AboutAVersionOfABudget::class,
        ApprovalOperation::ENTERPRISE_PROJECT_PLAN_APPROVE => AboutAPlanOfAProject::class,
        ApprovalOperation::ENTERPRISE_COST_RULE_CHANGE => AboutWhoseACostIs::class,
        ApprovalOperation::ENTERPRISE_CASE_ACCEPT => AboutWhatAgrees::class,
        ApprovalOperation::ENTERPRISE_TIE_DECIDE => AboutWhatAgrees::class,
        ApprovalOperation::ENTERPRISE_TOLERANCE_CHANGE => AboutWhatAgrees::class,
        ApprovalOperation::ENTERPRISE_TERM_VERIFY => AboutATerm::class,
        ApprovalOperation::ENTERPRISE_PRICE_RULE_CHANGE => AboutAPriceRule::class,
        ApprovalOperation::ENTERPRISE_SUPPLY_RULE_CHANGE => AboutASupplyRule::class,
        ApprovalOperation::WORKFORCE_VERSION_APPROVE => AboutAnEmployee::class,
        ApprovalOperation::WORKFORCE_GRANT_GIVE => AboutAnEmployee::class,
        ApprovalOperation::WORKFORCE_WORK_APPROVE => AboutAnEmployee::class,
        ApprovalOperation::WORKFORCE_PLAN_START => AboutAnEmployee::class,
        ApprovalOperation::WORKFORCE_LESSON_ADOPT => AboutAnEmployee::class,
        ApprovalOperation::WORKFORCE_DELIVERABLE_ACCEPT => AboutAnEmployee::class,
    ];

    /** These say themselves which entities they are for. */
    private const NAME_THEIR_ENTITIES = [
        ApprovalOperation::INTERCOMPANY_RELATE, ApprovalOperation::POLICY_CHANGE, ApprovalOperation::ENFORCEMENT_ACTIVATE,
    ];

    public function __construct(
        private RecordNames $records,
        private CompanyContext $companies,
        private PagesOfParts $pages,
    ) {}

    /** @return list<string> the operations somebody can be asked about and read in words */
    public static function operations(): array
    {
        return array_keys(self::SAID_BY);
    }

    /**
     * @param  array<string, mixed>  $asked  the payload as this reader is shown it
     * @return list<array<string, mixed>>
     */
    public function of(Approval $request, array $asked, User $reader): array
    {
        $family = self::SAID_BY[(string) $request->operation] ?? null;

        if ($family === null) {
            return [];
        }

        $said = new Said($reader, $this->records, $this->companies);
        (new $family)->say($request, WhatIsApproved::shownTo($reader, $request->legal_entity_id === null ? null : (int) $request->legal_entity_id, $asked), $said);
        $lines = $said->lines();

        // What first and then whose, which every request has in the same place.
        array_splice($lines, 1, 0, $this->whose($request, $asked, $reader));

        return array_map(fn (array $line): array => $this->reachable($line, $request), $lines);
    }

    /**
     * @param  array<string, mixed>  $asked
     * @return list<array<string, mixed>>
     */
    private function whose(Approval $request, array $asked, User $reader): array
    {
        $said = new Said($reader, $this->records, $this->companies);

        if (! in_array($request->operation, self::NAME_THEIR_ENTITIES, true)) {
            $said->record('for_whom', 'entity', $request->legal_entity_id);
        }

        return $said->company($request->company_id ?? $asked['company_id'] ?? null)->lines();
    }

    /**
     * A line without the way to a page this reader could not open.
     *
     * @param  array<string, mixed>  $line
     * @return array<string, mixed>
     */
    private function reachable(array $line, Approval $request): array
    {
        $entity = $request->legal_entity_id === null ? null : (int) $request->legal_entity_id;
        $company = $request->company_id === null ? null : (int) $request->company_id;
        $open = fn (?string $page): ?string => $this->pages->isOpen($page, $entity, $company) ? $page : null;

        if (array_key_exists('href', $line)) {
            $line['href'] = $open($line['href']);
        }

        if (isset($line['items'])) {
            $line['items'] = array_map(static fn (array $one): array => ['href' => $open($one['href'])] + $one, $line['items']);
        }

        return $line;
    }
}
