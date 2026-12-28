<?php

declare(strict_types=1);

namespace App\Domain\Legal;

use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Domain\Legal\Modules\Due\DueItem;
use App\Models\AccountRecovery;
use App\Models\BooksAuditFinding;
use App\Models\BudgetVersion;
use App\Models\CashFlowAssumption;
use App\Models\ClosingBlocker;
use App\Models\ClosingException;
use App\Models\ClosingPeriod;
use App\Models\Company;
use App\Models\ComplianceControl;
use App\Models\ComplianceNotice;
use App\Models\ComplianceRecord;
use App\Models\ComplianceRequirement;
use App\Models\ComplianceWorkflowRunStep;
use App\Models\ConnectBudget;
use App\Models\ConnectManifest;
use App\Models\ConsolidationAdjustment;
use App\Models\ConsolidationChart;
use App\Models\ConsolidationGroup;
use App\Models\ConsolidationPolicy;
use App\Models\ConsolidationStructure;
use App\Models\CountryPack;
use App\Models\CountryPackVersion;
use App\Models\CrossBorderDetermination;
use App\Models\EnterpriseImprovement;
use App\Models\EnterpriseLeak;
use App\Models\EnterprisePriceRule;
use App\Models\EnterpriseSupplyRule;
use App\Models\EnterpriseTerm;
use App\Models\ExpansionStudy;
use App\Models\ExpenseKindClassification;
use App\Models\FabricCase;
use App\Models\FabricCaseRule;
use App\Models\FabricTie;
use App\Models\IntercompanyArrangement;
use App\Models\IntercompanyRelationship;
use App\Models\Jurisdiction;
use App\Models\LegalAccountingImport;
use App\Models\LegalAdviceRequest;
use App\Models\LegalAdviceReview;
use App\Models\LegalAuditRemediationRequest;
use App\Models\LegalAuditRun;
use App\Models\LegalBookAttestation;
use App\Models\LegalCase;
use App\Models\LegalContractText;
use App\Models\LegalCorrespondence;
use App\Models\LegalDataRoom;
use App\Models\LegalDividendPayment;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalEntityRegistration;
use App\Models\LegalExchangeRateList;
use App\Models\LegalExecutiveRun;
use App\Models\LegalFiling;
use App\Models\LegalFormDefinition;
use App\Models\LegalFormLayout;
use App\Models\LegalGovernanceAct;
use App\Models\LegalGovernanceActRegistration;
use App\Models\LegalGuardrailDecision;
use App\Models\LegalGuardrailPolicy;
use App\Models\LegalGuardrailPolicyVersion;
use App\Models\LegalLifecycleStage;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvidence;
use App\Models\LegalObligationOverride;
use App\Models\LegalOfficerProposal;
use App\Models\LegalOfficerRun;
use App\Models\LegalOutwardAttempt;
use App\Models\LegalOutwardOutcome;
use App\Models\LegalRisk;
use App\Models\LegalRiskFine;
use App\Models\LegalRule;
use App\Models\LegalRuleMergeReview;
use App\Models\LegalRuleResearchRun;
use App\Models\LegalRuleVersion;
use App\Models\LegalSource;
use App\Models\LegalSourceChange;
use App\Models\LegalSourceSearch;
use App\Models\LegalSourceVersion;
use App\Models\LegalTaxBookEntry;
use App\Models\LegalTaxCredit;
use App\Models\LegalTaxLiabilityEvent;
use App\Models\LegalTaxonomy;
use App\Models\LegalTaxPeriodResult;
use App\Models\LegalTaxProvision;
use App\Models\Product;
use App\Models\ProductAdverseEvent;
use App\Models\ProductClaimVerdict;
use App\Models\ProductClassification;
use App\Models\ProductComplianceProfile;
use App\Models\ProductComplianceRecord;
use App\Models\ProductImportRestriction;
use App\Models\ProductMarketParty;
use App\Models\ProductRecall;
use App\Models\ProductRecallText;
use App\Models\ProductSafetyDocument;
use App\Models\ProductSiteCertificate;
use App\Models\RelatedParty;
use App\Models\StrategyBoardResult;
use App\Models\StrategyBrief;
use App\Models\StrategyCapitalOption;
use App\Models\StrategyDecision;
use App\Models\StrategyDecisionVersion;
use App\Models\StrategyGuardianProposal;
use App\Models\StrategyIncident;
use App\Models\StrategyOpportunity;
use App\Models\StrategyOpportunityMove;
use App\Models\StrategyPaper;
use App\Models\StrategyRemedy;
use App\Models\Task;
use App\Models\TaxTreaty;
use App\Models\TaxTreatyVersion;
use App\Models\TransferPricingWorkpaper;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use App\Models\WhatIfScenario;
use App\Models\WorkforceOrder;
use Illuminate\Database\Eloquent\Model;

/**
 * The address of a legal page, with whose records it opens on.
 *
 * Those pages read one legal entity at a time and remember the last one. A link that did not name
 * the entity would open on whichever was read before it, where the record is not to be found.
 */
final class RecordPage
{
    /** What a record is, and the address its number follows. The web has a page for each. */
    public const PAGES = [
        BooksAuditFinding::class => '/legal/audit/findings/',
        ClosingPeriod::class => '/legal/closing/',
        // Not of this centre. What is asked for a group waits where every other decision waits.
        ConsolidationGroup::class => '/finance/consolidation/',
        CountryPack::class => '/legal/rules/packs/',
        ExpansionStudy::class => '/legal/expansion/',
        IntercompanyArrangement::class => '/legal/cross-border/agreements/',
        Jurisdiction::class => '/legal/jurisdictions/',
        LegalAuditRun::class => '/legal/audit/periods/',
        LegalCase::class => '/legal/cases/',
        LegalContractText::class => '/legal/documents/contracts/',
        LegalCorrespondence::class => '/legal/correspondence/',
        LegalDataRoom::class => '/legal/data-room/',
        LegalDocument::class => '/legal/documents/',
        LegalEntity::class => '/legal/entities/',
        LegalExecutiveRun::class => '/legal/workspace/reviews/',
        LegalFiling::class => '/legal/filings/',
        LegalGovernanceAct::class => '/legal/governance/',
        LegalGuardrailDecision::class => '/legal/guardrails/decisions/',
        LegalGuardrailPolicy::class => '/legal/guardrails/policies/',
        LegalObligation::class => '/legal/status/',
        LegalOfficerRun::class => '/legal/officer/runs/',
        LegalRisk::class => '/legal/risks/',
        LegalRuleVersion::class => '/legal/rules/versions/',
        LegalSource::class => '/legal/sources/',
        LegalSourceChange::class => '/legal/sources/changes/',
        ProductAdverseEvent::class => '/legal/products/reports/',
        ProductComplianceProfile::class => '/legal/products/files/',
        ProductRecall::class => '/legal/products/recalls/',
        RelatedParty::class => '/legal/cross-border/related-parties/',
        TransferPricingWorkpaper::class => '/legal/cross-border/transfer-pricing/',
        WhatIfScenario::class => '/legal/simulator/',
        // Not a legal record. A decision is asked about it as about the rest, and it is read where it is given.
        AccountRecovery::class => '/admin/recoveries/',
    ];

    /** What is read on the page of something else: the column that names it, and what that is. */
    public const PART_OF = [
        ClosingBlocker::class => ['closing_period_id', ClosingPeriod::class],
        ClosingException::class => ['closing_period_id', ClosingPeriod::class],
        LegalAccountingImport::class => ['legal_entity_id', LegalEntity::class],
        LegalBookAttestation::class => ['legal_entity_id', LegalEntity::class],
        LegalDividendPayment::class => ['legal_governance_act_id', LegalGovernanceAct::class],
        LegalEntityRegistration::class => ['legal_entity_id', LegalEntity::class],
        LegalGovernanceActRegistration::class => ['legal_governance_act_id', LegalGovernanceAct::class],
        LegalGuardrailPolicyVersion::class => ['legal_guardrail_policy_id', LegalGuardrailPolicy::class],
        LegalObligationEvidence::class => ['legal_obligation_id', LegalObligation::class],
        LegalObligationOverride::class => ['legal_obligation_id', LegalObligation::class],
        LegalRiskFine::class => ['legal_risk_id', LegalRisk::class],
        LegalRuleMergeReview::class => ['country_pack_id', CountryPack::class],
        LegalRuleResearchRun::class => ['jurisdiction_id', Jurisdiction::class],
        LegalSourceSearch::class => ['jurisdiction_id', Jurisdiction::class],
        LegalExchangeRateList::class => ['jurisdiction_id', Jurisdiction::class],
        LegalSourceVersion::class => ['legal_source_id', LegalSource::class],
        // A claim is decided for one market, on the product's papers for it, and each of those is read there.
        ProductClaimVerdict::class => ['product_compliance_profile_id', ProductComplianceProfile::class],
        ProductClassification::class => ['product_compliance_profile_id', ProductComplianceProfile::class],
        ProductComplianceRecord::class => ['product_compliance_profile_id', ProductComplianceProfile::class],
        ProductImportRestriction::class => ['product_compliance_profile_id', ProductComplianceProfile::class],
        ProductMarketParty::class => ['product_compliance_profile_id', ProductComplianceProfile::class],
        ProductSafetyDocument::class => ['product_compliance_profile_id', ProductComplianceProfile::class],
        ProductRecallText::class => ['product_recall_id', ProductRecall::class],
    ];

    /** What stands as a line in a list, and has no page of its own. */
    public const LISTED_ON = [
        CrossBorderDetermination::class => '/legal/cross-border/presence',
        IntercompanyRelationship::class => '/legal/cross-border/related-parties',
        LegalTaxCredit::class => '/legal/tax-ledger/credits',
        LegalTaxLiabilityEvent::class => '/legal/tax-ledger',
        LegalTaxBookEntry::class => '/legal/tax-ledger',
        LegalTaxPeriodResult::class => '/legal/tax-ledger/results',
        LegalTaxProvision::class => '/legal/tax-ledger/provisions',
        ProductSiteCertificate::class => '/legal/products/parties',
        TaxTreatyVersion::class => '/legal/cross-border/treaties',
        // Not a legal record. A plan is decided on where the cash it changes is forecast.
        CashFlowAssumption::class => '/cash-flow',
        // Likewise: what an expense account is for is decided where those accounts are listed.
        ExpenseKindClassification::class => '/finance/account-kinds',
    ];

    /** What one company of a legal entity keeps, and another company of the same entity does not open. */
    public const KEPT_BY_ONE_COMPANY = [ProductAdverseEvent::class, ProductComplianceProfile::class, ProductRecall::class];

    /** What a group of companies rests on, each read under the group. */
    public const OF_A_GROUP = [
        ConsolidationStructure::class => 'structures',
        ConsolidationPolicy::class => 'policies',
        ConsolidationChart::class => 'charts',
        ConsolidationAdjustment::class => 'entries',
    ];

    public static function of(?string $path, ?int $legalEntityId): ?string
    {
        if ($path === null || $legalEntityId === null || ! str_starts_with($path, '/legal/') || str_contains($path, 'entity=')) {
            return $path;
        }

        return $path.(str_contains($path, '?') ? '&' : '?').'entity='.$legalEntityId;
    }

    /** The books of a company, where what is recorded in them is reviewed and approved. */
    public static function booksOf(int $legalEntityId): string
    {
        return self::PAGES[LegalEntity::class].$legalEntityId.'/money';
    }

    /** One engagement as whoever gave it reads it. The adviser has pages of their own. */
    public static function engagement(int $legalEntityId, int $id): string
    {
        return '/legal/advisors/'.$legalEntityId.'/engagements/'.$id;
    }

    /** What an adviser from outside starts on: their own engagement with one entity. */
    public static function portal(int $legalEntityId): string
    {
        return '/legal/portal?entity='.$legalEntityId;
    }

    /** The page a record is read on: its own, or the page of what it is a part of. */
    public static function about(?Model $record): ?string
    {
        return match (true) {
            $record === null => null,
            isset(self::PAGES[$record::class]) => self::PAGES[$record::class].$record->getKey(),
            isset(self::PART_OF[$record::class]) => self::partOf($record),
            isset(self::LISTED_ON[$record::class]) => self::LISTED_ON[$record::class],
            isset(self::OF_A_GROUP[$record::class]) => self::PAGES[ConsolidationGroup::class].$record->consolidation_group_id.'/'.self::OF_A_GROUP[$record::class].'/'.$record->getKey(),
            // What was asked for is read beside the finding it was asked about.
            $record instanceof LegalAuditRemediationRequest => $record->books_audit_finding_id === null
                ? self::PAGES[LegalAuditRun::class].$record->finding->legal_audit_run_id
                : self::PAGES[BooksAuditFinding::class].$record->books_audit_finding_id,
            // What passes between a business and its adviser is read with the engagement it was under.
            $record instanceof LegalAdviceReview, $record instanceof LegalAdviceRequest => self::engagement((int) $record->legal_entity_id, (int) $record->engagement_id),
            // A colleague is let in the same way, and has no page for it.
            $record instanceof UserLegalEntityAccess => $record->isAnEngagement() ? self::engagement((int) $record->legal_entity_id, (int) $record->id) : null,
            // A rule says nothing until a version of it does, so it is read with its pack.
            $record instanceof LegalRule => self::PAGES[CountryPack::class].$record->country_pack_id.'?rule='.$record->id,
            $record instanceof CountryPackVersion => self::PAGES[CountryPack::class].$record->country_pack_id.'?version='.$record->id,
            $record instanceof LegalLifecycleStage => self::PAGES[LegalEntity::class].$record->legal_entity_id.'/lifecycle',
            $record instanceof ComplianceRecord => DueItem::page((string) $record->module_key, DueItem::RECORD, (int) $record->id),
            $record instanceof ComplianceRequirement => DueItem::page((string) $record->module_key, DueItem::REQUIREMENT, (int) $record->id),
            // A suggestion is decided on where they all wait, and what was tried outside is read in its list.
            $record instanceof LegalOfficerProposal => '/legal/officer?suggestion='.$record->id,
            $record instanceof LegalOutwardAttempt => '/legal/approvals/outside?attempt='.$record->id,
            $record instanceof LegalOutwardOutcome => '/legal/approvals/outside?outcome='.$record->id,
            // Every treaty is on one page, and this one is open on it.
            $record instanceof TaxTreaty => '/legal/cross-border/treaties?treaty='.$record->id,
            // What is told of a company in the strategic center names it, as the page remembers the last one that was read.
            $record instanceof WorkforceOrder => '/workforce/work/'.$record->id.'?office='.$record->office_id,
            $record instanceof StrategyBrief => '/strategy/briefings/'.$record->id.'?entity='.$record->legal_entity_id,
            $record instanceof StrategyDecision => '/strategy/decisions/'.$record->id.'?entity='.$record->legal_entity_id,
            $record instanceof StrategyDecisionVersion => '/strategy/decisions/'.$record->decision_id.'?entity='.$record->legal_entity_id,
            $record instanceof StrategyBoardResult => '/strategy/war-room/'.$record->session_id.'?entity='.$record->legal_entity_id,
            $record instanceof StrategyCapitalOption => '/strategy/capital-options/'.$record->id.'?entity='.$record->legal_entity_id,
            $record instanceof StrategyIncident => '/strategy/incidents/'.$record->id.'?entity='.$record->legal_entity_id,
            $record instanceof StrategyRemedy => '/strategy/incidents/'.$record->incident_id.'?entity='.$record->legal_entity_id,
            $record instanceof StrategyGuardianProposal => '/strategy/guardians/'.$record->watcher->guardian.'?entity='.$record->legal_entity_id,
            $record instanceof StrategyOpportunity => '/strategy/pipeline/'.$record->id.'?entity='.$record->legal_entity_id,
            $record instanceof StrategyOpportunityMove => '/strategy/pipeline/'.$record->opportunity_id.'?entity='.$record->legal_entity_id,
            $record instanceof StrategyPaper => '/strategy/papers/'.$record->id.'?entity='.$record->legal_entity_id,
            $record instanceof ConnectBudget => '/enterprise/integrations?companies='.$record->legal_entity_id,
            $record instanceof BudgetVersion => '/enterprise/budgets/'.$record->id.'?entity='.$record->legal_entity_id,
            $record instanceof EnterpriseSupplyRule => '/enterprise/supply/rules?entity='.$record->legal_entity_id,
            $record instanceof EnterpriseTerm => '/enterprise/agreements/'.$record->id.'?entity='.$record->legal_entity_id,
            $record instanceof ConnectManifest => '/enterprise/connectors/written/'.$record->id.'?entity='.$record->legal_entity_id,
            $record instanceof EnterprisePriceRule => '/enterprise/commerce/price-rules?entity='.$record->legal_entity_id,
            $record instanceof EnterpriseImprovement => '/enterprise/excellence/improvements/'.$record->id.'?entity='.$record->legal_entity_id,
            $record instanceof EnterpriseLeak => '/enterprise/leaks/'.$record->id.'?entity='.$record->legal_entity_id,
            $record instanceof FabricCase => '/enterprise/cases/'.$record->id.'?entity='.$record->legal_entity_id,
            // Whether two records belong together, and what may pass, is answered where all such requests wait.
            $record instanceof FabricTie, $record instanceof FabricCaseRule => '/enterprise/cases/tolerances?entity='.$record->legal_entity_id,
            // Work has no page of its own. It is found on the list of whoever holds it.
            $record instanceof Task => '/legal/inbox?task='.$record->id,
            // Kept at a desk, so the phone opens the filings that use them.
            $record instanceof LegalFormDefinition => '/legal/filings/forms/'.$record->id,
            $record instanceof LegalTaxonomy => '/legal/filings/taxonomies/'.$record->id,
            $record instanceof LegalFormLayout => '/legal/filings/layouts/'.$record->id,
            $record instanceof ComplianceControl => DueItem::page(ComplianceModuleRegistry::INTERNAL_CONTROLS, DueItem::CONTROL_TEST, (int) $record->id),
            $record instanceof ComplianceNotice => self::about($record->record),
            $record instanceof ComplianceWorkflowRunStep => self::about($record->run?->record ?? $record->run?->requirement ?? $record->run?->obligation)
                ?? ($record->run?->workflow === null ? null : DueItem::page((string) $record->run->workflow->module_key, DueItem::WORKFLOW_STEP, (int) $record->id)),
            // Somebody from outside is asked about where they are engaged. A colleague has no page here.
            $record instanceof User => $record->isFromOutside() ? '/legal/advisors/'.$record->id : null,
            // A company stands in the centre by the audit of its books.
            $record instanceof Company => '/legal/audit?company='.$record->id,
            // What is asked about a product is whether to buy it. Its papers have a file of their own.
            $record instanceof Product => '/reorder?product='.$record->id,
            default => null,
        };
    }

    /**
     * The page of what a piece of work is about.
     *
     * Work stays on the lists of whoever may see it when they turn to another company. What one company
     * keeps opens on that company alone, so its address says which. It is made from the work itself,
     * because from another company the record is out of view.
     */
    public static function ofWork(Task $task): ?string
    {
        return $task->company_id !== null && in_array($task->subject_type, self::KEPT_BY_ONE_COMPANY, true)
            ? self::PAGES[$task->subject_type].$task->subject_id.'?company='.$task->company_id
            : self::about($task->subject);
    }

    private static function partOf(Model $record): ?string
    {
        [$column, $of] = self::PART_OF[$record::class];
        $id = $record->getAttribute($column);

        if ($id === null) {
            return null;
        }

        // A period is read in its company's books. Whoever was asked for something is told of it while
        // they look at another, so the address says which.
        $books = $record instanceof ClosingBlocker && $record->company_id !== null ? '?company='.$record->company_id : '';

        // The books a company keeps here are one part of its page.
        $part = $record instanceof LegalAccountingImport || $record instanceof LegalBookAttestation ? '/money' : '';

        return self::PAGES[$of].$id.$part.$books;
    }
}
