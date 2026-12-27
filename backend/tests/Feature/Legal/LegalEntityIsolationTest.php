<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Agents\ExecutiveRoles;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Intelligence\Audit\BooksAudit;
use App\Domain\Legal\Audit\AuditPeriod;
use App\Domain\Legal\Audit\FindingConfidence;
use App\Domain\Legal\Audit\FindingType;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\Cases\CaseVocabulary;
use App\Domain\Legal\Closing\ChecklistRegistry;
use App\Domain\Legal\Documents\Contracts\ContractVocabulary;
use App\Domain\Legal\Documents\CorrespondenceVocabulary;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\Documents\Reading\Clause;
use App\Domain\Legal\Expansion\ExpansionDimension;
use App\Domain\Legal\Expansion\ExpansionStudyVersion;
use App\Domain\Legal\Governance\GovernanceActKind;
use App\Domain\Legal\LegalEntityDirectory;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Domain\Legal\Modules\Controls\ControlVocabulary;
use App\Domain\Legal\Modules\Cost\LegalCostVocabulary;
use App\Domain\Legal\Modules\Reports\ComplianceReports;
use App\Domain\Legal\Modules\Sanctions\SanctionsVocabulary;
use App\Domain\Legal\Officer\AutonomyCatalogue;
use App\Domain\Legal\Restore\EntityRestore;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\CorporateTaxComputation;
use App\Domain\Legal\Tax\TaxComputation;
use App\Domain\Legal\Tower\MadeOf;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\Statements\FinancialStatements;
use App\Models\AdviserAssignment;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\BooksAuditFinding;
use App\Models\BooksAuditSweep;
use App\Models\ClosingBlocker;
use App\Models\ClosingDocument;
use App\Models\ClosingPackage;
use App\Models\ClosingPeriod;
use App\Models\ClosingVersion;
use App\Models\Company;
use App\Models\CompanyMailbox;
use App\Models\ComplianceAssessment;
use App\Models\ComplianceControl;
use App\Models\ComplianceControlException;
use App\Models\ComplianceControlTest;
use App\Models\ComplianceEvidence;
use App\Models\ComplianceNotice;
use App\Models\ComplianceRecord;
use App\Models\ComplianceRecordAmount;
use App\Models\ComplianceRecordDeadline;
use App\Models\ComplianceRecordLink;
use App\Models\ComplianceRecordReading;
use App\Models\ComplianceReportDefinition;
use App\Models\ComplianceRequirement;
use App\Models\ComplianceRequirementControl;
use App\Models\ComplianceWorkflow;
use App\Models\ComplianceWorkflowRun;
use App\Models\ComplianceWorkflowRunStep;
use App\Models\ComplianceWorkflowStep;
use App\Models\Concerns\CompanyScoped;
use App\Models\CountryPack;
use App\Models\CountryPackVersion;
use App\Models\CrossBorderDetermination;
use App\Models\CrossBorderFact;
use App\Models\CrossBorderPresence;
use App\Models\ExpansionStudy;
use App\Models\IntercompanyAllocationShare;
use App\Models\IntercompanyArrangement;
use App\Models\IntercompanyArrangementEntry;
use App\Models\IntercompanyArrangementEvidence;
use App\Models\IntercompanyLink;
use App\Models\IntercompanyRelationship;
use App\Models\Invoice;
use App\Models\Jurisdiction;
use App\Models\LegalAccountingEntry;
use App\Models\LegalAccountingImport;
use App\Models\LegalAdviceNote;
use App\Models\LegalAdviceRequest;
use App\Models\LegalAdviceReview;
use App\Models\LegalAuditFinding;
use App\Models\LegalAuditPeriod;
use App\Models\LegalAuditRemediationRequest;
use App\Models\LegalAuditRun;
use App\Models\LegalAuthority;
use App\Models\LegalBankOpening;
use App\Models\LegalBookAttestation;
use App\Models\LegalBookBalance;
use App\Models\LegalBookExpectation;
use App\Models\LegalBookGap;
use App\Models\LegalBookRule;
use App\Models\LegalBookSensitiveAccount;
use App\Models\LegalCase;
use App\Models\LegalCaseChange;
use App\Models\LegalCaseRisk;
use App\Models\LegalChangeImpact;
use App\Models\LegalChangeRecommendation;
use App\Models\LegalContractText;
use App\Models\LegalContractTextVersion;
use App\Models\LegalCorrespondence;
use App\Models\LegalCorrespondenceDraft;
use App\Models\LegalCorrespondenceEvent;
use App\Models\LegalCorrespondenceRequirement;
use App\Models\LegalCost;
use App\Models\LegalDataRoom;
use App\Models\LegalDataRoomDocument;
use App\Models\LegalDataRoomLink;
use App\Models\LegalDiscovery;
use App\Models\LegalDividendPayment;
use App\Models\LegalDocument;
use App\Models\LegalDocumentDecision;
use App\Models\LegalDocumentExtraction;
use App\Models\LegalDocumentFinding;
use App\Models\LegalDocumentLink;
use App\Models\LegalEntity;
use App\Models\LegalEntityChange;
use App\Models\LegalEntityCompany;
use App\Models\LegalEntityEstablishment;
use App\Models\LegalEntityFact;
use App\Models\LegalEntityModuleDecision;
use App\Models\LegalEntityModuleSwitch;
use App\Models\LegalEntityRegistration;
use App\Models\LegalEntitySuccession;
use App\Models\LegalExchangeRateList;
use App\Models\LegalExecutiveRun;
use App\Models\LegalExecutiveStep;
use App\Models\LegalFiling;
use App\Models\LegalFilingArtifact;
use App\Models\LegalFilingEndpoint;
use App\Models\LegalFilingSubmission;
use App\Models\LegalFormDefinition;
use App\Models\LegalFormLayout;
use App\Models\LegalFormLayoutFile;
use App\Models\LegalGovernanceAct;
use App\Models\LegalGovernanceActRegistration;
use App\Models\LegalGovernanceOutcome;
use App\Models\LegalGuardrailDecision;
use App\Models\LegalGuardrailPolicy;
use App\Models\LegalGuardrailPolicyVersion;
use App\Models\LegalGuardrailRelease;
use App\Models\LegalHolidayYear;
use App\Models\LegalHostRule;
use App\Models\LegalLifecycleCase;
use App\Models\LegalLifecycleStage;
use App\Models\LegalMonitoringFinding;
use App\Models\LegalMonitoringRun;
use App\Models\LegalObligation;
use App\Models\LegalObligationContribution;
use App\Models\LegalObligationEscalation;
use App\Models\LegalObligationEvaluation;
use App\Models\LegalObligationEvidence;
use App\Models\LegalObligationException;
use App\Models\LegalObligationOverride;
use App\Models\LegalObservedSource;
use App\Models\LegalOfficerItem;
use App\Models\LegalOfficerMandate;
use App\Models\LegalOfficerProposal;
use App\Models\LegalOfficerRun;
use App\Models\LegalOfficerStep;
use App\Models\LegalOnboarding;
use App\Models\LegalOutwardAttempt;
use App\Models\LegalOutwardOutcome;
use App\Models\LegalPenaltyEstimate;
use App\Models\LegalResearchErrand;
use App\Models\LegalResearchPreference;
use App\Models\LegalRestatement;
use App\Models\LegalRisk;
use App\Models\LegalRiskChange;
use App\Models\LegalRiskEvidence;
use App\Models\LegalRiskFine;
use App\Models\LegalRule;
use App\Models\LegalRuleMergeReview;
use App\Models\LegalRuleResearchRun;
use App\Models\LegalRuleVersion;
use App\Models\LegalSource;
use App\Models\LegalSourceChange;
use App\Models\LegalSourceCheck;
use App\Models\LegalSourceFind;
use App\Models\LegalSourceSearch;
use App\Models\LegalSourceText;
use App\Models\LegalSourceVersion;
use App\Models\LegalStandingTask;
use App\Models\LegalTaxAdjustment;
use App\Models\LegalTaxBookEntry;
use App\Models\LegalTaxCredit;
use App\Models\LegalTaxLiabilityEvent;
use App\Models\LegalTaxonomy;
use App\Models\LegalTaxonomyFile;
use App\Models\LegalTaxonomyMapping;
use App\Models\LegalTaxPayment;
use App\Models\LegalTaxPeriodResult;
use App\Models\LegalTaxPlaceFigure;
use App\Models\LegalTaxProvision;
use App\Models\LegalTaxRefundClaim;
use App\Models\LegalTaxRefundStep;
use App\Models\Partner;
use App\Models\Product;
use App\Models\ProductAdverseEvent;
use App\Models\ProductAdverseEventChange;
use App\Models\ProductClaim;
use App\Models\ProductClaimVerdict;
use App\Models\ProductClassification;
use App\Models\ProductComplianceProfile;
use App\Models\ProductComplianceRecord;
use App\Models\ProductFormulation;
use App\Models\ProductFormulationIngredient;
use App\Models\ProductImportRestriction;
use App\Models\ProductLabel;
use App\Models\ProductMarketParty;
use App\Models\ProductParty;
use App\Models\ProductRecall;
use App\Models\ProductRecallBatch;
use App\Models\ProductRecallEvent;
use App\Models\ProductRecallMarket;
use App\Models\ProductRecallText;
use App\Models\ProductSafetyDocument;
use App\Models\ProductSite;
use App\Models\ProductSiteCertificate;
use App\Models\ProductSiteCertificateCoverage;
use App\Models\RelatedParty;
use App\Models\RelatedPartyFact;
use App\Models\SanctionsListVersion;
use App\Models\SanctionsPotentialMatch;
use App\Models\SanctionsScreeningRun;
use App\Models\SavedAnalysis;
use App\Models\SupplyClassification;
use App\Models\Task;
use App\Models\TaxTreaty;
use App\Models\TaxTreatyVersion;
use App\Models\TransferPricingWorkpaper;
use App\Models\User;
use App\Models\WhatIfScenarioRun;
use App\Providers\Legal\TaxWorkingRecords;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EngagesAnAdviser;
use Tests\Support\EnterpriseRecords;
use Tests\Support\RestoresFromACopy;
use Tests\Support\StrategyRecords;
use Tests\TestCase;

/**
 * V4 §29's isolation gate, proved rather than asserted in a document.
 *
 * §33 puts this milestone's tests before its features — "isolation tests first" — and §29 is
 * specific about what has to hold: "Legal entities without Odoo must have the same fail-closed
 * authorization, not an unscoped exception", and "shared source IDs are never globally unique".
 *
 * The fixtures here deliberately collide. Both Odoo accounts hold a company with `odoo_id` 1, both
 * have a legal entity, and the test asks whether a grant on one account reaches the other's legal
 * records. Nothing proves isolation unless the ids actually clash: a test with distinct ids passes
 * on a system with no isolation at all.
 */
final class LegalEntityIsolationTest extends TestCase
{
    use EngagesAnAdviser;
    use RefreshDatabase;
    use RestoresFromACopy;

    /**
     * Every model carrying `LegalEntityScoped`, with the entity-id column the scope applies.
     *
     * The data set exists so that a model added later with the trait and no test is caught by
     * `every_scoped_model_is_in_this_data_set` below, rather than shipping with nobody having
     * checked it fails closed.
     *
     * @return iterable<string, array{class-string, string}>
     */
    public static function scopedModels(): iterable
    {
        yield 'legal entity' => [LegalEntity::class, 'id'];
        yield 'company link' => [LegalEntityCompany::class, 'legal_entity_id'];
        yield 'dated fact' => [LegalEntityFact::class, 'legal_entity_id'];
        yield 'establishment' => [LegalEntityEstablishment::class, 'legal_entity_id'];
        yield 'registration' => [LegalEntityRegistration::class, 'legal_entity_id'];
        yield 'change to a record' => [LegalEntityChange::class, 'legal_entity_id'];
        yield 'work of forming or closing' => [LegalLifecycleCase::class, 'legal_entity_id'];
        yield 'step of that work' => [LegalLifecycleStage::class, 'legal_entity_id'];
        yield 'request to a bank' => [LegalBankOpening::class, 'legal_entity_id'];
        yield 'what came of a decision' => [LegalGovernanceOutcome::class, 'legal_entity_id'];
        yield 'one company following another' => [LegalEntitySuccession::class, 'legal_entity_id'];
        yield 'what was paid of a dividend' => [LegalDividendPayment::class, 'legal_entity_id'];
        yield 'entering a company' => [LegalOnboarding::class, 'legal_entity_id'];
        yield 'a file of its own books' => [LegalAccountingImport::class, 'legal_entity_id'];
        yield 'an entry in its own books' => [LegalAccountingEntry::class, 'legal_entity_id'];
        yield 'who answers for its own books' => [LegalBookRule::class, 'legal_entity_id'];
        yield 'an account closed to most' => [LegalBookSensitiveAccount::class, 'legal_entity_id'];
        yield 'what is expected in its own books' => [LegalBookExpectation::class, 'legal_entity_id'];
        yield 'what a paper says an account held' => [LegalBookBalance::class, 'legal_entity_id'];
        yield 'what its own books are short of' => [LegalBookGap::class, 'legal_entity_id'];
        yield 'a word that a month is complete' => [LegalBookAttestation::class, 'legal_entity_id'];
        yield 'obligation' => [LegalObligation::class, 'legal_entity_id'];
        yield 'obligation evidence' => [LegalObligationEvidence::class, 'legal_entity_id'];
        yield 'obligation contribution' => [LegalObligationContribution::class, 'legal_entity_id'];
        yield 'obligation exception' => [LegalObligationException::class, 'legal_entity_id'];
        yield 'obligation override' => [LegalObligationOverride::class, 'legal_entity_id'];
        yield 'obligation evaluation' => [LegalObligationEvaluation::class, 'legal_entity_id'];
        yield 'obligation escalation' => [LegalObligationEscalation::class, 'legal_entity_id'];
        yield 'change impact' => [LegalChangeImpact::class, 'legal_entity_id'];
        yield 'monitoring run' => [LegalMonitoringRun::class, 'legal_entity_id'];
        yield 'monitoring finding' => [LegalMonitoringFinding::class, 'legal_entity_id'];
        yield 'standing task' => [LegalStandingTask::class, 'legal_entity_id'];
        yield 'restatement' => [LegalRestatement::class, 'legal_entity_id'];
        yield 'legal risk' => [LegalRisk::class, 'legal_entity_id'];
        yield 'risk evidence' => [LegalRiskEvidence::class, 'legal_entity_id'];
        yield 'correction of a risk' => [LegalRiskChange::class, 'legal_entity_id'];
        yield 'decision about a fine' => [LegalRiskFine::class, 'legal_entity_id'];
        yield 'penalty estimate' => [LegalPenaltyEstimate::class, 'legal_entity_id'];
        yield 'legal case' => [LegalCase::class, 'legal_entity_id'];
        yield 'what a case concerns' => [LegalCaseRisk::class, 'legal_entity_id'];
        yield 'correction of a case' => [LegalCaseChange::class, 'legal_entity_id'];
        yield 'governance act' => [LegalGovernanceAct::class, 'legal_entity_id'];
        yield 'governance proof' => [LegalGovernanceActRegistration::class, 'legal_entity_id'];
        yield 'tax adjustment' => [LegalTaxAdjustment::class, 'legal_entity_id'];
        yield 'figure of a place that taxes the profit' => [LegalTaxPlaceFigure::class, 'legal_entity_id'];
        yield 'tax provision' => [LegalTaxProvision::class, 'legal_entity_id'];
        yield 'tax credit' => [LegalTaxCredit::class, 'legal_entity_id'];
        yield 'tax payment' => [LegalTaxPayment::class, 'legal_entity_id'];
        yield 'tax tied to an entry in the books' => [LegalTaxBookEntry::class, 'legal_entity_id'];
        yield 'tax liability event' => [LegalTaxLiabilityEvent::class, 'legal_entity_id'];
        yield 'tax refund claim' => [LegalTaxRefundClaim::class, 'legal_entity_id'];
        yield 'tax refund step' => [LegalTaxRefundStep::class, 'legal_entity_id'];
        yield 'tax period result' => [LegalTaxPeriodResult::class, 'legal_entity_id'];
        yield 'audit run' => [LegalAuditRun::class, 'legal_entity_id'];
        yield 'audit period' => [LegalAuditPeriod::class, 'legal_entity_id'];
        yield 'audit finding' => [LegalAuditFinding::class, 'legal_entity_id'];
        yield 'audit remediation request' => [LegalAuditRemediationRequest::class, 'legal_entity_id'];
        yield 'product compliance file' => [ProductComplianceProfile::class, 'legal_entity_id'];
        yield 'product compliance record' => [ProductComplianceRecord::class, 'legal_entity_id'];
        yield 'product classification' => [ProductClassification::class, 'legal_entity_id'];
        yield 'product party' => [ProductParty::class, 'legal_entity_id'];
        yield 'product site' => [ProductSite::class, 'legal_entity_id'];
        yield 'product market party' => [ProductMarketParty::class, 'legal_entity_id'];
        yield 'product site certificate' => [ProductSiteCertificate::class, 'legal_entity_id'];
        yield 'product site certificate coverage' => [ProductSiteCertificateCoverage::class, 'legal_entity_id'];
        yield 'product formulation' => [ProductFormulation::class, 'legal_entity_id'];
        yield 'product formulation ingredient' => [ProductFormulationIngredient::class, 'legal_entity_id'];
        yield 'product label' => [ProductLabel::class, 'legal_entity_id'];
        yield 'product claim' => [ProductClaim::class, 'legal_entity_id'];
        yield 'product claim verdict' => [ProductClaimVerdict::class, 'legal_entity_id'];
        yield 'product safety document' => [ProductSafetyDocument::class, 'legal_entity_id'];
        yield 'product import restriction' => [ProductImportRestriction::class, 'legal_entity_id'];
        yield 'product adverse event' => [ProductAdverseEvent::class, 'legal_entity_id'];
        yield 'product adverse event corrected' => [ProductAdverseEventChange::class, 'legal_entity_id'];
        yield 'product recall' => [ProductRecall::class, 'legal_entity_id'];
        yield 'product recall market' => [ProductRecallMarket::class, 'legal_entity_id'];
        yield 'product recall batch' => [ProductRecallBatch::class, 'legal_entity_id'];
        yield 'product recall event' => [ProductRecallEvent::class, 'legal_entity_id'];
        yield 'product recall text' => [ProductRecallText::class, 'legal_entity_id'];

        yield 'supply classification' => [SupplyClassification::class, 'legal_entity_id'];
        yield 'supply across a border' => [CrossBorderFact::class, 'legal_entity_id'];
        yield 'presence abroad' => [CrossBorderPresence::class, 'legal_entity_id'];
        yield 'cross-border answer' => [CrossBorderDetermination::class, 'legal_entity_id'];
        yield 'related party' => [RelatedParty::class, 'legal_entity_id'];
        yield 'fact about a related party' => [RelatedPartyFact::class, 'legal_entity_id'];
        yield 'relationship between two entities' => [IntercompanyRelationship::class, 'legal_entity_id'];
        yield 'link between two documents' => [IntercompanyLink::class, 'legal_entity_id'];
        yield 'arrangement with a related party' => [IntercompanyArrangement::class, 'legal_entity_id'];
        yield 'entry under an arrangement' => [IntercompanyArrangementEntry::class, 'legal_entity_id'];
        yield 'share of a cost' => [IntercompanyAllocationShare::class, 'legal_entity_id'];
        yield 'evidence for an arrangement' => [IntercompanyArrangementEvidence::class, 'legal_entity_id'];
        yield 'transfer pricing workpaper' => [TransferPricingWorkpaper::class, 'legal_entity_id'];

        // §22 and §23. `LegalCorrespondenceEvent` is deliberately absent: it carries a
        // `legal_entity_id` for the composite foreign key that pins each event to its own thread's
        // entity, but it is not itself scoped — it is reached only through the scoped relation, so
        // scoping it would add a second filter over rows the first one already decided.
        yield 'legal document' => [LegalDocument::class, 'legal_entity_id'];
        yield 'correspondence' => [LegalCorrespondence::class, 'legal_entity_id'];
        yield 'words of a reply' => [LegalCorrespondenceDraft::class, 'legal_entity_id'];
        yield 'draft or template of a contract' => [LegalContractText::class, 'legal_entity_id'];
        yield 'words of such a draft' => [LegalContractTextVersion::class, 'legal_entity_id'];
        yield 'item a letter asks for' => [LegalCorrespondenceRequirement::class, 'legal_entity_id'];
        yield 'document reading' => [LegalDocumentExtraction::class, 'legal_entity_id'];
        yield 'document clause' => [LegalDocumentFinding::class, 'legal_entity_id'];
        yield 'why a document was held' => [LegalDocumentDecision::class, 'legal_entity_id'];
        yield 'document link' => [LegalDocumentLink::class, 'legal_entity_id'];
        yield 'a move in the correspondence' => [LegalCorrespondenceEvent::class, 'legal_entity_id'];

        yield 'screening run' => [SanctionsScreeningRun::class, 'legal_entity_id'];
        yield 'potential match' => [SanctionsPotentialMatch::class, 'legal_entity_id'];
        yield 'internal control' => [ComplianceControl::class, 'legal_entity_id'];
        yield 'control test' => [ComplianceControlTest::class, 'legal_entity_id'];
        yield 'control exception' => [ComplianceControlException::class, 'legal_entity_id'];
        yield 'legal cost' => [LegalCost::class, 'legal_entity_id'];

        yield 'compliance record' => [ComplianceRecord::class, 'legal_entity_id'];
        yield 'compliance record amount' => [ComplianceRecordAmount::class, 'legal_entity_id'];
        yield 'compliance record link' => [ComplianceRecordLink::class, 'legal_entity_id'];
        yield 'compliance record deadline' => [ComplianceRecordDeadline::class, 'legal_entity_id'];
        yield 'compliance record reading' => [ComplianceRecordReading::class, 'legal_entity_id'];
        yield 'compliance notice' => [ComplianceNotice::class, 'legal_entity_id'];
        yield 'compliance requirement' => [ComplianceRequirement::class, 'legal_entity_id'];
        yield 'compliance assessment' => [ComplianceAssessment::class, 'legal_entity_id'];
        yield 'compliance evidence' => [ComplianceEvidence::class, 'legal_entity_id'];
        yield 'control a requirement rests on' => [ComplianceRequirementControl::class, 'legal_entity_id'];
        yield 'compliance workflow' => [ComplianceWorkflow::class, 'legal_entity_id'];
        yield 'compliance workflow step' => [ComplianceWorkflowStep::class, 'legal_entity_id'];
        yield 'compliance workflow run' => [ComplianceWorkflowRun::class, 'legal_entity_id'];
        yield 'compliance workflow run step' => [ComplianceWorkflowRunStep::class, 'legal_entity_id'];
        yield 'compliance report definition' => [ComplianceReportDefinition::class, 'legal_entity_id'];

        yield 'leave for the legal officer' => [LegalOfficerMandate::class, 'legal_entity_id'];
        yield 'turn of the legal officer' => [LegalOfficerRun::class, 'legal_entity_id'];
        yield 'step of such a turn' => [LegalOfficerStep::class, 'legal_entity_id'];
        yield 'what a turn read or made' => [LegalOfficerItem::class, 'legal_entity_id'];
        yield 'suggestion of the legal officer' => [LegalOfficerProposal::class, 'legal_entity_id'];
        yield 'attempt to do something outside' => [LegalOutwardAttempt::class, 'legal_entity_id'];
        yield 'something done outside' => [LegalOutwardOutcome::class, 'legal_entity_id'];

        yield 'what a company had the law looked for' => [LegalResearchErrand::class, 'legal_entity_id'];
        yield 'how a company wants the law looked for' => [LegalResearchPreference::class, 'legal_entity_id'];

        yield 'question to an adviser' => [LegalAdviceReview::class, 'legal_entity_id'];
        yield 'what an adviser was given to see' => [AdviserAssignment::class, 'legal_entity_id'];
        yield 'what an adviser asks for' => [LegalAdviceRequest::class, 'legal_entity_id'];
        yield 'note between a business and its adviser' => [LegalAdviceNote::class, 'legal_entity_id'];
        yield 'room of papers' => [LegalDataRoom::class, 'legal_entity_id'];
        yield 'paper in a room' => [LegalDataRoomDocument::class, 'legal_entity_id'];
        yield 'link into a room' => [LegalDataRoomLink::class, 'legal_entity_id'];

        yield 'part turned on or off' => [LegalEntityModuleSwitch::class, 'legal_entity_id'];
        yield 'decision about such a part' => [LegalEntityModuleDecision::class, 'legal_entity_id'];

        yield 'review by the executives together' => [LegalExecutiveRun::class, 'legal_entity_id'];
        yield 'step of such a review' => [LegalExecutiveStep::class, 'legal_entity_id'];

        yield 'filing' => [LegalFiling::class, 'legal_entity_id'];
        yield 'filing document' => [LegalFilingArtifact::class, 'legal_entity_id'];
        yield 'filing submission' => [LegalFilingSubmission::class, 'legal_entity_id'];
        // The strategic center reads by the same scope, and each part of it says what its own tables are.
        yield from StrategyRecords::models();
        yield from EnterpriseRecords::models();
    }

    /**
     * The same, forty at a time.
     *
     * Each is asked by itself, over the same rows as before. What is no longer done once for each is the writing of them:
     * one of everything there is, for hundreds of kinds, was written again for every single question, and took a third of
     * an hour of every round.
     *
     * @return iterable<string, array{array<string, array{class-string, string}>}>
     */
    public static function scopedModelsByForty(): iterable
    {
        foreach (array_chunk(iterator_to_array(self::scopedModels()), 40, true) as $group) {
            yield array_key_first($group).' to '.array_key_last($group) => [$group];
        }
    }

    #[Test]
    public function every_scoped_model_is_in_this_data_set(): void
    {
        $withTrait = [];

        /** @var iterable<\SplFileInfo> $files */
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path('Models')));

        foreach ($files as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $source = (string) file_get_contents($file->getPathname());

            if (! str_contains($source, 'use LegalEntityScoped;')) {
                continue;
            }

            $withTrait[] = 'App\\Models\\'.$file->getBasename('.php');
        }

        sort($withTrait);

        $covered = array_map(static fn (array $case): string => $case[0], iterator_to_array(self::scopedModels()));
        sort($covered);

        $this->assertSame(
            $withTrait,
            $covered,
            "A model carries LegalEntityScoped and is not in this test's data set, or the other way\n"
            .'round. Every scoped model must be proved to fail closed; adding the row is the cheap '
            .'half of adding the trait.',
        );
    }

    /** @param  array<string, array{class-string, string}>  $group */
    #[Test]
    #[DataProvider('scopedModelsByForty')]
    public function a_caller_with_no_legal_entities_reads_nothing(array $group): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();

        $this->oneOfEachFor($this->entityLinkedTo($first), $first);
        $written = array_map(fn (array $one): int => $this->unscopedCount($one[0]), $group);
        $this->assertSame([], array_keys($written, 0, true), 'the fixture wrote no rows of these');

        // A user with no company access and no direct grant. Not an anonymous caller: the
        // dangerous case is a real, authenticated member of staff whose grants reach nothing here.
        $stranger = $this->userWith([]);
        $this->resolveFor($stranger);

        $told = array_map(static fn (array $one): int => $one[0]::query()->count(), $group);
        $this->assertSame([], array_filter($told), 'these answered a caller with no grants');
    }

    /** @param  array<string, array{class-string, string}>  $group */
    #[Test]
    #[DataProvider('scopedModelsByForty')]
    public function the_scope_is_the_only_filter_the_query_needs(array $group): void
    {
        $this->seedPermissions();
        [, $first, $second] = $this->seedCompanies();

        $mine = $this->entityLinkedTo($first);
        $theirs = $this->entityLinkedTo($second);

        $this->oneOfEachFor($mine, $first);
        $this->oneOfEachFor($theirs, $second);

        $reader = $this->userWith([], [$first->id]);
        $this->resolveFor($reader);

        // Whose the rows are that come back, for each kind: those of the one entity, and never none at all.
        $whose = array_map(static fn (array $one): array => $one[0]::query()->get()
            ->map(static fn (Model $row): int => (int) $row->{$one[1]})->unique()->values()->all(), $group);

        $this->assertSame(array_fill_keys(array_keys($group), [$mine->id]), $whose, 'these returned nothing for a granted reader, or a row belonging to an entity the reader does not hold');
    }

    /**
     * A study may be about a company nobody has formed, so it cannot carry the trait. Its own scope
     * has to close the same way: through the entity, or by authorship where there is none.
     */
    #[Test]
    public function an_expansion_study_is_reached_through_its_entity_or_by_its_author(): void
    {
        $this->seedPermissions();
        [, $first, $second] = $this->seedCompanies();

        $reader = $this->userWith([], [$first->id]);
        $elsewhere = $this->userWith([], [$second->id]);

        $mine = $this->studyFor($this->entityLinkedTo($first), $elsewhere);
        $this->studyFor($this->entityLinkedTo($second), $elsewhere);
        $drafted = $this->studyFor(null, $reader);
        $this->studyFor(null, $elsewhere);

        // Nobody resolved, then a signed-in member of staff whose grants reach nothing.
        $this->assertSame([], ExpansionStudy::query()->pluck('id')->all());
        $this->resolveFor($this->userWith([]));
        $this->assertSame([], ExpansionStudy::query()->pluck('id')->all());

        $this->resolveFor($reader);
        $this->assertSame(
            $this->sorted([(int) $mine->id, (int) $drafted->id]),
            $this->sorted(ExpansionStudy::query()->pluck('id')->map(intval(...))->all()),
        );
    }

    #[Test]
    public function a_grant_on_one_odoo_account_does_not_reach_the_other_accounts_legal_entity(): void
    {
        $this->seedPermissions();
        [, $alphaFirst, , , $betaFirst] = $this->seedTwoConnections();

        // The collision that matters: both accounts number their first company 1.
        $this->assertSame(1, (int) $alphaFirst->odoo_id);
        $this->assertSame(1, (int) $betaFirst->odoo_id);
        $this->assertNotSame((int) $alphaFirst->odoo_connection_id, (int) $betaFirst->odoo_connection_id);

        $alphaEntity = $this->entityLinkedTo($alphaFirst, 'Alpha Holdings');
        $betaEntity = $this->entityLinkedTo($betaFirst, 'Beta Holdings');

        $this->factFor($alphaEntity);
        $this->factFor($betaEntity);

        $reader = $this->userWith([], [$alphaFirst->id]);
        $this->resolveFor($reader);

        $this->assertSame([$alphaEntity->id], LegalEntity::query()->pluck('id')->map(intval(...))->all());
        $this->assertSame(
            [$alphaEntity->id],
            LegalEntityFact::query()->pluck('legal_entity_id')->unique()->map(intval(...))->values()->all(),
        );

        // And the provenance answers the same way: the reader reaches alpha's database and not
        // beta's, which is what §29 means by carrying "any source connection/database provenance".
        $context = app(LegalEntityContext::class);
        $this->assertSame(
            [(int) $alphaFirst->odoo_connection_id],
            $context->connectionIds(),
        );
    }

    #[Test]
    public function a_proposed_link_grants_nothing(): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();

        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Proposed Only Ltd',
            'country_code' => 'KW',
        ]);

        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'company_id' => $first->id,
            'odoo_connection_id' => $first->odoo_connection_id,
            'link_state' => LegalEntityCompany::PROPOSED,
            'proposed_at' => now(),
        ]);

        $reader = $this->userWith([], [$first->id]);
        $this->resolveFor($reader);

        $this->assertSame(
            [],
            app(LegalEntityContext::class)->grantedIds(),
            'a link awaiting a person granted access before one looked at it',
        );
        $this->assertSame(0, LegalEntity::query()->count());
    }

    #[Test]
    public function an_unlinked_link_grants_nothing(): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();

        $entity = $this->entityLinkedTo($first);
        $reader = $this->userWith([], [$first->id]);

        $this->resolveFor($reader);
        $this->assertSame([$entity->id], app(LegalEntityContext::class)->grantedIds());

        LegalEntityCompany::query()
            ->withoutLegalEntityScope()
            ->where('legal_entity_id', $entity->id)
            ->update(['link_state' => LegalEntityCompany::UNLINKED, 'unlinked_at' => now()]);

        $this->resolveFor($reader->fresh());

        $this->assertSame([], app(LegalEntityContext::class)->grantedIds());
        $this->assertSame(0, LegalEntity::query()->count());
    }

    #[Test]
    public function a_standalone_entity_needs_a_direct_grant_and_is_invisible_without_one(): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();

        $standalone = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'No ERP At All LLC',
            'country_code' => 'US',
        ]);

        $withoutGrant = $this->userWith([], [$first->id]);
        $this->resolveFor($withoutGrant);
        $this->assertSame(0, LegalEntity::query()->count(), 'a standalone entity was readable with no grant');

        $withGrant = $this->userWith([], [$first->id]);
        $withGrant->legalEntities()->attach($standalone->id);
        $this->resolveFor($withGrant->fresh());

        $this->assertSame(
            [$standalone->id],
            LegalEntity::query()->pluck('id')->map(intval(...))->all(),
        );
    }

    #[Test]
    public function narrowing_the_company_scope_narrows_the_legal_scope_but_keeps_unattached_entities(): void
    {
        $this->seedPermissions();
        [, $first, $second] = $this->seedCompanies();

        $firstEntity = $this->entityLinkedTo($first, 'First Legal');
        $secondEntity = $this->entityLinkedTo($second, 'Second Legal');

        $planned = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Planned Expansion LLC',
            'country_code' => 'AE',
            'kind' => LegalEntity::KIND_PLANNED,
            'status' => 'draft',
        ]);

        $reader = $this->userWith([], [$first->id, $second->id]);
        $reader->legalEntities()->attach($planned->id);
        $reader = $reader->fresh();

        // Both companies in scope: both entities, plus the planned one no company reaches.
        $this->resolveFor($reader, [$first->id, $second->id]);
        $this->assertSame(
            $this->sorted([$firstEntity->id, $planned->id, $secondEntity->id]),
            $this->sorted(LegalEntity::query()->pluck('id')->map(intval(...))->all()),
        );

        // Narrowed to one company: that company's entity, and still the planned one — no company
        // selection can speak to an entity that belongs to no company, so narrowing by company
        // must not be the thing that hides it.
        $this->resolveFor($reader, [$first->id]);
        $this->assertSame(
            $this->sorted([$firstEntity->id, $planned->id]),
            $this->sorted(LegalEntity::query()->pluck('id')->map(intval(...))->all()),
        );
        $this->assertSame(0, LegalEntity::query()->whereKey($secondEntity->id)->count());
    }

    #[Test]
    public function the_owner_reaches_every_entity_including_the_ones_no_company_reaches(): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();

        $linked = $this->entityLinkedTo($first);
        $standalone = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Standalone', 'country_code' => 'US',
        ]);

        $owner = $this->userWith([], [], true);
        $this->resolveFor($owner);

        $this->assertSame(
            $this->sorted([$linked->id, $standalone->id]),
            $this->sorted(LegalEntity::query()->pluck('id')->map(intval(...))->all()),
        );
    }

    #[Test]
    public function an_explicit_request_for_an_entity_the_reader_does_not_hold_resolves_to_nothing(): void
    {
        $this->seedPermissions();
        [, $first, $second] = $this->seedCompanies();

        $mine = $this->entityLinkedTo($first);
        $theirs = $this->entityLinkedTo($second);

        $reader = $this->userWith([], [$first->id]);
        $this->resolveFor($reader);

        $context = app(LegalEntityContext::class);
        $context->resolve($reader, [$theirs->id]);

        // Not a 403 naming the entity: a refusal that distinguishes "exists but not yours" from
        // "does not exist" is itself a disclosure. The intersection answers nothing, and the
        // caller cannot tell which it was.
        $this->assertSame([], $context->ids());
        $this->assertFalse($context->allows($theirs->id));
        $this->assertSame(0, LegalEntity::query()->count());

        $context->resolve($reader, [$mine->id, $theirs->id]);
        $this->assertSame([$mine->id], $context->ids());
    }

    #[Test]
    public function the_cache_fingerprint_separates_two_readers_of_the_same_entity_set(): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();
        $entity = $this->entityLinkedTo($first);

        $one = $this->userWith([], [$first->id]);
        $two = $this->userWith([], [$first->id]);

        // Both contexts, in middleware order. Resolving the legal one alone yields an empty
        // scope — correct, and documented on the class — but it is not the state a request is in.
        $this->resolveFor($one);
        $first_print = app(LegalEntityContext::class)->cacheFingerprint();

        $this->resolveFor($two);
        $second_print = app(LegalEntityContext::class)->cacheFingerprint();

        $this->assertNotSame($first_print, $second_print, '§29 requires cache isolation; two readers share a key');
        $this->assertStringContainsString((string) $entity->id, $first_print);
    }

    #[Test]
    public function the_database_refuses_a_second_live_link_on_one_company(): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();

        $this->entityLinkedTo($first, 'The Real One');

        $other = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'A Duplicate Claim', 'country_code' => 'KW',
        ]);

        // §5: "Do not duplicate a real company". Enforced by Postgres rather than by a controller,
        // because the controller is not the only writer.
        $this->expectException(QueryException::class);

        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $other->id,
            'company_id' => $first->id,
            'odoo_connection_id' => $first->odoo_connection_id,
            'link_state' => LegalEntityCompany::PROPOSED,
            'proposed_at' => now(),
        ]);
    }

    #[Test]
    public function one_legal_entity_may_hold_companies_in_two_odoo_accounts(): void
    {
        $this->seedPermissions();
        [, $alphaFirst, , , $betaFirst] = $this->seedTwoConnections();

        // §5's "multiple-source companies": the same legal person mirrored in two accounts. This
        // is the case `companies` cannot express and the reason the link table exists, so it has to
        // be provable rather than merely allowed.
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'One Company, Two Databases LLC', 'country_code' => 'AE',
        ]);

        foreach ([$alphaFirst, $betaFirst] as $company) {
            LegalEntityCompany::query()->withoutLegalEntityScope()->create([
                'legal_entity_id' => $entity->id,
                'company_id' => $company->id,
                'odoo_connection_id' => $company->odoo_connection_id,
                'link_state' => LegalEntityCompany::VERIFIED,
                'verified_by' => $this->linkVerifier()->id,
                'verified_at' => now(),
            ]);
        }

        $owner = $this->userWith([], [], true);
        $this->resolveFor($owner);

        $this->assertCount(2, $entity->fresh()->linkedCompanyIds());
        $this->assertSame(
            $this->sorted([(int) $alphaFirst->odoo_connection_id, (int) $betaFirst->odoo_connection_id]),
            app(LegalEntityContext::class)->connectionIds(),
        );

        // And a reader holding only one of the two companies still reaches the entity — it is one
        // legal person — but reaches only the database they hold.
        $reader = $this->userWith([], [$alphaFirst->id]);
        $this->resolveFor($reader);

        $this->assertSame([$entity->id], LegalEntity::query()->pluck('id')->map(intval(...))->all());
        $this->assertSame(
            [(int) $alphaFirst->odoo_connection_id],
            app(LegalEntityContext::class)->connectionIds(),
            'a grant on one account exposed the other account as a legitimate evidence source',
        );
    }

    #[Test]
    public function the_database_refuses_a_planned_entity_carrying_a_registration_number(): void
    {
        // §5: "Do not duplicate a real company or use dummy Odoo IDs." A planned entity with a
        // registration number is a dummy identifier whatever the intention, so the constraint is in
        // the schema rather than in a form.
        $this->expectException(QueryException::class);

        LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Not Yet Formed LLC',
            'country_code' => 'US',
            'kind' => LegalEntity::KIND_PLANNED,
            'registration_number' => 'WY-2027-000123',
        ]);
    }

    #[Test]
    public function a_registration_number_already_held_in_that_country_is_reported_rather_than_crashed(): void
    {
        $this->seedPermissions();

        LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'The Entity That Already Holds It',
            'country_code' => 'AE',
            'kind' => LegalEntity::KIND_REGISTERED,
            'registration_number' => 'CN-1234567',
        ]);

        $directory = app(LegalEntityDirectory::class);

        // `legal_entities_registration_unique` would refuse this insert, and a unique-index violation
        // reaches the owner as a 500 carrying a constraint name. §30 asks for identity conflicts to be
        // *detected*; this is the detection, reported as a sentence they can act on.
        $this->assertContains('already_registered_in_that_country:registration_number', $directory->problemsWith([
            'name' => 'A Second Entity Claiming The Same Number',
            'country_code' => 'ae',
            'kind' => LegalEntity::KIND_REGISTERED,
            'registration_number' => ' CN-1234567 ',
        ]), 'the comparison must survive case and surrounding space, because the index does');

        // The same number in another country is not a conflict: a registration number is issued by a
        // jurisdiction and means nothing outside it, which is why the index is on the pair.
        $this->assertSame([], $directory->problemsWith([
            'name' => 'A Kuwaiti Entity That Happens To Share A Number',
            'country_code' => 'KW',
            'kind' => LegalEntity::KIND_REGISTERED,
            'registration_number' => 'CN-1234567',
        ]));
    }

    #[Test]
    public function the_duplicate_check_sees_an_entity_this_reader_cannot(): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();

        // The holder is linked to a company this reader does not reach, so the legal-entity scope
        // hides it. That is the case a 500 would have hidden too — and the one that matters, because
        // an owner resolving a duplicate needs to know the number is taken even when they cannot see
        // by whom.
        $hidden = $this->entityLinkedTo($first, 'Hidden Holder');
        $hidden->forceFill(['country_code' => 'AE', 'registration_number' => 'CN-7654321'])->save();

        $stranger = $this->userWith([], [], false);
        $this->resolveFor($stranger, []);

        $this->assertSame(0, LegalEntity::query()->count(), 'the scope really is hiding it');

        $problems = app(LegalEntityDirectory::class)->problemsWith([
            'name' => 'Another Claimant',
            'country_code' => 'AE',
            'kind' => LegalEntity::KIND_REGISTERED,
            'registration_number' => 'CN-7654321',
        ]);

        $this->assertContains('already_registered_in_that_country:registration_number', $problems);

        // And it says only that the number is claimed. A registration number is a public identifier;
        // which entity in this installation holds it is a company fact, and §29 does not let a reader
        // learn one through a validation message.
        $this->assertSame(['already_registered_in_that_country:registration_number'], $problems);
        $this->assertStringNotContainsString('Hidden Holder', implode(' ', $problems));
    }

    #[Test]
    public function an_entity_is_not_its_own_duplicate(): void
    {
        $this->seedPermissions();

        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'An Entity Being Edited',
            'country_code' => 'AE',
            'kind' => LegalEntity::KIND_REGISTERED,
            'registration_number' => 'CN-1111111',
        ]);

        // Editing anything else about a registered entity must not report its own number as taken.
        $this->assertSame([], app(LegalEntityDirectory::class)->problemsWith(
            ['name' => 'Renamed, Same Registration'],
            $entity,
        ));
    }

    #[Test]
    public function a_proposal_is_never_authoritative(): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();
        $entity = $this->entityLinkedTo($first);

        $owner = $this->userWith([], [], true);
        $this->resolveFor($owner);

        LegalEntityFact::query()->create([
            'legal_entity_id' => $entity->id,
            'fact_key' => LegalFactKey::SHAREHOLDER,
            'value' => ['name' => 'A Person', 'percentage' => 100],
            'provenance' => LegalFactKey::ASSERTED,
            'effective_from' => '2026-01-01',
        ]);

        LegalEntityFact::query()->create([
            'legal_entity_id' => $entity->id,
            'fact_key' => LegalFactKey::SHAREHOLDER,
            'value' => ['name' => 'Extracted By A Model', 'percentage' => 60],
            'provenance' => LegalFactKey::AI_PROPOSED,
            'confidence' => '0.8200',
            'effective_from' => '2026-01-01',
        ]);

        $this->assertSame(2, LegalEntityFact::query()->count());
        $this->assertSame(1, LegalEntityFact::query()->authoritative()->count());
        $this->assertSame(1, LegalEntityFact::query()->proposals()->count());

        // §7 draws this line, and it must hold in SQL rather than only in an agent's prompt.
        $this->assertSame(
            'A Person',
            LegalEntityFact::query()->authoritative()->first()?->value['name'],
        );
    }

    /**
     * What a legal route may open by its number without asking whose it is: the law itself, which is
     * public and the same for every reader.
     *
     * @var list<class-string>
     */
    private const PUBLIC_KNOWLEDGE = [
        CountryPack::class, CountryPackVersion::class, Jurisdiction::class, LegalAuthority::class,
        LegalChangeRecommendation::class, LegalHolidayYear::class, LegalRule::class, LegalRuleMergeReview::class,
        LegalRuleResearchRun::class, LegalRuleVersion::class, LegalSource::class, LegalSourceChange::class, LegalSourceCheck::class,
        LegalDiscovery::class, LegalHostRule::class, LegalObservedSource::class, LegalSourceFind::class, LegalSourceSearch::class, LegalSourceText::class, LegalSourceVersion::class, TaxTreaty::class, TaxTreatyVersion::class, LegalExchangeRateList::class,
        // What an authority asks for and where it takes it. No filing of anybody's is in them.
        LegalFormDefinition::class, LegalFormLayout::class, LegalFormLayoutFile::class, LegalTaxonomy::class, LegalTaxonomyFile::class, LegalTaxonomyMapping::class, LegalFilingEndpoint::class,
    ];

    /** What an action that takes the bare number looks up with it. */
    private const LOOKED_UP_BY_HAND = [
        'jurisdiction' => Jurisdiction::class, 'authority' => LegalAuthority::class, 'source' => LegalSource::class, 'check' => LegalSourceCheck::class,
        'text' => LegalSourceText::class, 'sourceVersion' => LegalSourceVersion::class, 'pack' => CountryPack::class, 'review' => LegalRuleMergeReview::class, 'rule' => LegalRule::class,
        'version' => LegalRuleVersion::class, 'entity' => LegalEntity::class, 'legalEntity' => LegalEntity::class, 'link' => LegalEntityCompany::class,
        'obligation' => LegalObligation::class, 'task' => Task::class, 'recommendation' => LegalChangeRecommendation::class, 'year' => LegalHolidayYear::class,
        'fact' => LegalEntityFact::class, 'place' => LegalEntityEstablishment::class, 'registration' => LegalEntityRegistration::class,
        'evidence' => LegalObligationEvidence::class, 'override' => LegalObligationOverride::class, 'evaluation' => LegalObligationEvaluation::class,
        'escalation' => LegalObligationEscalation::class, 'standing' => LegalStandingTask::class, 'restatement' => LegalRestatement::class,
        'relationship' => IntercompanyRelationship::class, 'control' => ComplianceControl::class, 'document' => ClosingDocument::class,
        'finding' => BooksAuditFinding::class, 'sweep' => BooksAuditSweep::class, 'run' => WhatIfScenarioRun::class, 'invoice' => Invoice::class,
        'act' => LegalGovernanceAct::class, 'case' => LegalLifecycleCase::class, 'stage' => LegalLifecycleStage::class,
        'opening' => LegalBankOpening::class, 'succession' => LegalEntitySuccession::class,
        'part' => LegalTaxonomyFile::class, 'schema' => LegalFormLayoutFile::class, 'mapping' => LegalTaxonomyMapping::class, 'import' => LegalAccountingImport::class,
        'expectation' => LegalBookExpectation::class, 'balance' => LegalBookBalance::class, 'gap' => LegalBookGap::class,
        'adviceRequest' => LegalAdviceRequest::class,
    ];

    /**
     * What an address says in a word: a subject everybody has, and nobody's record. A real one of
     * each, because a word that means nothing is refused before anybody is asked whose it is.
     *
     * @return array<string, string>
     */
    private static function words(): array
    {
        return [
            'module' => ComplianceModuleRegistry::keys()[0],
            'dataset' => ComplianceReports::REQUIREMENTS,
            'check' => app(BooksAudit::class)->checks()[0]->key(),
            'subject' => ExpansionDimension::ALL[0],
            'item' => ChecklistRegistry::ids()[0],
            'statement' => FinancialStatements::PROFIT_AND_LOSS,
            'format' => 'xml',
            'month' => '2026-01',
            'amount' => array_key_first(MadeOf::AMOUNTS),
        ];
    }

    /**
     * Every legal route that opens something by its number, walked up to by somebody who holds every
     * permission there is and not that company.
     *
     * The answer has to be the one a number nobody ever used gets, word for word. A different
     * refusal, or a validation message, is a way of counting another company's records. The second
     * walk uses the reader's own legal person in the address and somebody else's record under it,
     * which is the shape a check on the parent alone lets through.
     *
     * The routes are read from the router, so a new one is walked up to on the day it is added. One
     * that opens a kind of record this has none of fails and says so.
     */
    #[Test]
    public function every_legal_route_answers_for_somebody_elses_record_as_for_one_that_never_was(): void
    {
        $this->seedPermissions();
        [, $first, $second] = $this->seedCompanies();
        $mine = $this->entityLinkedTo($first);
        $theirs = $this->entityLinkedTo($second);
        $record = $this->strangersRecords($theirs, $second);

        // Three hundred requests in a few seconds is what the limit is for, and not what is asked here.
        $this->withoutMiddleware(ThrottleRequests::class);
        $reader = $this->userWithEverything([$first->id]);
        $walked = 0;
        $told = [];

        foreach ($this->routesByNumber($record) as [$route, $private, $said]) {
            foreach (array_diff($route->methods(), ['HEAD']) as $verb) {
                $never = array_map(static fn (): int => 2_000_000_000, $private);
                $walks = [[$private, $never]];

                if (isset($private['entity']) && count($private) > 1) {
                    $own = ['entity' => (int) $mine->id];
                    $walks[] = [$own + $private, $own + $never];
                }

                foreach ($walks as [$somebodyElses, $nobodys]) {
                    $address = self::address($route, $somebodyElses + $said);
                    $answer = $this->actingAs($reader)->json($verb, $address, []);
                    $blank = $this->actingAs($reader)->json($verb, self::address($route, $nobodys + $said), []);

                    if ($answer->status() !== 404) {
                        $told[] = $verb.' '.$address.' answered '.$answer->status().' '.mb_substr((string) $answer->getContent(), 0, 200);
                    } elseif ($blank->json() !== $answer->json()) {
                        $told[] = $verb.' '.$route->uri().' tells somebody else\'s record from one that is not there';
                    }

                    $walked++;
                }
            }
        }

        self::assertSame([], $told);
        self::assertGreaterThan(120, $walked);
    }

    /**
     * The same walk by somebody who may read both legal persons, with one's record under the other's
     * address.
     *
     * Nothing leaks here. What goes wrong is quieter: a case closed, a document held or a resolution
     * recorded on the file of one company while the address, the trail and the reader say another.
     */
    #[Test]
    public function a_record_is_never_opened_under_another_legal_persons_address(): void
    {
        $this->seedPermissions();
        [, $first, $second] = $this->seedCompanies();
        $one = $this->entityLinkedTo($first);
        $other = $this->entityLinkedTo($second);
        $record = $this->strangersRecords($other, $second);

        $this->withoutMiddleware(ThrottleRequests::class);
        $reader = $this->userWithEverything([$first->id, $second->id]);
        $this->actingAs($reader)->getJson('/api/v1/legal/entities/'.$other->id.'?companies=all')->assertOk();
        $walked = 0;
        $opened = [];

        foreach ($this->routesByNumber($record) as [$route, $private, $said]) {
            if (! isset($private['entity']) || count($private) < 2) {
                continue;
            }

            foreach (array_diff($route->methods(), ['HEAD']) as $verb) {
                $answer = $this->actingAs($reader)->json($verb, self::address($route, ['entity' => (int) $one->id] + $private + $said).'?companies=all', []);

                if ($answer->status() !== 404) {
                    $opened[] = $verb.' '.$route->uri().' answered '.$answer->status().' '.mb_substr((string) $answer->getContent(), 0, 200);
                }

                $walked++;
            }
        }

        self::assertSame([], $opened);
        self::assertGreaterThan(25, $walked);
    }

    /**
     * What is answered all the same about a record over the books of a company its reader does not
     * hold, by the beginning of the route's name.
     */
    private const OF_THE_WHOLE_ENTITY = [
        // A letter keeps its number and its day, which binds the whole legal person. Its words are withheld.
        'entities.correspondence.',
        // A place of business is the legal person's, whichever company keeps the warehouse in it.
        'entities.establishments.',
        // So is who it is related to, whichever company has them among its contacts.
        'entities.related-parties.',
    ];

    /** A row of these is about a legal person or about a company, and the table refuses one that names both. */
    private const NAMES_ONE_OF_THE_TWO = ['approvals', 'legal_guardrail_policies', 'legal_guardrail_decisions', 'legal_guardrail_releases'];

    /** What in the mirror says by itself whose books it is in. */
    private const IN_THE_BOOKS = ['invoice_id' => 'invoices', 'payment_id' => 'payments', 'product_id' => 'products', 'partner_id' => 'partners', 'warehouse_id' => 'warehouses'];

    /**
     * The first walk once more, by somebody who holds one of the two companies a legal person is.
     *
     * Holding one opens the legal person, so its scope lets every record of it through, and each
     * address has to ask for itself whose books a record is over. A task, a figure of a profit, what
     * was said of a sale and the link of the other company itself were once opened, changed or taken
     * off here. The answer is again the one that a number nobody ever used gets, to a form that is
     * empty too: one that is read first says by what it misses that the record is there.
     */
    #[Test]
    public function what_is_over_the_books_of_one_company_is_not_opened_by_whoever_holds_another_of_the_same_legal_person(): void
    {
        [$entity, $record, $other, $reader] = $this->oneLegalPersonOfTwoCompanies();
        $this->actingAs($reader)->getJson('/api/v1/legal/entities/'.$entity->id)->assertOk();
        $walked = 0;
        $told = [];
        $stillNeeded = [];

        foreach ($this->routesByNumber($record) as [$route, $private, $said, $kinds]) {
            $theirs = array_filter($private, fn (int $number, string $name): bool => $this->isOverTheBooksOf($other, $kinds[$name], $number), ARRAY_FILTER_USE_BOTH);

            if ($theirs === []) {
                continue;
            }

            $all = Arr::first(self::OF_THE_WHOLE_ENTITY, static fn (string $part): bool => str_starts_with(Str::after((string) $route->getName(), 'api.v1.legal.'), $part));
            $never = array_map(static fn (): int => 2_000_000_000, $theirs);

            foreach (array_diff($route->methods(), ['HEAD']) as $verb) {
                $answer = $this->actingAs($reader)->json($verb, self::address($route, $private + $said), []);
                $blank = $this->actingAs($reader)->json($verb, self::address($route, $never + $private + $said), []);
                $walked++;

                if ($answer->status() === 404 && $answer->json() === $blank->json()) {
                    continue;
                }

                $all === null
                    ? $told[] = $verb.' '.$route->uri().' answered '.$answer->status().' '.mb_substr((string) $answer->getContent(), 0, 200)
                    : $stillNeeded[$all] = true;
            }
        }

        self::assertSame([], $told);
        self::assertEqualsCanonicalizing(self::OF_THE_WHOLE_ENTITY, array_keys($stillNeeded), 'one of these is answered as nobody\'s by now');
        self::assertGreaterThan(110, $walked);
    }

    /**
     * What is said in words and in figures over the books of a company, by the table it is kept in.
     * A contact's name is not among it: who a legal person is related to is said of all of it, by name.
     *
     * @var array<string, list<string>>
     */
    private const SAID_OVER_THE_BOOKS = [
        'books_audit_findings' => ['reference'],
        'company_mailboxes' => ['address'],
        'invoices' => ['amount_total', 'amount_residual'],
        'legal_closing_blockers' => ['subject', 'subject_ar', 'affects', 'affects_ar'],
        'legal_closing_periods' => ['label'],
        'legal_correspondence' => ['subject', 'subject_ar'],
        'legal_filing_submissions' => ['submission_reference'],
        'legal_monitoring_findings' => ['subject'],
        'legal_standing_tasks' => ['title'],
        'legal_tax_adjustments' => ['name', 'basis'],
        'legal_tax_book_entries' => ['number'],
        'legal_tax_place_figures' => ['here', 'basis'],
        'product_adverse_events' => ['reference'],
        'product_claims' => ['text'],
        'product_parties' => ['name'],
        'product_recalls' => ['reference', 'title', 'reason'],
        'product_site_certificates' => ['standard_reference', 'number', 'issued_by'],
        'product_sites' => ['name'],
        'products' => ['name'],
        'tasks' => ['title'],
        'warehouses' => ['name'],
    ];

    /**
     * And every page by the same reader, twice, with all of that written anew in between. A list
     * that forgets to ask whose books its lines are over says it in the line, in a total or in the
     * order, and then the second reading differs.
     */
    #[Test]
    public function what_is_said_over_the_books_of_one_company_changes_nothing_for_whoever_holds_another_of_the_same_legal_person(): void
    {
        [$entity, $record, $other, $reader, $both] = $this->oneLegalPersonOfTwoCompanies();
        $this->travelTo('2026-06-15 09:00:00');
        $asked = '?companies=all&entities=all&from=2026-01-01&to=2026-06-30&tax=vat&currency=KWD';

        $this->sayOverTheBooksOf($other, 'Qamar', '7310.25');
        $this->everyAnswer($reader, $record, $asked);
        $before = $this->everyAnswer($reader, $record, $asked);
        $this->sayOverTheBooksOf($other, 'Zumurrud', '918220.75');
        $after = $this->everyAnswer($reader, $record, $asked);

        self::assertSame([], self::moved($before, $after), 'answers that change with the books of a company the reader does not hold');

        // Whoever holds that company too reads it, or there was nothing here to be told.
        $telling = array_filter($this->everyAnswer($both, $record, $asked), static fn (array $answer): bool => str_contains((string) json_encode($answer), 'Zumurrud'));
        self::assertGreaterThan(15, count($telling));
    }

    private function sayOverTheBooksOf(Company $company, string $word, string $figure): void
    {
        foreach (self::SAID_OVER_THE_BOOKS as $table => $columns) {
            $kinds = collect(Schema::getColumns($table))->pluck('type_name', 'name');
            $values = array_map(static fn (string $column): string => $kinds[$column] === 'numeric' ? $figure : $word, array_combine($columns, $columns));

            self::assertGreaterThan(0, DB::table($table)->where('company_id', $company->id)->update($values), "there is nothing in {$table} over these books");
        }
    }

    /**
     * A legal person that is two companies on Odoo, with one of everything over the books of the
     * second, and somebody who holds the first alone.
     *
     * @return array{0: LegalEntity, 1: array<string, int>, 2: Company, 3: User, 4: User} it, its records, the second company, that reader, and one who holds both
     */
    private function oneLegalPersonOfTwoCompanies(): array
    {
        $this->seedPermissions();
        $this->withoutMiddleware(ThrottleRequests::class);
        [, $first, $second] = $this->seedCompanies();
        $entity = $this->entityLinkedTo($second);
        $record = $this->strangersRecords($entity, $second);

        // The other tests need only the legal person of a record. What could be over the books of one of its companies is so here.
        foreach (Schema::getTables(schema: DB::selectOne('select current_schema() as here')->here) as ['name' => $table]) {
            if (! in_array($table, self::NAMES_ONE_OF_THE_TWO, true) && Schema::hasColumns($table, ['company_id', 'legal_entity_id'])) {
                DB::table($table)->where('legal_entity_id', $entity->id)->whereRaw('company_id is distinct from ?', [$second->id])->update(['company_id' => $second->id]);
            }
        }

        $its = ['odoo_connection_id' => $second->odoo_connection_id, 'company_id' => $second->id, 'odoo_id' => 7_171, 'name' => 'Fixture', 'active' => true, 'created_at' => now(), 'updated_at' => now()];
        DB::table('products')->whereNull('company_id')->update(['company_id' => $second->id]);
        DB::table('legal_entity_establishments')->where('legal_entity_id', $entity->id)->update(['warehouse_id' => DB::table('warehouses')->insertGetId($its)]);
        DB::table('related_parties')->where('id', $record[RelatedParty::class])->update(['partner_id' => DB::table('partners')->insertGetId($its)]);
        $record[CrossBorderFact::class] = (int) CrossBorderFact::query()->withoutGlobalScopes()->create([
            'legal_entity_id' => $entity->id, 'invoice_id' => $record[Invoice::class], 'provenance' => LegalFactKey::ASSERTED, 'effective_from' => '2026-01-15', 'recorded_at' => now(),
        ])->id;

        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id, 'company_id' => $first->id, 'odoo_connection_id' => $first->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED, 'verified_by' => $this->linkVerifier()->id, 'verified_at' => now(),
        ]);

        return [$entity, $record, $second, $this->userWithEverything([$first->id]), $this->userWithEverything([$first->id, $second->id])];
    }

    /** Whether that record names this company, or something that is in its books. */
    private function isOverTheBooksOf(Company $company, string $kind, int $number): bool
    {
        $table = class_exists($kind) ? (new $kind)->getTable() : ['working' => 'calculation_artifacts'][$kind] ?? null;
        $row = $table === null ? [] : (array) DB::table($table)->find($number);

        if (isset($row['company_id'])) {
            return (int) $row['company_id'] === (int) $company->id;
        }

        $named = array_intersect_key(array_filter($row, static fn (mixed $said): bool => $said !== null), self::IN_THE_BOOKS);

        return array_filter($named, static fn (int $id, string $column): bool => (int) DB::table(self::IN_THE_BOOKS[$column])->where('id', $id)->value('company_id') === (int) $company->id, ARRAY_FILTER_USE_BOTH) !== [];
    }

    /**
     * What a reader is told only with an authority of its own, by the table it is kept in.
     *
     * @var array<string, list<string>>
     */
    private const WITHHELD = [
        'legal_entity_facts' => ['value', 'source_note'],
        'legal_cases' => ['title', 'title_ar', 'description', 'description_ar', 'counterparty', 'reference'],
        'legal_case_risks' => ['note'],
        'legal_risks' => ['title', 'title_ar', 'description', 'description_ar', 'remediation_plan', 'penalty_amount', 'financial_impact'],
        'legal_risk_evidence' => ['reference', 'description'],
        'legal_documents' => ['title', 'title_ar', 'reference'],
        'legal_governance_acts' => ['title', 'title_ar', 'particulars', 'body_detail', 'minute_reference'],
        'legal_correspondence' => ['subject', 'subject_ar', 'authority_reference', 'requested_action', 'requested_action_ar'],
        'legal_contract_texts' => ['title', 'title_ar'],
        'legal_tax_provisions' => ['amount'],
        'legal_tax_credits' => ['amount'],
        'legal_costs' => ['amount'],
        'tasks' => ['title', 'detail', 'progress_note'],
        'sanctions_screening_runs' => ['subject_label'],
    ];

    /**
     * Which rows of a table are withheld, where the others are told or are frozen by the table.
     *
     * @var array<string, array<string, string>>
     */
    private const WITHHELD_ONLY = [
        'legal_entity_facts' => ['fact_key' => LegalFactKey::SHAREHOLDER],
        'legal_documents' => ['classification' => DocumentCategory::NAMES_A_PARTY[0]],
        // A template names nobody. A draft is called after its contract.
        'legal_contract_texts' => ['kind' => ContractVocabulary::DRAFT],
        'legal_governance_acts' => ['record_state' => 'drafted'],
    ];

    /** What a page says of those who opened it, which grows with every look, this file's own included. */
    private const GROWS_WITH_EVERY_LOOK = ['access_history' => true];

    /**
     * Two readings of everything a reader can open, with every withheld value replaced in between.
     *
     * A value can be missing from its own field and still be told: by a total it is part of, by where
     * its row stands in a list, by a sentence that rests on it. Whatever the way, an answer that
     * depends on it changes when it does, and none may.
     */
    #[Test]
    public function what_a_reader_is_not_told_changes_nothing_else_they_are_told(): void
    {
        [$entity, $record, $reader, $owner] = $this->aReaderWhoIsNotToldEverything();

        // Asked in an order as well. No register offers one, and a reader who tries learns nothing from it.
        $asked = '?from=2026-01-01&to=2026-06-30&tax=vat&currency=KWD&sort=title&order_by=counterparty&dir=desc';
        $this->replaceWithheld($entity, 'Qamar', '7310.250');
        $this->everyAnswer($reader, $record, $asked);
        $before = $this->everyAnswer($reader, $record, $asked);
        $told = $this->everyAnswer($owner, $record, $asked);

        $this->replaceWithheld($entity, 'Zumurrud', '918220.750');
        $after = $this->everyAnswer($reader, $record, $asked);
        $toldAfter = $this->everyAnswer($owner, $record, $asked);

        self::assertGreaterThan(8, count(self::moved($told, $toldAfter)), 'little changed for the reader who may see it, so little was tried');
        self::assertSame([], self::moved($before, $after), 'answers that change when something they withhold does');
    }

    /**
     * One entity with something of everything that takes a permission of its own, somebody who holds none
     * of those permissions, and somebody who holds them all.
     *
     * @return array{0: LegalEntity, 1: array<string, int>, 2: User, 3: User}
     */
    private function aReaderWhoIsNotToldEverything(): array
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();
        $entity = $this->entityLinkedTo($first);
        $record = $this->strangersRecords($entity, $first);
        $this->factFor($entity)->forceFill(['fact_key' => LegalFactKey::SHAREHOLDER])->save();
        $this->legalCostFor($entity);
        $this->screeningRunFor($entity);
        $this->riskEvidenceFor($risk = LegalRisk::query()->withoutLegalEntityScope()->findOrFail($record[LegalRisk::class]));
        $this->caseRiskFor(LegalCase::query()->withoutLegalEntityScope()->findOrFail($record[LegalCase::class]), $risk);
        // The recorded act is frozen by its own table, so the one that changes is a draft of it.
        DB::table('legal_governance_acts')->insert(['record_state' => 'drafted', 'minute_reference' => 'Draft'] + array_diff_key((array) DB::table('legal_governance_acts')->find($record[LegalGovernanceAct::class]), ['id' => 0]));
        LegalRisk::query()->withoutLegalEntityScope()->where('legal_entity_id', $entity->id)
            ->update(['penalty_amount' => '1', 'penalty_basis' => 'expected', 'penalty_currency' => 'KWD', 'financial_impact' => '1', 'financial_impact_currency' => 'KWD']);
        DB::table('tasks')->where('id', $record[Task::class])->update([
            'kind' => Task::RISK_CORRECTIVE_ACTION, 'subject_type' => LegalRisk::class, 'subject_id' => $risk->id,
            'assigned_to' => $this->linkVerifier()->id, 'assigned_by' => $this->linkVerifier()->id, 'assigned_at' => now(),
        ]);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->travelTo('2026-06-15 09:00:00');

        DB::table('legal_documents')->where('id', $record[LegalDocument::class])->update(['classification' => DocumentCategory::NAMES_A_PARTY[0], 'expires_on' => null, 'expiry_provenance' => null]);
        $reader = $this->userWith(array_values(array_diff(array_keys(Permissions::catalogue()), [
            Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX,
        ])), [$first->id]);
        $owner = $this->userWithEverything([$first->id]);

        foreach ([$reader, $owner] as $person) {
            DB::table('user_legal_entity_access')->insert(['user_id' => $person->id, 'legal_entity_id' => $entity->id, 'created_at' => now(), 'updated_at' => now()]);
        }

        return [$entity, $record, $reader, $owner];
    }

    /** @return iterable<string, array{0: string}> */
    public static function whatIsKeptFromAReader(): iterable
    {
        yield 'what is over the books of the other company of one legal person' => ['the other company'];
        yield 'what takes a permission of its own' => ['a permission'];
        yield 'what belongs to somebody else' => ['somebody else'];
    }

    /**
     * What the centre keeps is told outside its own pages as well: on the page of a product, in the plan
     * of the cash, among what is wrong with the data, in a report, in both searches and by the assistant.
     * So all of those are read twice too, with what is kept from the reader changed in between.
     */
    #[Test]
    #[DataProvider('whatIsKeptFromAReader')]
    public function what_is_kept_from_a_reader_changes_nothing_outside_the_centre_either(string $what): void
    {
        if ($what === 'the other company') {
            [, $record, $other, $reader, $both] = $this->oneLegalPersonOfTwoCompanies();
            $say = fn (string $word, string $figure) => $this->sayOverTheBooksOf($other, $word, $figure);
        } elseif ($what === 'a permission') {
            [$entity, $record, $reader, $both] = $this->aReaderWhoIsNotToldEverything();
            $say = fn (string $word, string $figure) => $this->replaceWithheld($entity, $word, $figure);
        } else {
            $this->seedPermissions();
            $this->withoutMiddleware(ThrottleRequests::class);
            [, $first, $second] = $this->seedCompanies();
            $record = $this->strangersRecords($this->entityLinkedTo($first), $first);
            [$reader, $both] = [$this->userWithEverything([$first->id]), $this->userWithEverything([$first->id, $second->id])];
            // There is nothing of theirs until the second time.
            $say = function (string $word) use ($second): void {
                if ($word === 'Zumurrud') {
                    $theirs = $this->strangersRecords($this->entityLinkedTo($second, 'Zumurrud Holding'), $second);
                    DB::table('products')->where('id', $theirs[Product::class])->update(['company_id' => $second->id, 'name' => 'Zumurrud']);
                }
            };
        }

        $this->travelTo('2026-06-15 09:00:00');
        $say('Qamar', '7310.250');
        $this->everyAnswerElsewhere($reader, $record);
        $before = $this->everyAnswerElsewhere($reader, $record);
        $say('Zumurrud', '918220.750');
        $after = $this->everyAnswerElsewhere($reader, $record);

        self::assertSame([], self::moved($before, $after), 'answers that change with what this reader may not be told');

        // Whoever may be told is, or there was nothing here to be told.
        $telling = array_filter($this->everyAnswerElsewhere($both, $record), static fn (array $answer): bool => str_contains((string) json_encode($answer), 'Zumurrud'));
        self::assertNotSame([], $telling);
    }

    /**
     * The numbers a legal page can be narrowed by, and whose number is tried there. A page that
     * learns to take another one is asked about until it is here.
     *
     * @var array<string, class-string|list<class-string>|null> null for what belongs to nobody
     */
    private const NARROWED_BY = [
        'entities' => LegalEntity::class,
        'entity' => LegalEntity::class,
        'legal_entity_id' => LegalEntity::class,
        'other' => LegalEntity::class,
        'companies' => Company::class,
        'company' => Company::class,
        'company_id' => Company::class,
        'product_id' => Product::class,
        // A related party on one page and a contact of the books on another.
        'party' => [RelatedParty::class, Partner::class],
        'closing_period_id' => ClosingPeriod::class,
        'policy' => LegalGuardrailPolicy::class,
        'document' => LegalDocument::class,
        'jurisdiction_id' => null,
        // The country or state a working is for, out of those everybody shares.
        'place' => null,
        'authority_id' => null,
        'source_id' => null,
        // A form an authority published.
        'form_id' => null,
        'parent_id' => null,
        'record_id' => ComplianceRecord::class,
        'parent_record_id' => ComplianceRecord::class,
        'task' => Task::class,
        'letter' => LegalCorrespondence::class,
        'assigned_to' => null,
    ];

    /** Numbers that name nothing. */
    private const HOW_MUCH = ['per_page', 'page', 'limit', 'year', 'horizon', 'horizon_months', 'history_months', 'within_days', 'expiring_within_days', 'due_within_days', 'days', 'per_group'];

    /**
     * An address is not the only place to put somebody else's number. Asked of a page as something
     * to narrow it by, it is answered like a number nobody has.
     */
    #[Test]
    public function a_number_in_a_question_opens_no_more_than_one_in_an_address(): void
    {
        // Numbers that cannot be taken for a count of something.
        foreach (['companies', 'legal_entities', 'legal_closing_periods', 'legal_guardrail_policies', 'compliance_records', 'products', 'partners', 'related_parties', 'legal_documents', 'tasks', 'legal_correspondence'] as $place => $table) {
            DB::select("select setval(pg_get_serial_sequence('{$table}', 'id'), ?)", [7_700_000 + 10_000 * $place]);
        }

        $this->travelTo('2026-06-15 09:00:00');
        $this->seedPermissions();
        [, $first, $second] = $this->seedCompanies();
        $mine = $this->entityLinkedTo($first);
        $record = $this->strangersRecords($mine, $first);
        $theirs = $this->entityLinkedTo($second, 'Zumurrud Holding');
        $strangers = $this->strangersRecords($theirs, $second) + [LegalEntity::class => $theirs->id, Company::class => $second->id] + $this->onlyInTheBooksOf($second);

        // Two entities of one account can keep files about the same product. This one is theirs alone.
        foreach (['product_adverse_events', 'product_recalls'] as $table) {
            self::assertGreaterThan(0, DB::table($table)->where('legal_entity_id', $theirs->id)->update(['product_id' => $strangers[Product::class]]));
        }

        $this->withoutMiddleware(ThrottleRequests::class);
        $reader = $this->userWithEverything([$first->id]);
        $tried = [];

        foreach (Route::getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true) || ! str_starts_with($route->uri(), 'api/v1/legal/')) {
                continue;
            }

            foreach (['entities', 'companies', ...$this->numbersAskedFor($route)] as $name) {
                self::assertArrayHasKey($name, self::NARROWED_BY, $route->uri()." is narrowed by {$name}: say in NARROWED_BY whose number that is");

                $said = function (int $with) use ($reader, $record, $route, $name): string {
                    [$answer] = array_values($this->everyAnswer($reader, $record, "?from=2026-01-01&to=2026-06-30&tax=vat&{$name}={$with}", $route->uri()));

                    return str_replace((string) $with, 'the number asked for', json_encode($answer, JSON_THROW_ON_ERROR));
                };

                foreach (Arr::wrap(self::NARROWED_BY[$name]) as $kind) {
                    self::assertSame($said(987654321), $said($strangers[$kind]), "{$route->uri()} says something of somebody else's {$name}");
                    $tried[$name] = true;
                }
            }
        }

        self::assertEqualsCanonicalizing(array_keys(array_filter(self::NARROWED_BY)), array_keys($tried));
    }

    /**
     * One list over every company a reader may open. Whoever holds two of three is told of two: in the
     * lines, in what is counted beside each company, and in no figure for all of them together.
     */
    #[Test]
    public function a_list_over_every_company_is_of_those_the_reader_may_open_and_no_other(): void
    {
        [$mine, $theirs, $books] = $this->threeCompaniesOfWhichTwoAreHeld();
        $reader = $this->actingAs($this->userWithEverything($books));

        foreach (self::listsOverSeveral() as $list) {
            $answer = $reader->getJson("{$list}?companies=all&entities=all&from=2026-01-01&to=2026-12-31")->assertOk();
            $each = $answer->json('meta.companies');

            self::assertEqualsCanonicalizing(array_keys($mine), array_column($each, 'legal_entity_id'), $list);
            self::assertEqualsCanonicalizing($mine, array_unique(array_column($answer->json('data'), 'legal_entity', 'legal_entity_id')), "{$list}: each line names the company it is of");
            self::assertStringNotContainsString($theirs->name, (string) $answer->getContent(), $list);
            // How many lines the list has is no figure about anybody.
            self::assertSame([], array_diff(array_intersect(array_keys($answer->json('meta')), array_keys($each[0]['counts'])), ['total']), "{$list} counts something for all of them together");

            // Somebody else's, named beside one's own, is a number nobody has. The list is not read without it.
            $beside = static fn (int $other): string => str_replace((string) $other, 'the other', (string) $reader
                ->getJson("{$list}?companies=all&entities=".array_key_first($mine).",{$other}&from=2026-01-01&to=2026-12-31")->assertUnprocessable()->getContent());
            self::assertSame($beside(987654321), $beside((int) $theirs->id), $list);
        }
    }

    /** Several companies at once are a permission of their own. Without it a list is of the one that was chosen. */
    #[Test]
    public function without_the_permission_to_read_several_a_list_is_of_the_chosen_company_alone(): void
    {
        [$mine, , $books] = $this->threeCompaniesOfWhichTwoAreHeld();
        $reader = $this->actingAs($this->userWith(array_values(array_diff(array_keys(Permissions::catalogue()), [Permissions::REPORTS_VIEW_COMBINED])), $books));
        $chosen = array_key_first($mine);

        foreach (self::listsOverSeveral() as $list) {
            foreach (['all', implode(',', array_keys($mine))] as $several) {
                $reader->getJson("{$list}?entities={$several}&from=2026-01-01&to=2026-12-31")->assertForbidden();
            }

            $lines = $reader->getJson("{$list}?entities={$chosen}&from=2026-01-01&to=2026-12-31")->assertOk()->json('data');
            self::assertSame([$chosen], array_values(array_unique(array_column($lines, 'legal_entity_id'))), $list);
        }
    }

    /**
     * A legal form chooses which companies such a list is of. That somebody else's company has it is
     * told no differently from a form no company has.
     */
    #[Test]
    public function a_legal_form_keeps_a_list_to_the_companies_that_have_it(): void
    {
        [$mine, $theirs, $books] = $this->threeCompaniesOfWhichTwoAreHeld();
        [$partnership, $limited] = array_keys($mine);

        foreach ([$partnership => 'General Partnership', $limited => 'Limited Liability', $theirs->id => 'Holding'] as $entity => $form) {
            LegalEntity::query()->withoutLegalEntityScope()->whereKey($entity)->update(['entity_form' => $form]);
        }

        $reader = $this->actingAs($this->userWithEverything($books));

        foreach (self::listsOverSeveral() as $list) {
            $of = static fn (string $form): array => $reader->getJson("{$list}?companies=all&entities=all&legal_form={$form}&from=2026-01-01&to=2026-12-31")->assertOk()->json();
            $answer = $of('limited%20LIABILITY');

            self::assertSame([$limited], array_column($answer['meta']['companies'], 'legal_entity_id'), $list);
            self::assertSame([$limited], array_values(array_unique(array_column($answer['data'], 'legal_entity_id'))), $list);
            self::assertSame([[], []], [$of('Holding')['data'], $of('Holding')['meta']['companies']], $list);
            self::assertSame($of('Trust'), $of('Holding'), $list);
        }
    }

    /** A register over several companies is narrowed by its own closed lists, and by nothing it does not declare as one. */
    #[Test]
    public function a_register_over_several_companies_is_narrowed_by_its_own_closed_lists(): void
    {
        [$mine, $theirs, $books] = $this->threeCompaniesOfWhichTwoAreHeld();
        [$both, $english] = array_keys($mine);

        foreach ([[$both, 'ar'], [$both, 'en'], [$english, 'en'], [(int) $theirs->id, 'ar']] as [$entity, $language]) {
            ComplianceRecord::query()->withoutLegalEntityScope()->create([
                'legal_entity_id' => $entity, 'module_key' => 'e_commerce', 'kind' => 'published_policy',
                'label' => 'A policy in '.$language, 'data' => ['policy_type' => 'privacy', 'locale' => $language],
            ]);
        }

        $reader = $this->actingAs($this->userWithEverything($books));
        $ask = static fn (string $by): TestResponse => $reader->getJson('/api/v1/legal/compliance-records?companies=all&entities=all&kind=published_policy&'.$by);

        self::assertSame([$both], array_column($ask('filter[locale]=ar')->assertOk()->json('data'), 'legal_entity_id'));
        self::assertEqualsCanonicalizing([$both, $english], array_column($ask('filter[locale]=en&filter[policy_type]=privacy')->assertOk()->json('data'), 'legal_entity_id'));
        self::assertSame([], $ask('filter[locale]=en&filter[policy_type]=terms')->assertOk()->json('data'));

        foreach (['filter[locale]=fr', 'filter[approved_by]=Somebody', 'filter[of]=ar'] as $no) {
            $ask($no)->assertUnprocessable();
        }
    }

    /**
     * Three companies with one of everything each, and the books of the two that are held.
     *
     * @return array{0: array<int, string>, 1: LegalEntity, 2: list<int>} the names of those two by their number, the third, and the books
     */
    private function threeCompaniesOfWhichTwoAreHeld(): array
    {
        $this->seedPermissions();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->travelTo('2026-06-15 09:00:00');
        [, $first, $second] = $this->seedCompanies();
        $third = $first->replicate()->forceFill(['odoo_id' => 3, 'name' => 'Third Company']);
        $third->save();
        $made = [];

        foreach (['Aqeeq Trading' => $first, 'Yaqut Trading' => $second, 'Zumurrud Holding' => $third] as $name => $company) {
            $this->oneOfEachFor($made[] = $this->entityLinkedTo($company, $name), $company);
        }

        return [
            [(int) $made[0]->id => $made[0]->name, (int) $made[1]->id => $made[1]->name], $made[2], [(int) $first->id, (int) $second->id],
        ];
    }

    /** @return list<string> the addresses of the lists that can be asked about several companies, read from the router */
    private static function listsOverSeveral(): array
    {
        $older = ['documents.search', 'correspondence.search', 'filings.index', 'status.duties'];
        $lists = [];

        foreach (Route::getRoutes() as $route) {
            $name = Str::after((string) $route->getName(), 'api.v1.legal.');

            if (in_array('GET', $route->methods(), true) && (str_starts_with($name, 'across.') || in_array($name, $older, true))) {
                $lists[] = '/'.$route->uri();
            }
        }

        self::assertGreaterThan(count($older) + 8, count($lists));

        return $lists;
    }

    /** @return array<class-string, int> what is on file in that company's books and in nobody else's */
    private function onlyInTheBooksOf(Company $company): array
    {
        $its = ['odoo_connection_id' => $company->odoo_connection_id, 'company_id' => $company->id, 'odoo_id' => 8800, 'name' => 'In one set of books', 'active' => true];

        return [
            Product::class => (int) Product::query()->withoutCompanyScope()->create($its)->id,
            Partner::class => (int) Partner::query()->withoutCompanyScope()->create($its)->id,
        ];
    }

    /** @return list<string> the names a page looks for a number under */
    private function numbersAskedFor(RoutingRoute $route): array
    {
        $source = self::writtenIn(new \ReflectionMethod(...array_slice([...explode('@', $route->getActionName()), '__invoke'], 0, 2)));
        preg_match_all("/'([a-z_]+)'\s*=>\s*\[[^\]]*'(?:integer|exists)/", $source, $checked);
        preg_match_all("/->(?:query|integer|input)\('([a-z_]+)'/", $source, $read);
        $numbers = array_filter([...$checked[1], ...$read[1]], static fn (string $name): bool => in_array($name, [...array_keys(self::NARROWED_BY), ...self::HOW_MUCH], true)
            || str_ends_with($name, '_id') || in_array($name, $checked[1], true));

        return array_values(array_unique(array_diff($numbers, self::HOW_MUCH)));
    }

    /**
     * What an action does in its own words, with the private methods of its class that it calls: two
     * addresses that share one list ask for its numbers there.
     *
     * @param  list<string>  $read  what has been read already
     */
    private static function writtenIn(\ReflectionMethod $action, array &$read = []): string
    {
        $read[] = $action->getName();
        $source = implode('', array_slice((array) file((string) $action->getFileName()), $action->getStartLine() - 1, $action->getEndLine() - $action->getStartLine() + 1));
        preg_match_all('/(?:\$this->|self::)(\w+)\(/', $source, $called);

        foreach (array_unique($called[1]) as $name) {
            if (! in_array($name, $read, true) && $action->getDeclaringClass()->hasMethod($name) && $action->getDeclaringClass()->getMethod($name)->isPrivate()) {
                $source .= self::writtenIn($action->getDeclaringClass()->getMethod($name), $read);
            }
        }

        return $source;
    }

    /** @return iterable<string, array{0: bool}> */
    public static function howAReaderAsks(): iterable
    {
        yield 'about everything they reach' => [false];
        yield 'about one country, which is not a grant to what is filed in it' => [true];
    }

    /**
     * The same question of somebody else's records: a total, a count or an order over the whole group
     * that includes a legal person the reader does not hold says something about it.
     */
    #[Test]
    #[DataProvider('howAReaderAsks')]
    public function what_belongs_to_somebody_else_changes_nothing_a_reader_is_told(bool $oneCountry): void
    {
        $this->seedPermissions();
        [, $first, $second] = $this->seedCompanies();
        $mine = $this->entityLinkedTo($first);
        $record = $this->strangersRecords($mine, $first);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->travelTo('2026-06-15 09:00:00');
        $reader = $this->userWithEverything([$first->id]);
        DB::table('user_legal_entity_access')->insert(['user_id' => $reader->id, 'legal_entity_id' => $mine->id, 'created_at' => now(), 'updated_at' => now()]);
        $asked = '?companies=all&entities=all&from=2026-01-01&to=2026-06-30&tax=vat&currency=KWD'
            .($oneCountry ? '&jurisdiction_id='.Jurisdiction::query()->value('id') : '');

        $this->everyAnswer($reader, $record, $asked);
        $before = $this->everyAnswer($reader, $record, $asked);
        $theirs = $this->entityLinkedTo($second, 'Zumurrud Holding');
        $this->strangersRecords($theirs, $second);
        $after = $this->everyAnswer($reader, $record, $asked);

        self::assertSame([], self::moved($before, $after), 'answers that change with the records of a legal person the reader does not hold');

        // Whoever holds both is told more, or there was nothing here to be told.
        $both = $this->userWithEverything([$first->id, $second->id]);
        self::assertGreaterThan(10, count(self::moved($before, $this->everyAnswer($both, $record, $asked))));
    }

    /**
     * A database is backed up whole, and one company's records come back out of it without the
     * others. One of everything is lost here, so a register added later is put back or asked about.
     */
    #[Test]
    public function what_one_entity_lost_comes_back_and_nothing_of_anybody_elses_is_touched(): void
    {
        Storage::fake('local');
        $this->seedPermissions();
        [, $its, $theirs] = $this->seedCompanies();
        $lost = $this->entityLinkedTo($its, 'Harbour Holding');
        $other = $this->entityLinkedTo($theirs, 'Saltmarsh Holding');
        $owner = $this->linkVerifier();

        foreach ([[$lost, $its], [$other, $theirs]] as [$entity, $company]) {
            $record = $this->strangersRecords($entity, $company);
            Storage::disk('local')->put($path = "legal-documents/{$entity->id}/licence.pdf", 'The licence of '.$entity->name);
            DB::table('legal_documents')->where('id', $record[LegalDocument::class])->update(['ai_attachment_id' => DB::table('ai_attachments')->insertGetId([
                'legal_entity_id' => $entity->id, 'user_id' => $owner->id, 'company_ids' => '[]', 'original_name' => 'licence.pdf', 'mime' => 'application/pdf', 'extension' => 'pdf',
                'bytes' => 20, 'sha256' => hash('sha256', 'The licence of '.$entity->name), 'path' => $path, 'kind' => 'document', 'state' => 'ready', 'created_at' => now(),
            ])]);
        }

        $this->takeACopy();
        $before = $this->rowsOf($lost->id);
        self::assertGreaterThan(30, count(array_filter($before)));
        $this->lose($lost->id);
        // Another entity has lost something too, and that is not what is being put back.
        DB::table('legal_costs')->where('legal_entity_id', $other->id)->delete();
        $others = $this->everythingBut($lost->id);
        self::assertSame([], array_filter($this->rowsOf($lost->id)));

        // Without --write it says what would happen, and nothing has.
        [$code, $said] = $this->restoreEntity($lost->id, ['--files' => $this->restoredFiles()]);
        self::assertSame(0, $code, $said);
        self::assertStringContainsString('would be put back. Nothing was changed.', $said);
        self::assertStringContainsString('1 to copy', $said);
        self::assertSame([], array_filter($this->rowsOf($lost->id)));
        self::assertSame([], Storage::disk('local')->files("legal-documents/{$lost->id}"));

        [$code, $said] = $this->restoreEntity($lost->id, ['--files' => $this->restoredFiles(), '--write' => true, '--by' => $owner->email]);
        self::assertSame(0, $code, $said);
        self::assertStringNotContainsString('Harbour', $said, 'what is printed is numbers, and never what a record says');

        // What gives access is not the copy's to give, and what could still be used comes back closed.
        $kept = array_diff_key($before, EntityRestore::LEFT_ALONE);
        $after = $this->rowsOf($lost->id);
        $different = array_keys(array_filter($kept, static fn (array $rows, string $table): bool => $rows !== $after[$table], ARRAY_FILTER_USE_BOTH));
        $comeBackClosed = [
            'approvals', 'budget_versions', 'connect_budgets', 'connect_manifests', 'enterprise_cost_rules', 'enterprise_price_rules', 'enterprise_processes', 'enterprise_project_plans', 'enterprise_supply_rules',
            'enterprise_targets', 'fabric_authorities', 'fabric_case_rules', 'fabric_trust_targets', 'intercompany_relationships', 'legal_data_room_links', 'legal_data_rooms', 'legal_guardrail_releases', 'legal_obligation_overrides', 'legal_officer_mandates', 'legal_standing_tasks',
            'strategy_board_sessions', 'strategy_companies', 'strategy_research_runs', 'strategy_score_proposals',
        ];
        self::assertSame([], array_values(array_diff($different, ['approval_events', ...$comeBackClosed])));

        foreach ($comeBackClosed as $closed) {
            self::assertContains($closed, $different);
            self::assertCount(count($before[$closed]), $after[$closed], $closed.' are part of the record they were made for');
        }

        self::assertSame(0, DB::table('approvals')->where('legal_entity_id', $lost->id)->where('status', 'pending')->count());
        self::assertSame(0, Approval::query()->withoutGlobalScopes()->where('legal_entity_id', $lost->id)->usable()->count());
        self::assertSame(0, DB::table('legal_data_room_links')->where('legal_entity_id', $lost->id)->whereNull('revoked_at')->count(), 'a link somebody still holds would open a room again');
        self::assertSame(0, DB::table('legal_guardrail_releases')->where('legal_entity_id', $lost->id)->whereNull('revoked_at')->where('expires_at', '>', now())->count());
        self::assertSame([], $after['legal_entity_companies']);

        // What an adviser wrote hangs from an engagement, which comes back with it and is over.
        $engagement = DB::table('user_legal_entity_access')->where('legal_entity_id', $lost->id)->sole();
        self::assertNotNull($engagement->revoked_at);
        self::assertSame('accounting', $engagement->discipline);
        self::assertSame('The licence of Harbour Holding', Storage::disk('local')->get("legal-documents/{$lost->id}/licence.pdf"));
        self::assertSame($others, $this->everythingBut($lost->id));
        self::assertSame(0, DB::table('pg_trigger')->where('tgenabled', 'D')->count(), 'the rules of a table were left asleep');

        // Nobody who could open it before can now, until somebody matches its company again.
        $reader = $this->userWith([Permissions::LEGAL_VIEW], [$its->id]);
        $this->actingAs($reader)->getJson("/api/v1/legal/entities/{$lost->id}")->assertNotFound();

        $entry = AuditLog::query()->where('action', 'legal.entity.put_back')->sole();
        self::assertSame($owner->id, (int) $entry->user_id);
        self::assertSame($lost->id, (int) $entry->legal_entity_id);

        // A second time finds nothing to do.
        [, $said] = $this->restoreEntity($lost->id, ['--files' => $this->restoredFiles(), '--write' => true, '--by' => $owner->email]);
        self::assertStringContainsString("\n0 row(s) put back", $said);
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array<string, list<string>> what moved in each answer that is not what it was
     */
    private static function moved(array $before, array $after): array
    {
        self::assertGreaterThan(60, count(array_filter($before, static fn (array $answer): bool => $answer[0] === 200)));
        $moved = [];

        foreach ($before as $address => $answer) {
            if ($answer !== $after[$address]) {
                [$was, $is] = [Arr::dot($answer), Arr::dot($after[$address])];
                $moved[$address] = array_slice(array_keys(array_filter($was + $is, static fn (mixed $_, string|int $place): bool => ($was[$place] ?? null) !== ($is[$place] ?? null), ARRAY_FILTER_USE_BOTH)), 0, 4);
            }
        }

        return $moved;
    }

    /** @param  array<string, int>  $record
     * @return array<string, mixed> every legal page that can be read, and what it answers this reader */
    private function everyAnswer(User $reader, array $record, string $asked = '', ?string $of = null): array
    {
        $private = [];

        foreach ($this->routesByNumber($record) as [$route, $numbers]) {
            $private[$route->uri()] = $numbers;
        }

        $answers = [];
        // What belongs to nobody still has to be there: a page about a country can count what is on file in it.
        $public = ['jurisdiction' => Jurisdiction::query()->value('id'), 'pack' => CountryPack::query()->value('id')] + self::words();

        foreach (Route::getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true) || ! str_starts_with($route->uri(), 'api/v1/legal/') || ($of !== null && $of !== $route->uri())) {
                continue;
            }

            $address = self::address($route, ($private[$route->uri()] ?? []) + $public).$asked;
            $answer = $this->actingAs($reader)->getJson($address);
            // Two pages that broke are the same whatever either of them would have told.
            self::assertLessThan(500, $answer->status(), $address.' breaks, so nothing can be learned from it');
            $said = str_contains((string) $answer->headers->get('Content-Type'), 'json') ? $answer->json() : null;

            if (is_array($said['data'] ?? null)) {
                $said['data'] = array_diff_key($said['data'], self::GROWS_WITH_EVERY_LOOK);
            }

            $answers[$address] = [$answer->status(), $said];
        }

        return $answers;
    }

    /**
     * What changes by itself, or with the people a new record brings along.
     *
     * @var array<string, string>
     */
    private const TELLS_OF_PEOPLE = [
        'api/v1/admin/audit-log' => 'Every look adds a line. Who may read which line is held where the trail is.',
        'api/v1/admin/users' => 'Accounts are told to whoever looks after them.',
        'api/v1/admin/roles' => 'How many accounts have each role.',
    ];

    /**
     * Every page outside the centre, every report, both searches for a word, and every tool of the assistant.
     *
     * @param  array<string, int>  $record
     * @return array<string, mixed>
     */
    private function everyAnswerElsewhere(User $reader, array $record): array
    {
        $companies = $reader->companies()->pluck('companies.id')->map(intval(...))->all();
        $party = (int) DB::table('related_parties')->where('id', $record[RelatedParty::class])->value('partner_id');
        $numbers = [
            '{company}' => $companies[0], '{product}' => $record[Product::class], '{invoice}' => $record[Invoice::class],
            '{approval}' => $record[Approval::class], '{customer}' => $party, '{supplier}' => $party,
        ];
        $pages = array_map(static fn (string $report): string => 'api/v1/reports/'.$report, ReportCatalogue::ids());

        foreach (Route::getRoutes() as $route) {
            $page = strtr($route->uri(), $numbers);

            if (in_array('GET', $route->methods(), true) && str_starts_with($page, 'api/v1/') && ! str_starts_with($page, 'api/v1/legal/') && ! str_contains($page, '{') && ! isset(self::TELLS_OF_PEOPLE[$page])) {
                $pages[] = $page;
            }
        }

        $asked = '?companies=all&entities=all&from=2026-01-01&to=2026-06-30&range=custom&start=2026-01-01&end=2026-06-30&currency=KWD';
        $addresses = array_map(static fn (string $page): string => $page.$asked, $pages);

        foreach (['Qamar', 'Zumurrud', 'Holding'] as $word) {
            array_push($addresses, "api/v1/search{$asked}&q={$word}", "api/v1/legal/search{$asked}&q={$word}");
        }

        $answers = [];

        foreach (array_unique($addresses) as $address) {
            $answer = $this->actingAs($reader)->getJson('/'.$address);
            self::assertLessThan(500, $answer->status(), $address.' breaks, so nothing can be learned from it');
            $answers[$address] = [$answer->status(), str_contains((string) $answer->headers->get('Content-Type'), 'json') ? $answer->json() : null];
        }

        $wanted = [
            'query_metrics' => ['metrics' => ['revenue'], 'dimensions' => ['product'], 'range' => 'this_year'],
            'forecast' => ['metric' => 'revenue', 'range' => 'this_year'],
            'simulate_scenario' => ['assumptions' => [['lever' => 'selling_price', 'change_percent' => '5']], 'range' => 'this_year'],
            'legal_law' => ['place' => (string) Jurisdiction::query()->value('code'), 'as_of' => '2026-06-15'],
            'legal_documents' => ['document_id' => $record[LegalDocument::class], 'part' => 1],
            'legal_contract_review' => ['document_id' => $record[LegalDocument::class]],
            'legal_workpaper_pack' => ['purpose' => 'audit'],
        ];

        foreach (app(ToolRegistry::class)->keys() as $tool) {
            $this->app->forgetScopedInstances();
            $this->actingAs($reader);
            $chosen = app(CompanyContext::class)->resolve($reader, $companies);
            app(LegalEntityContext::class)->resolveAll($reader);

            try {
                $said = app(ToolRegistry::class)->invoke($tool, ($wanted[$tool] ?? []) + ['from' => '2026-01-01', 'to' => '2026-06-30'], new ToolContext($reader, $chosen, 'en'))->payload();
                $answers['the assistant, '.$tool] = [200, json_decode((string) json_encode($said), true)];
            } catch (ToolRefused $refused) {
                $answers['the assistant, '.$tool] = [422, ['said' => $refused->getMessage()]];
            }
        }

        return $answers;
    }

    private function replaceWithheld(LegalEntity $entity, string $word, string $figure): void
    {
        foreach (self::WITHHELD as $table => $columns) {
            $kinds = collect(DB::select('select column_name, data_type from information_schema.columns where table_schema = current_schema() and table_name = ?', [$table]))->pluck('data_type', 'column_name');
            $rows = DB::table($table)->where($kinds->has('legal_entity_id') ? 'legal_entity_id' : 'id', $kinds->has('legal_entity_id') ? $entity->id : 0)
                ->where(self::WITHHELD_ONLY[$table] ?? []);
            $values = [];

            foreach ($columns as $column) {
                $values[$column] = match ($kinds[$column]) {
                    'numeric' => $figure,
                    'jsonb', 'json' => json_encode(['name' => $word]),
                    // One decision of an entity has one number in its minutes.
                    default => $column === 'minute_reference' ? DB::raw("'{$word} ' || id") : $word,
                };
            }

            self::assertGreaterThan(0, $rows->update($values), "there is nothing in {$table} to withhold");
        }
    }

    /**
     * The legal routes that open something private by its number, each with the numbers to walk up
     * to it with, the words its address takes beside them, and the kind of record each number is of.
     *
     * @param  array<string, int>  $record
     * @return list<array{0: RoutingRoute, 1: array<string, int>, 2: array<string, string>, 3: array<string, string>}>
     */
    private function routesByNumber(array $record): array
    {
        $words = self::words();
        $found = [];

        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1/legal/') || $route->parameterNames() === []) {
                continue;
            }

            [$class, $method] = [...explode('@', $route->getActionName()), '__invoke'];
            $signature = [];

            foreach ((new \ReflectionMethod($class, $method))->getParameters() as $parameter) {
                $type = $parameter->getType();
                $signature[$parameter->getName()] = $type instanceof \ReflectionNamedType ? $type->getName() : null;
            }

            $kinds = [];
            $said = [];

            foreach ($route->parameterNames() as $name) {
                self::assertArrayHasKey($name, $signature, $route->uri().' has a number in its address that its action never looks at');

                if ($signature[$name] === 'string') {
                    self::assertArrayHasKey($name, $words, $route->uri().' takes a word this test does not know. Add one that means something to words().');
                    $said[$name] = $words[$name];

                    continue;
                }

                $kind = class_exists((string) $signature[$name]) ? $signature[$name] : (self::LOOKED_UP_BY_HAND[$name] ?? $name);

                if (in_array($kind, self::PUBLIC_KNOWLEDGE, true)) {
                    continue;
                }

                self::assertArrayHasKey($kind, $record, $route->uri().' opens a '.$kind.' and this test has none of another company\'s to offer it. Add one to strangersRecords(), or to PUBLIC_KNOWLEDGE if it belongs to nobody.');
                $kinds[$name] = $kind;
            }

            if ($kinds !== []) {
                $found[] = [$route, $this->asOneFamily($kinds, $record), $said, $kinds];
            }
        }

        return $found;
    }

    /**
     * The numbers for one address, each record under the one it belongs to.
     *
     * A line of one paper asked for under another is refused for that alone, and nobody would learn
     * whether the route asks whose paper it is.
     *
     * @param  array<string, string>  $kinds
     * @param  array<string, int>  $record
     * @return array<string, int>
     */
    private function asOneFamily(array $kinds, array $record): array
    {
        $numbers = array_map(static fn (string $kind): int => $record[$kind], $kinds);

        foreach (array_reverse($kinds) as $name => $kind) {
            foreach ($kinds as $above => $parent) {
                if ($above === $name) {
                    break;
                }

                if (class_exists($kind) && class_exists($parent) && ($column = $this->columnNaming($kind, $parent)) !== null) {
                    $numbers[$above] = (int) (DB::table((new $kind)->getTable())->where('id', $numbers[$name])->value($column) ?? $numbers[$above]);
                }
            }
        }

        return $numbers;
    }

    /**
     * Which column of one kind of record says which record of the other it belongs to.
     *
     * Read once for each table: the walks ask this tens of thousands of times, and it is the
     * dearest question there is to put to the database.
     */
    private function columnNaming(string $child, string $parent): ?string
    {
        static $known = [];
        $columns = [];

        foreach ($known[$child] ??= Schema::getForeignKeys((new $child)->getTable()) as $key) {
            if ($key['foreign_table'] === (new $parent)->getTable()) {
                $columns[] = $key['columns'][array_search('id', $key['foreign_columns'], true)] ?? null;
            }
        }

        // A record can name two of a kind, itself and the other side. Whose it is has the plain name.
        $plain = Str::snake(class_basename($parent)).'_id';

        return in_array($plain, $columns, true) ? $plain : ($columns[0] ?? null);
    }

    /** @param  array<string, int|string>  $parts  what is public and named by number stands as the first there is */
    private static function address(RoutingRoute $route, array $parts): string
    {
        return '/'.preg_replace_callback('/\{(\w+)\??\}/', static fn (array $found): string => (string) ($parts[$found[1]] ?? 1), $route->uri());
    }

    /**
     * One of everything a legal route opens, all of it that company's.
     *
     * Written straight to the tables. What is being asked is whether a reader can reach the row, and
     * a writer with rules of its own would only make a refusal harder to read.
     *
     * @return array<string, int>
     */
    private function strangersRecords(LegalEntity $entity, Company $company): array
    {
        $owned = ['legal_entity_id' => $entity->id, 'created_at' => now(), 'updated_at' => now()];
        $books = ['company_id' => $company->id, 'created_at' => now(), 'updated_at' => now()];
        $digest = str_repeat('a', 64);
        $this->oneOfEachFor($entity, $company);
        $theirs = [];

        foreach (self::scopedModels() as [$model, $column]) {
            // What a company has one of at the most is known by its company.
            $theirs[$model] = (int) $model::query()->withoutGlobalScopes()->where($column, $entity->id)->value((new $model)->getKeyName());
        }

        $period = DB::table('legal_closing_periods')->insertGetId($books + [
            'scope' => 'month', 'period_start' => '2026-01-01', 'period_end' => '2026-01-31', 'label' => '2026-01', 'opened_at' => now(),
        ]);
        $policy = DB::table('legal_guardrail_policies')->insertGetId($owned + ['scope_kind' => 'legal_entity']);
        $decision = DB::table('legal_guardrail_decisions')->insertGetId([
            'legal_entity_id' => $entity->id, 'scope_kind' => 'legal_entity', 'attempt_key' => (string) Str::uuid(), 'operation' => 'export.produce',
            'subject_key' => 'report:x', 'made_by' => 'person', 'finding' => 'none', 'posture' => 'observe', 'effect' => 'proceeded',
            'reason_en' => 'Fixture', 'reason_ar' => 'تجربة', 'request_summary' => '{}', 'trace' => '{}', 'request_digest' => $digest,
            'findings_digest' => $digest, 'decided_at' => now(),
        ]);

        $upload = DB::table('ai_attachments')->insertGetId([
            'user_id' => $this->linkVerifier()->id, 'closing_period_id' => $period, 'company_ids' => json_encode([$company->id]), 'original_name' => 'paper.pdf',
            'mime' => 'application/pdf', 'extension' => 'pdf', 'bytes' => 1, 'sha256' => $digest, 'kind' => 'document', 'state' => 'ready',
        ]);
        $export = DB::table('report_exports')->insertGetId([
            'user_id' => $this->linkVerifier()->id, 'report_key' => 'audit_package', 'format' => 'pdf', 'filters' => '{}', 'download_token' => Str::random(48), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $figures = DB::table('calculation_artifacts')->insertGetId([
            'company_id' => $company->id, 'kind' => 'audit_package', 'subject' => 'fixture', 'artifact_key' => $digest, 'metric_ids' => '[]', 'scope_fingerprint' => $digest,
            'engine_version' => 'fixture', 'rule_pack_versions' => '[]', 'payload' => '{}', 'payload_digest' => $digest, 'inputs' => '[]', 'record_references' => '[]', 'created_at' => now(),
        ]);
        $method = DB::table('books_audit_methods')->insertGetId([
            'check_key' => 'fixture_'.$entity->id, 'digest' => $digest, 'title' => 'Fixture', 'title_ar' => 'تجربة', 'method' => 'Fixture', 'method_ar' => 'تجربة',
            'remediation' => 'Fixture', 'remediation_ar' => 'تجربة', 'severity' => 'notable', 'confidence' => 'warning',
        ]);
        $scenario = DB::table('what_if_scenarios')->insertGetId($owned + [
            // Shared, or it would be nobody else's to open whatever entity it is about.
            'user_id' => $this->linkVerifier()->id, 'name' => 'Fixture '.$entity->id, 'shared' => true, 'definition' => '{}', 'legal_scenario_type' => 'growth', 'legal_definition' => '{}', 'legal_definition_version' => 1,
        ]);
        $mirrored = ['odoo_connection_id' => $company->odoo_connection_id, 'odoo_id' => 70_000 + $entity->id];
        $engagement = DB::table('user_legal_entity_access')->where('legal_entity_id', $entity->id)->whereNotNull('discipline')->sole();

        return [
            'engagement' => (int) $engagement->id,
            'report' => $export,
            'room' => $theirs[LegalDataRoom::class],
            'paper' => $theirs[LegalDataRoomDocument::class],
            'advisor' => (int) $engagement->user_id,
            'credential' => (int) DB::table('advisor_standings')->where('user_id', $engagement->user_id)->value('id'),
            ClosingDocument::class => DB::table('legal_closing_documents')->insertGetId($books + ['closing_period_id' => $period, 'ai_attachment_id' => $upload, 'attached_at' => now()]),
            ClosingPackage::class => DB::table('legal_closing_packages')->insertGetId($books + [
                'closing_period_id' => $period, 'kind' => 'audit_package', 'language' => 'en', 'report_export_id' => $export, 'calculation_artifact_id' => $figures, 'source_fingerprint' => $digest, 'content_digest' => $digest,
            ]),
            CompanyMailbox::class => DB::table('company_mailboxes')->insertGetId($books + ['address' => 'legal@example.test', 'authorised_at' => now()]),
            BooksAuditSweep::class => DB::table('books_audit_sweeps')->insertGetId($books + [
                'span' => 'recent', 'covers_from' => '2026-01-01', 'covers_to' => '2026-01-31', 'starts_at' => 'usual_window', 'opened_at' => now(),
            ]),
            BooksAuditFinding::class => DB::table('books_audit_findings')->insertGetId($books + [
                // Of a check there is, or nobody could open it, whosever books it is about.
                'books_audit_method_id' => $method, 'check_key' => self::words()['check'], 'fingerprint' => $digest, 'kind' => 'fixture', 'reference' => 'Fixture', 'starts_on' => '2026-01-01', 'ends_on' => '2026-01-31',
                'evidence' => '{}', 'first_seen_at' => now(), 'last_seen_at' => now(),
            ]),
            Product::class => DB::table('products')->insertGetId($books + $mirrored + ['name' => 'Fixture']),
            Invoice::class => DB::table('invoices')->insertGetId($books + $mirrored + [
                'move_type' => 'out_invoice', 'state' => 'posted', 'date' => '2026-01-15', 'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
            ]),
            SavedAnalysis::class => DB::table('saved_analyses')->insertGetId([
                'user_id' => $this->linkVerifier()->id, 'kind' => SavedAnalysis::KIND_CUSTOM, 'name' => 'Fixture '.$entity->id, 'definition' => '{}', 'created_at' => now(), 'updated_at' => now(),
            ]),
            Approval::class => DB::table('approvals')->insertGetId($owned + [
                'operation' => ApprovalOperation::GUARDRAIL_RELEASE, 'scope_kind' => 'legal_entity', 'payload' => '{}', 'payload_digest' => $digest,
            ]),
            Task::class => DB::table('tasks')->insertGetId($owned + ['kind' => 'general', 'scope_kind' => 'legal_entity', 'title' => 'Fixture', 'jurisdiction_id' => $this->jurisdictionForIsolation()->id]),
            ClosingPeriod::class => $period,
            ClosingBlocker::class => DB::table('legal_closing_blockers')->insertGetId($books + [
                'closing_period_id' => $period, 'subject' => 'Fixture', 'subject_ar' => 'تجربة', 'affects' => 'Fixture', 'affects_ar' => 'تجربة', 'raised_at' => now(),
            ]),
            'item' => 1,
            // Which version of the period, counted from one within it.
            'number' => $this->versionOf($period, $books, $digest),
            'grant' => DB::table('user_legal_entity_access')->insertGetId($owned + ['user_id' => $this->userWith([])->id]),
            LegalGuardrailPolicy::class => $policy,
            LegalGuardrailPolicyVersion::class => DB::table('legal_guardrail_policy_versions')->insertGetId([
                'legal_guardrail_policy_id' => $policy, 'version_number' => 1, 'title' => 'Fixture', 'title_ar' => 'تجربة', 'rationale' => 'Fixture',
                'on_outage' => 'proceed', 'on_stale_rule' => 'proceed', 'on_integration_unavailable' => 'proceed', 'on_missing_evidence' => 'proceed',
                'definition_version' => 1, 'definition_digest' => $digest, 'proposed_at' => now(),
            ]),
            LegalGuardrailDecision::class => $decision,
            LegalGuardrailRelease::class => DB::table('legal_guardrail_releases')->insertGetId([
                'legal_entity_id' => $entity->id, 'legal_guardrail_decision_id' => $decision, 'scope_kind' => 'legal_entity', 'kind' => 'correction', 'operation' => 'export.produce',
                'subject_key' => 'report:x', 'findings_digest' => $digest, 'reason' => 'Fixture', 'granted_at' => now(), 'expires_at' => now()->addDay(),
            ]),
            'study' => DB::table('expansion_studies')->insertGetId($owned + [
                'title' => 'Fixture', 'title_ar' => 'تجربة', 'definition_version' => 1, 'reporting_currency' => 'KWD', 'jurisdiction_ids' => '[1,2]', 'recorded_at' => now(),
            ]),
            'scenario' => $scenario,
            'working' => DB::table('calculation_artifacts')->insertGetId([
                'company_id' => $company->id, 'kind' => TaxWorkingRecords::KIND, 'subject' => 'legal_entity:'.$entity->id.':'.CorporateTaxComputation::KIND.':2026-01-01:2026-01-31',
                'artifact_key' => hash('sha256', 'working:'.$entity->id), 'metric_ids' => '[]', 'scope_fingerprint' => $digest, 'engine_version' => 'fixture', 'rule_pack_versions' => '[]',
                'payload' => json_encode((new TaxComputation(CorporateTaxComputation::KIND, '2026-01-01', '2026-01-31', 'KWD'))->kept()),
                'payload_digest' => $digest, 'record_references' => '[]', 'created_at' => now(),
                'inputs' => json_encode(['kind' => CorporateTaxComputation::KIND, 'legal_entity_id' => $entity->id, 'company_id' => $company->id, 'from' => '2026-01-01', 'to' => '2026-01-31']),
            ]),
            WhatIfScenarioRun::class => DB::table('what_if_scenario_runs')->insertGetId([
                'what_if_scenario_id' => $scenario, 'user_id' => $this->linkVerifier()->id, 'question' => '{}', 'rules' => '[]', 'readings' => '[]', 'grants' => '[]',
                'fingerprint' => $digest, 'answer_digest' => $digest, 'first_ran_at' => now(), 'last_ran_at' => now(),
            ]),
        ] + $theirs;
    }

    /**
     * A period that was approved once and opened again.
     *
     * @param  array<string, mixed>  $books
     */
    private function versionOf(int $period, array $books, string $digest): int
    {
        DB::table('legal_closing_versions')->insert($books + [
            'closing_period_id' => $period, 'number' => 1, 'source_fingerprint' => $digest,
            'approved_at' => now(), 'ended_at' => now(), 'ended_because' => ClosingVersion::REOPENED,
        ]);

        return 1;
    }

    /** One of every private kind of record a model of this module has, all of it this legal person's. */
    private function oneOfEachFor(LegalEntity $entity, Company $company): void
    {
        $this->factFor($entity);
        $this->establishmentFor($entity);
        $this->registrationFor($entity);
        $this->changeFor($entity);
        $this->lifecycleFor($entity);
        $this->linksFor($entity);
        $this->ownBooksFor($entity);
        $obligation = $this->obligationFor($entity);
        $this->obligationEvidenceFor($obligation);
        $this->obligationContributionFor($obligation);
        $this->obligationExceptionFor($obligation);
        $this->obligationEvaluationFor($obligation);
        $this->obligationOverrideFor($obligation);
        $this->obligationEscalationFor($obligation);
        $this->monitoringFor($obligation);
        $this->penaltyEstimateFor($this->riskEvidenceFor($this->riskFor($entity)));
        $this->caseRiskFor($this->caseFor($entity), $this->riskFor($entity));
        $this->correctionsFor($this->caseFor($entity), $this->riskFor($entity));
        $this->fineFor($this->riskFor($entity));
        $this->governanceProofFor($entity);
        $this->provisionFor($entity);
        $this->taxCreditFor($entity);
        $this->taxPeriodResultFor($entity);
        $this->taxAdjustmentFor($entity);
        $this->taxPlaceFigureFor($entity);
        $this->taxSettlementsFor($entity);
        $this->auditSweepFor($entity);
        $this->productComplianceFileFor($entity, $company);
        $paper = $this->documentFor($entity);
        $this->correspondenceEventFor($this->correspondenceFor($entity));
        $this->contractTextsFor($entity);
        $this->potentialMatchFor($this->screeningRunFor($entity));
        $this->controlExceptionFor($this->controlTestFor($this->controlFor($entity)));
        $this->legalCostFor($entity);
        $this->complianceFor($entity);
        $this->filingFor($obligation, $company);
        $this->officerFor($entity, $obligation);
        $this->executiveReviewFor($entity);
        $this->outsidersOf($entity, $obligation, $paper);
        $this->partDecidedFor($entity);
        $this->lawLookedFor($entity);
        StrategyRecords::makeFor($entity, $this->linkVerifier());
        EnterpriseRecords::makeFor($entity, $this->linkVerifier());
    }

    /** Where the law is looked for is nobody's own. That this company asked, and how it wants it, is its own. */
    private function lawLookedFor(LegalEntity $entity): void
    {
        $walk = LegalDiscovery::query()->create([
            'jurisdiction_id' => $this->jurisdictionForIsolation()->id, 'topic' => 'employment', 'state' => LegalDiscovery::DONE, 'cause' => LegalDiscovery::FOR_A_COMPANY,
            'asked_at' => now(), 'ended_at' => now(),
        ]);
        LegalResearchErrand::query()->withoutGlobalScopes()->create(['legal_entity_id' => $entity->id, 'legal_discovery_id' => $walk->id, 'asked_at' => now()]);
        LegalResearchPreference::query()->withoutGlobalScopes()->create(['legal_entity_id' => $entity->id, 'left_out_places' => []]);
    }

    /** One part of the centre left on by name, so that nothing here is off because of it. */
    private function partDecidedFor(LegalEntity $entity): void
    {
        $said = ['legal_entity_id' => $entity->id, 'module' => CapabilityRegister::RISKS, 'is_on' => true, 'created_at' => now(), 'updated_at' => now()];

        DB::table('legal_entity_module_switches')->insert($said);
        DB::table('legal_entity_module_decisions')->insert($said + ['decided_at' => now()]);
    }

    /** An adviser with a licence, engaged for it, who was asked, asked for a paper and wrote a note. And a room with that paper in it. */
    private function outsidersOf(LegalEntity $entity, LegalObligation $obligation, LegalDocument $paper): void
    {
        $adviser = $this->adviserFromOutside();
        $this->licensed($adviser);
        $under = [
            'legal_entity_id' => $entity->id, 'engagement_id' => $this->engage($adviser, $entity)->id, 'subject_kind' => 'obligation', 'subject_id' => $obligation->id,
            'created_at' => now(), 'updated_at' => now(),
        ];

        DB::table('adviser_assignments')->insert($under + ['origin' => 'given', 'purpose' => 'Fixture', 'starts_at' => now()->subDay(), 'expires_at' => now()->addWeek()]);
        DB::table('legal_advice_reviews')->insert($under + ['reviewer_id' => $adviser->id, 'asked_at' => now(), 'subject_facts' => '{}', 'asked_digest' => str_repeat('a', 64)]);
        DB::table('legal_advice_requests')->insert($under + [
            'asked_by' => $adviser->id, 'kind' => 'missing_data', 'title' => 'Fixture', 'dedupe_key' => str_repeat('d', 64),
            'state' => 'answered', 'answered_at' => now(), 'answer_document_id' => $paper->id,
        ]);
        DB::table('legal_advice_notes')->insert($under + ['written_by' => $adviser->id, 'body' => 'Fixture']);
        $this->roomBehindALink($paper);
    }

    /** The officer's leave, one turn of it with a step, what it read and what it suggested, and one act outside. */
    private function officerFor(LegalEntity $entity, LegalObligation $obligation): void
    {
        $its = ['legal_entity_id' => $entity->id, 'created_at' => now(), 'updated_at' => now()];
        $about = ['subject_kind' => 'duty', 'subject_id' => $obligation->id];
        $digest = str_repeat('a', 64);

        $leave = DB::table('legal_officer_mandates')->insertGetId($its + ['granted_at' => now(), 'operations' => json_encode([AutonomyCatalogue::FOLLOW_DUTIES])]);
        $run = DB::table('legal_officer_runs')->insertGetId($its + [
            'legal_officer_mandate_id' => $leave, 'slot' => '2026-06-15', 'cause' => LegalOfficerRun::BY_SCHEDULE, 'profile' => 'legal',
            'operations' => json_encode([AutonomyCatalogue::FOLLOW_DUTIES]), 'state' => LegalOfficerRun::FINISHED,
            'started_at' => now(), 'seen_at' => now(), 'finished_at' => now(),
        ]);
        $step = DB::table('legal_officer_steps')->insertGetId($its + [
            'legal_officer_run_id' => $run, 'step' => 'duties', 'position' => 1, 'operation' => AutonomyCatalogue::FIND_DUTIES_AND_RISKS,
            'autonomy' => AutonomyCatalogue::AUTONOMOUS, 'state' => LegalOfficerStep::DONE, 'started_at' => now(), 'finished_at' => now(),
        ]);
        DB::table('legal_officer_items')->insert([
            'legal_officer_run_id' => $run, 'legal_officer_step_id' => $step, 'legal_entity_id' => $entity->id,
            'part' => LegalOfficerItem::READ, 'kind' => 'duty', 'record_id' => $obligation->id, 'created_at' => now(),
        ]);
        DB::table('legal_officer_proposals')->insert($its + [
            'legal_officer_run_id' => $run, 'kind' => LegalOfficerProposal::REMEDY, 'gap' => 'obligation_overdue', 'gap_key' => 'fixture',
            'legal_obligation_id' => $obligation->id, 'needs_permission' => Permissions::LEGAL_APPROVE_ACTIONS,
        ]);
        DB::table('legal_outward_attempts')->insert($its + $about + [
            'operation' => AutonomyCatalogue::PAY, 'made_by' => LegalOutwardAttempt::BY_A_PERSON, 'state' => LegalOutwardAttempt::BLOCKED,
            'reasons' => json_encode(['no_connector']), 'attempted_at' => now(),
        ]);
        DB::table('legal_outward_outcomes')->insert($its + $about + [
            'operation' => AutonomyCatalogue::PAY, 'payload_digest' => $digest, 'evidence_sha256' => $digest, 'done_on' => '2026-06-14',
            'approval_id' => DB::table('approvals')->insertGetId($its + [
                'operation' => ApprovalOperation::PAYMENT_AUTHORISE, 'scope_kind' => 'legal_entity', 'payload' => '{}', 'payload_digest' => $digest,
            ]),
            'evidence_document_id' => LegalDocument::query()->withoutLegalEntityScope()->where('legal_entity_id', $entity->id)->value('id'),
        ]);
    }

    /** One review the executives went through, with the step that checked the records. */
    private function executiveReviewFor(LegalEntity $entity): void
    {
        $its = ['legal_entity_id' => $entity->id, 'created_at' => now(), 'updated_at' => now()];
        $run = DB::table('legal_executive_runs')->insertGetId($its + [
            'slot' => 'month:2026-06', 'cause' => LegalExecutiveRun::BY_SCHEDULE, 'period_from' => '2026-01-01', 'period_to' => '2026-06-15',
            'days_ahead' => 90, 'locale' => 'en', 'state' => LegalExecutiveRun::FINISHED, 'conclusion' => LegalExecutiveRun::NOTHING_FOUND,
            'because' => '[]', 'open' => '[]', 'started_at' => now(), 'seen_at' => now(), 'finished_at' => now(),
        ]);
        DB::table('legal_executive_steps')->insert($its + [
            'legal_executive_run_id' => $run, 'position' => 1, 'step' => 'evidence', 'role' => ExecutiveRoles::INTERNAL_AUDITOR, 'agent_key' => 'fixture',
            'state' => LegalExecutiveStep::DONE, 'engine' => 'quality_center', 'engine_version' => 'fixture', 'basis' => LegalExecutiveStep::MEASURED,
            'permissions' => json_encode([Permissions::LEGAL_VIEW]), 'started_at' => now(), 'finished_at' => now(),
        ]);
    }

    /** A verified link from one legal entity to one company, with an entity created for it. */
    private function entityLinkedTo(Company $company, string $name = 'Linked Entity'): LegalEntity
    {
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => $name,
            'country_code' => (string) ($company->country_code ?: 'KW'),
        ]);

        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'company_id' => $company->id,
            'odoo_connection_id' => $company->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED,
            'verified_by' => $this->linkVerifier()->id,
            'verified_at' => now(),
        ]);

        return $entity;
    }

    private ?User $verifier = null;

    private function linkVerifier(): User
    {
        return $this->verifier ??= $this->userWith([], [], true);
    }

    private function factFor(LegalEntity $entity): LegalEntityFact
    {
        return LegalEntityFact::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'fact_key' => LegalFactKey::LICENSED_ACTIVITY,
            'value' => ['label' => 'General trading'],
            'provenance' => LegalFactKey::ASSERTED,
            'effective_from' => '2026-01-01',
        ]);
    }

    private function establishmentFor(LegalEntity $entity): LegalEntityEstablishment
    {
        return LegalEntityEstablishment::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'kind' => 'branch',
            'name' => 'A branch',
        ]);
    }

    /**
     * One governance act of this entity's, and the proof an authority registered it.
     *
     * Left `drafted` on purpose. This file is about the scope and nothing else, and a recorded act
     * needs an approved, consumed approval bound to its content digest — a fixture this test has no
     * reason to build, and building it would make an isolation test depend on the approval gate.
     * The proof's own trigger does require a recorded act, so the two are written in order: the act
     * is recorded through the approval only here, where the proof needs it.
     */
    private function governanceActFor(LegalEntity $entity, string $state = 'drafted'): LegalGovernanceAct
    {
        $particulars = ['business' => 'A decision of the board'];
        $digest = GovernanceActKind::digestOf([
            'legal_entity_id' => $entity->id,
            'kind' => GovernanceActKind::RESOLUTION_OTHER,
            'title' => 'A resolution',
            'particulars' => $particulars,
        ]);

        /** @var LegalGovernanceAct $act */
        $act = LegalGovernanceAct::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'kind' => GovernanceActKind::RESOLUTION_OTHER,
            'record_state' => LegalGovernanceAct::DRAFTED,
            'title' => 'A resolution',
            'particulars' => $particulars,
            'content_digest' => $digest,
            'decision_mode' => 'meeting',
            'decided_on' => '2026-12-01',
            'minute_reference' => 'BM-ISO-'.$entity->id,
        ]);

        if ($state === LegalGovernanceAct::RECORDED) {
            $approval = $this->governanceApprovalFor(
                $entity,
                ApprovalOperation::GOVERNANCE_ACT_RECORD,
                ['content_digest' => $digest, 'act_kind' => GovernanceActKind::RESOLUTION_OTHER],
            );

            DB::table('legal_governance_acts')->where('id', $act->id)->update([
                'record_state' => LegalGovernanceAct::RECORDED,
                'decided_by_body' => 'board',
                'recorded_by' => $this->linkVerifier()->id,
                'approval_id' => $approval,
            ]);

            $act->refresh();
        }

        return $act;
    }

    /** One line of an entity's own history. */
    /** One step of closing a company, and a request to a bank. */
    private function lifecycleFor(LegalEntity $entity): void
    {
        /** @var LegalLifecycleCase $case */
        $case = LegalLifecycleCase::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id, 'kind' => LegalLifecycleCase::DISSOLUTION, 'opened_on' => '2026-01-01',
        ]);
        LegalLifecycleStage::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id, 'legal_lifecycle_case_id' => $case->id, 'stage' => 'tax_clearance', 'position' => 10,
        ]);
        LegalBankOpening::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id, 'bank_name' => 'Example Bank', 'requested_on' => '2026-01-01',
            'jurisdiction_id' => Jurisdiction::query()->firstOrCreate(['code' => 'ZZ'], ['level' => 'country', 'country_code' => 'ZZ', 'name' => 'Example place'])->id,
        ]);
    }

    /** What somebody has begun to enter about a company, and one line of its own books. */
    private function ownBooksFor(LegalEntity $entity): void
    {
        LegalOnboarding::query()->withoutLegalEntityScope()->create(['legal_entity_id' => $entity->id, 'way_in' => 'without_odoo', 'steps' => (object) []]);
        $import = LegalAccountingImport::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id, 'file_name' => 'books.csv', 'file_sha256' => hash('sha256', 'books'), 'currency' => 'ZZZ',
            'state' => LegalAccountingImport::READ, 'rows_read' => 1, 'rows_new' => 1, 'rows_repeated' => 0, 'rows_refused' => 0, 'problems' => [],
        ]);
        LegalAccountingEntry::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id, 'legal_accounting_import_id' => $import->id, 'line' => 2, 'entry_date' => '2026-01-01',
            'account_code' => '1', 'account_type' => 'income', 'debit' => '0', 'credit' => '1', 'currency' => 'ZZZ', 'digest' => hash('sha256', 'line'),
        ]);
        $by = ['legal_entity_id' => $entity->id];
        $person = User::query()->value('id') ?? $this->userWith([])->id;
        $account = ['account_code' => null, 'account_name' => 'Bank'];
        $paper = LegalDocument::query()->withoutLegalEntityScope()->create($by + ['classification' => 'bank_document', 'title' => 'Statement of a fixture', 'title_ar' => 'كشف']);
        LegalBookRule::query()->withoutLegalEntityScope()->create($by + ['one_person_reviews_and_approves' => true, 'because' => 'A fixture', 'said_by' => $person, 'said_at' => now()]);
        LegalBookSensitiveAccount::query()->withoutLegalEntityScope()->create($by + ['account' => 'bank', 'by_code' => false, 'name' => 'Bank', 'marked_by' => $person, 'marked_at' => now()]);
        LegalBookExpectation::query()->withoutLegalEntityScope()->create($by + $account + ['kind' => 'balance', 'every_months' => 1, 'first_month' => '2026-01-01', 'said_by' => $person, 'said_at' => now()]);
        LegalBookBalance::query()->withoutLegalEntityScope()->create($by + $account + ['on_day' => '2026-01-31', 'amount' => '1', 'currency' => 'ZZZ', 'evidence_document_id' => $paper->id, 'entered_by' => $person, 'entered_at' => now()]);
        LegalBookGap::query()->withoutLegalEntityScope()->create($by + ['month' => '2026-01-01', 'what' => 'A fixture', 'opened_by' => $person, 'opened_at' => now()]);
        LegalBookAttestation::query()->withoutLegalEntityScope()->create($by + ['month' => '2026-01-01', 'evidence_digest' => hash('sha256', 'month'), 'asked_by' => $person, 'asked_at' => now()]);
    }

    private function linksFor(LegalEntity $entity): void
    {
        $act = $this->governanceActFor($entity);
        $act->forceFill(['minute_reference' => 'BM-LINK-'.$entity->id])->save();
        $other = LegalEntity::query()->withoutLegalEntityScope()->create(['name' => 'Another company', 'country_code' => 'ZZ']);

        LegalGovernanceOutcome::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id, 'legal_governance_act_id' => $act->id, 'planned_entity_id' => $other->id,
        ]);
        LegalEntitySuccession::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id, 'successor_id' => $other->id, 'structure' => 'asset_purchase', 'effective_on' => '2026-01-01',
            'legal_governance_act_id' => $act->id, 'act_entity_id' => $entity->id,
        ]);
        LegalDividendPayment::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id, 'legal_governance_act_id' => $act->id, 'legal_entity_fact_id' => $this->factFor($entity)->id,
            'paid_on' => '2026-01-01', 'amount' => '1', 'currency' => 'ZZZ', 'reference' => 'Fixture '.$entity->id,
        ]);
    }

    private function changeFor(LegalEntity $entity): LegalEntityChange
    {
        /** @var LegalEntityChange $change */
        $change = LegalEntityChange::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'subject' => LegalEntityChange::IDENTITY,
            'subject_id' => $entity->id,
            'action' => LegalEntityChange::RECORDED,
            'after' => ['entity_form' => 'example'],
            'effective_on' => '2026-01-01',
            'provenance' => 'asserted',
            'recorded_at' => now(),
            'material' => false,
        ]);

        return $change;
    }

    /**
     * §22's document, written straight through the scope.
     *
     * Deliberately not through `DocumentRegister`: this test is about whether the *global scope*
     * fails closed, and routing it through a writer with its own validation would make a scope
     * failure and a validation failure look the same from here. The register's own suite covers
     * the gates.
     */
    private function documentFor(LegalEntity $entity): LegalDocument
    {
        /** @var LegalDocument $document */
        $document = LegalDocument::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'classification' => DocumentCategory::COMMERCIAL_LICENCE,
            'title' => 'Commercial licence '.$entity->id,
            'title_ar' => 'رخصة تجارية '.$entity->id,
            'reference' => 'CL-ISO-'.$entity->id,
            'issued_on' => '2026-01-04',
            'expires_on' => '2027-01-03',
            'expiry_provenance' => LegalDocument::ASSERTED,
            'state' => LegalDocument::ACTIVE,
        ]);

        $this->documentReadingFor($document, $this->establishmentFor($entity));

        return $document;
    }

    /** What was read out of it, a clause it was searched for, and the branch it belongs to. */
    private function documentReadingFor(LegalDocument $document, LegalEntityEstablishment $branch): void
    {
        $pins = ['legal_entity_id' => $document->legal_entity_id, 'legal_document_id' => $document->id];

        $reading = LegalDocumentExtraction::query()->withoutLegalEntityScope()->create([
            ...$pins,
            'version' => 1,
            'state' => 'extracted',
            'text' => 'Synthetic words of document '.$document->id,
            'source_sha256' => hash('sha256', 'synthetic '.$document->id),
            'read_at' => now(),
        ]);

        LegalDocumentFinding::query()->withoutLegalEntityScope()->create([
            ...$pins,
            'legal_document_extraction_id' => $reading->id,
            'clause' => Clause::TERMINATION,
            'found' => false,
            'method' => 'patterns',
            'method_version' => '1',
        ]);

        LegalDocumentDecision::query()->withoutLegalEntityScope()->create([
            ...$pins,
            'decision' => LegalDocumentDecision::HOLD_PLACED,
            'reason' => 'A synthetic dispute about document '.$document->id,
            'decided_at' => now(),
        ]);

        LegalDocumentLink::query()->withoutLegalEntityScope()->create([
            ...$pins,
            'legal_entity_establishment_id' => $branch->id,
            'linked_at' => now(),
        ]);
    }

    /** §23's exchange, written the same way and for the same reason. */
    private function correspondenceFor(LegalEntity $entity): LegalCorrespondence
    {
        /** @var LegalCorrespondence $thread */
        $thread = LegalCorrespondence::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'jurisdiction_id' => $this->jurisdictionForIsolation()->id,
            'direction' => CorrespondenceVocabulary::INCOMING,
            'classification' => CorrespondenceVocabulary::INFORMATION_REQUEST,
            'subject' => 'Request for records '.$entity->id,
            'subject_ar' => 'طلب سجلات '.$entity->id,
            'received_on' => '2026-12-01',
            'state' => CorrespondenceVocabulary::RECEIVED,
            'response_due_state' => CorrespondenceVocabulary::DEADLINE_NOT_READ,
        ]);

        LegalCorrespondenceDraft::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'legal_correspondence_id' => $thread->id,
            'version' => 1,
            'method' => LegalCorrespondenceDraft::WRITTEN,
            'paragraphs' => [['kind' => 'wording', 'text' => 'Synthetic words '.$thread->id, 'text_ar' => null]],
            'text_sha256' => hash('sha256', 'synthetic '.$thread->id),
            'authored_at' => now(),
        ]);

        LegalCorrespondenceRequirement::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'legal_correspondence_id' => $thread->id,
            'title' => 'Records '.$entity->id,
        ]);

        return $thread;
    }

    /** A template, and a draft made from it. */
    private function contractTextsFor(LegalEntity $entity): void
    {
        $its = ['legal_entity_id' => $entity->id, 'contract_type' => 'other', 'language' => ContractVocabulary::ENGLISH];
        $words = [
            'clauses' => [['key' => 'c1', 'heading' => 'Subject', 'heading_ar' => null, 'text' => 'Synthetic words '.$entity->id, 'text_ar' => null, 'rests_on' => null, 'by' => 'person', 'model' => null, 'taken_over' => null]],
            'filled' => [], 'how' => ContractVocabulary::WRITTEN, 'text_sha256' => hash('sha256', 'synthetic '.$entity->id), 'written_at' => now(),
        ];
        $written = static fn (LegalContractText $text): LegalContractTextVersion => LegalContractTextVersion::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $text->legal_entity_id, 'legal_contract_text_id' => $text->id, 'version' => 1, ...$words,
        ]);

        $template = LegalContractText::query()->withoutLegalEntityScope()->create($its + [
            'kind' => ContractVocabulary::TEMPLATE, 'title' => 'Written by the isolation fixture', 'title_ar' => 'كتبه الاختبار',
        ]);
        $draft = LegalContractText::query()->withoutLegalEntityScope()->create($its + [
            'kind' => ContractVocabulary::DRAFT, 'title' => 'Draft '.$entity->id, 'title_ar' => 'مسودة '.$entity->id, 'template_version_id' => $written($template)->id,
        ]);
        $written($draft);
    }

    private function governanceProofFor(LegalEntity $entity): LegalGovernanceActRegistration
    {
        $act = $this->governanceActFor($entity, LegalGovernanceAct::RECORDED);

        $approval = $this->governanceApprovalFor(
            $entity,
            ApprovalOperation::GOVERNANCE_REGISTRATION_ATTEST,
            [
                'content_digest' => (string) $act->content_digest,
                'legal_governance_act_id' => (string) $act->id,
            ],
        );

        /** @var LegalGovernanceActRegistration $proof */
        $proof = LegalGovernanceActRegistration::query()->withoutLegalEntityScope()->create([
            'legal_governance_act_id' => $act->id,
            'legal_entity_id' => $entity->id,
            'external_party' => 'Department of Economic Development',
            'requirement' => GovernanceActKind::REGISTRATION_REQUIRED,
            'outcome' => LegalGovernanceActRegistration::REGISTERED,
            'filed_on' => '2026-12-02',
            'registered_on' => '2026-12-04',
            'authority_reference' => 'CR-ISO-'.$entity->id,
            'instrument_kind' => 'certificate',
            'approval_id' => $approval,
        ]);

        return $proof;
    }

    /** @param array<string, string> $payload */
    private function governanceApprovalFor(LegalEntity $entity, string $operation, array $payload): int
    {
        return (int) DB::table('approvals')->insertGetId([
            'operation' => $operation,
            'scope_kind' => 'legal_entity',
            'legal_entity_id' => $entity->id,
            'status' => 'approved',
            'payload' => json_encode($payload),
            'payload_digest' => hash('sha256', (string) json_encode($payload)),
            'requested_by' => $this->linkVerifier()->id,
            'requested_at' => now(),
            'decided_by' => $this->linkVerifier()->id,
            'decided_at' => now(),
            'consumed_at' => now(),
            'consumed_by' => $this->linkVerifier()->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function registrationFor(LegalEntity $entity): LegalEntityRegistration
    {
        return LegalEntityRegistration::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'kind' => 'vat',
            'number' => 'VAT-'.$entity->id,
            'status' => 'active',
        ]);
    }

    /**
     * One obligation this entity owes.
     *
     * `origin` is `manual` with its provenance stated, because a derived obligation must name the
     * rule version that decided it and this fixture has no pack behind it — writing one anyway would
     * mean either a dangling rule id or a CHECK the schema would rightly refuse. The applicability is
     * `unknown`, which is what an obligation nobody has evaluated honestly says.
     */
    private function obligationFor(LegalEntity $entity): LegalObligation
    {
        return LegalObligation::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'jurisdiction_id' => $this->jurisdictionForIsolation()->id,
            'obligation_key' => 'value_added_tax:vat.return',
            'period_key' => '2026-Q4',
            'trigger_key' => '',
            'topic' => 'value_added_tax',
            'recurrence' => 'periodic',
            'origin' => LegalObligation::MANUAL,
            'manual_provenance' => 'Written by the isolation fixture, with no pack behind it.',
            'applicability' => 'unknown',
            'compliance_status' => LegalObligation::UNKNOWN,
            'lifecycle_state' => LegalObligation::DRAFT,
            'determined_at' => now(),
        ]);
    }

    /**
     * One piece of evidence against that obligation.
     *
     * The entity is copied from the obligation rather than passed separately: the composite foreign
     * key onto `legal_obligations (id, legal_entity_id)` refuses a mismatched pair, which is the
     * protection this fixture would otherwise be the first thing to work around.
     */
    private function obligationEvidenceFor(LegalObligation $obligation): LegalObligationEvidence
    {
        return LegalObligationEvidence::query()->withoutLegalEntityScope()->create([
            'legal_obligation_id' => $obligation->id,
            'legal_entity_id' => $obligation->legal_entity_id,
            'kind' => LegalObligationEvidence::DOCUMENT,
            'reference' => 'ISO-'.$obligation->id,
            'recorded_at' => now(),
        ]);
    }

    /**
     * One rule's line against that obligation — §15's merged provenance.
     *
     * The entity is copied from the obligation for the same reason the evidence fixture copies it:
     * the composite foreign key onto `legal_obligations (id, legal_entity_id)` refuses a mismatched
     * pair, and a fixture that passed the entity separately would be the first thing to work around
     * the protection this suite exists to prove.
     */
    private function obligationContributionFor(LegalObligation $obligation): LegalObligationContribution
    {
        $version = $this->ruleVersionForIsolation();

        return LegalObligationContribution::query()->withoutLegalEntityScope()->create([
            'legal_obligation_id' => $obligation->id,
            'legal_entity_id' => $obligation->legal_entity_id,
            'legal_rule_id' => $version->legal_rule_id,
            'legal_rule_version_id' => $version->id,
            'activity_code' => 'trading',
            'applicability' => 'unknown',
            'determined_at' => now(),
        ]);
    }

    /**
     * One approved exemption standing against that obligation — §15's R15.11.
     *
     * Partial, so the fixture does not have to satisfy
     * `legal_obligations_exempt_rests_on_an_exception` by also moving the obligation's
     * applicability. This suite is about scope, not about what an exemption does.
     */
    private function obligationExceptionFor(LegalObligation $obligation): LegalObligationException
    {
        $version = $this->ruleVersionForIsolation();

        return LegalObligationException::query()->withoutLegalEntityScope()->create([
            'legal_obligation_id' => $obligation->id,
            'legal_entity_id' => $obligation->legal_entity_id,
            'legal_rule_id' => $version->legal_rule_id,
            'legal_rule_version_id' => $version->id,
            'scope' => 'Written by the isolation fixture',
            'is_full' => false,
            'effective_from' => '2026-01-01',
            'activity_code' => 'trading',
            'determined_at' => now(),
        ]);
    }

    /** What was once answered about that obligation, and everything the answer rested on. */
    private function obligationEvaluationFor(LegalObligation $obligation): LegalObligationEvaluation
    {
        return LegalObligationEvaluation::query()->withoutLegalEntityScope()->create([
            'legal_obligation_id' => $obligation->id,
            'legal_entity_id' => $obligation->legal_entity_id,
            'sequence' => 1,
            'evaluated_at' => now(),
            'judged_on' => '2026-12-20',
            'cause' => LegalObligationEvaluation::FIRST,
            'applicability' => 'unknown',
            'computed_status' => LegalObligation::UNKNOWN,
            'compliance_status' => LegalObligation::UNKNOWN,
            'status_because' => 'nobody_could_tell_whether_it_applies',
            'period_key' => $obligation->period_key,
            'basis' => [],
            'basis_digest' => str_repeat('a', 64),
        ]);
    }

    /**
     * A rule that was written anew and the change in a text behind it. The law is everybody's, so it
     * is there once, whoever it concerns.
     *
     * @return array{0: LegalRuleVersion, 1: LegalSourceChange}
     */
    private function changedLawForIsolation(LegalRuleVersion $was): array
    {
        $source = LegalSource::query()->firstWhere('name', 'Isolation source');

        if ($source !== null) {
            return [
                LegalRuleVersion::query()->where('version_label', 'iso-later')->sole(),
                LegalSourceChange::query()->where('legal_source_id', $source->id)->sole(),
            ];
        }

        $now = $was->replicate();
        $now->forceFill(['version_label' => 'iso-later'])->save();

        $source = LegalSource::query()->create([
            'country_code' => 'KW', 'kind' => 'tax_authority', 'name' => 'Isolation source', 'original_language' => 'en',
            'url' => 'https://tax.example.gov/isolation', 'trust_tier' => 'official',
        ]);
        $texts = array_map(static fn (string $body): LegalSourceText => LegalSourceText::query()->create([
            'legal_source_id' => $source->id, 'came_from' => LegalSourceText::TYPED, 'obtained_at' => now(), 'bytes' => strlen($body),
            'file_digest' => hash('sha256', $body), 'state' => LegalSourceText::READ, 'body' => $body,
            'body_digest' => hash('sha256', $body), 'normalised_digest' => hash('sha256', $body), 'created_at' => now(),
        ]), ['before', 'after']);

        return [$now, LegalSourceChange::query()->create([
            'legal_source_id' => $source->id, 'detected_at' => now(), 'found_by' => LegalSourceChange::BY_TYPING,
            'before_text_id' => $texts[0]->id, 'after_text_id' => $texts[1]->id, 'after_digest' => $texts[1]->normalised_digest,
            'comparison' => ['unit' => 'lines', 'passages' => []],
        ])];
    }

    /** A changed text that concerns the entity, a pass over what it owes, and a question about it. */
    private function monitoringFor(LegalObligation $obligation): void
    {
        $was = $this->ruleVersionForIsolation();
        [$now, $change] = $this->changedLawForIsolation($was);
        $entity = ['legal_entity_id' => $obligation->legal_entity_id];

        LegalChangeImpact::query()->withoutLegalEntityScope()->create($entity + [
            'legal_source_change_id' => $change->id, 'reasons' => [['code' => LegalChangeImpact::IN_THE_JURISDICTION]],
            'activities' => [], 'rule_version_ids' => [], 'assessed_at' => now(),
        ]);
        $run = LegalMonitoringRun::query()->withoutLegalEntityScope()->create($entity + [
            'subject' => LegalMonitoringRun::RE_EVALUATION, 'slot' => 'day:2026-12-20', 'cause' => LegalMonitoringRun::BY_SCHEDULE,
            'state' => LegalMonitoringRun::RUNNING, 'started_at' => now(),
        ]);
        LegalMonitoringFinding::query()->withoutLegalEntityScope()->create($entity + [
            'legal_monitoring_run_id' => $run->id, 'subject' => 'obligations', 'code' => 'isolation', 'how_many' => 1,
        ]);
        $somebody = $this->userWith([]);
        LegalStandingTask::query()->withoutLegalEntityScope()->create($entity + [
            'title' => 'Isolation fixture', 'cadence' => 'daily', 'hour' => 8, 'owner_id' => $somebody->id, 'assigned_to' => $somebody->id,
        ]);
        LegalRestatement::query()->withoutLegalEntityScope()->create($entity + [
            'subject_type' => LegalRestatement::OBLIGATION, 'subject_id' => $obligation->id,
            'was_under_version_id' => $was->id, 'now_under_version_id' => $now->id, 'noticed_at' => now(),
        ]);
    }

    private function obligationOverrideFor(LegalObligation $obligation): LegalObligationOverride
    {
        return LegalObligationOverride::query()->withoutLegalEntityScope()->create([
            'legal_obligation_id' => $obligation->id,
            'legal_entity_id' => $obligation->legal_entity_id,
            'overridden_from' => LegalObligation::UNKNOWN,
            'status' => LegalObligation::UNDER_REVIEW,
            'override_reason' => 'Written by the isolation fixture.',
            'permission_held' => 'legal.manage_obligations',
        ]);
    }

    private function obligationEscalationFor(LegalObligation $obligation): LegalObligationEscalation
    {
        return LegalObligationEscalation::query()->withoutLegalEntityScope()->create([
            'legal_obligation_id' => $obligation->id,
            'legal_entity_id' => $obligation->legal_entity_id,
            'raised_at' => now(),
            'reason' => 'Written by the isolation fixture.',
        ]);
    }

    /**
     * One tax provision under that entity — R10.18's estimate, scoped like everything else here.
     *
     * Written as a proposal: the lifecycle is not what this test is about, and a proposal is as
     * scoped as an approved one. If the entity scope leaked, it would leak a figure this business
     * asserted about its own unsettled tax, which is among the more private rows in the schema.
     */
    private function provisionFor(LegalEntity $entity): LegalTaxProvision
    {
        return LegalTaxProvision::query()->withoutLegalEntityScope()->create([
            ...$this->taxEntryFor($entity, 'vat'),
            'amount' => '1000.000000',
            'basis' => 'Written by the isolation fixture.',
            'basis_ar' => 'كتبه تثبيت العزل التجريبي.',
        ]);
    }

    /** One credit claimed against that entity's tax — R10.16's register. */
    private function taxCreditFor(LegalEntity $entity): LegalTaxCredit
    {
        return LegalTaxCredit::query()->withoutLegalEntityScope()->create([
            ...$this->taxEntryFor($entity, 'vat'),
            'amount' => '1000.000000',
            'eligibility' => LegalTaxCredit::UNCERTAIN,
            'eligibility_basis' => 'Written by the isolation fixture.',
            'eligibility_basis_ar' => 'كتبه تثبيت العزل التجريبي.',
        ]);
    }

    /** A payment to an authority, a penalty from one, and a claim against one with its first step. */
    private function taxSettlementsFor(LegalEntity $entity): void
    {
        $of = [
            'legal_entity_id' => $entity->id,
            // Its own books where it has some: this register is kept from another company's staff too.
            'company_id' => LegalEntityCompany::query()->withoutLegalEntityScope()->where('legal_entity_id', $entity->id)->value('company_id')
                ?? Company::query()->withoutGlobalScopes()->value('id'),
            'jurisdiction_id' => $this->jurisdictionForIsolation()->id,
            'tax_domain' => 'vat', 'period_from' => '2026-01-01', 'period_to' => '2026-03-31',
            'amount' => '10', 'currency_code' => 'KWD', 'recorded_at' => now(),
        ];

        LegalTaxPayment::query()->create([...$of, 'paid_on' => '2026-04-20', 'reference' => 'FIX-'.$entity->id]);
        LegalTaxLiabilityEvent::query()->create([
            ...$of, 'kind' => LegalTaxLiabilityEvent::PENALTY, 'state' => LegalTaxLiabilityEvent::STANDS,
            'happened_on' => '2026-05-02', 'reason' => 'Charged for paying late, in this fixture.',
        ]);
        LegalTaxBookEntry::query()->create([
            ...array_diff_key($of, ['amount' => 0, 'currency_code' => 0]),
            'odoo_connection_id' => Company::query()->withoutGlobalScopes()->whereKey($of['company_id'])->value('odoo_connection_id'),
            'move_odoo_id' => 900 + $entity->id, 'number' => 'FIX/'.$entity->id,
        ]);
        $claim = LegalTaxRefundClaim::query()->create([...$of, 'basis' => 'Paid twice, in this fixture.']);
        LegalTaxRefundStep::query()->create([
            'claim_id' => $claim->id, 'legal_entity_id' => $entity->id, 'company_id' => $of['company_id'],
            'state' => LegalTaxRefundStep::PREPARED, 'happened_on' => '2026-04-21', 'recorded_at' => now(),
        ]);
    }

    /** A cost put back onto the profit in one of its books. */
    private function taxAdjustmentFor(LegalEntity $entity): LegalTaxAdjustment
    {
        return LegalTaxAdjustment::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'company_id' => Company::query()->withoutGlobalScopes()->value('id'),
            'jurisdiction_id' => $this->jurisdictionForIsolation()->id,
            'tax_type' => 'corporate_income',
            'period_from' => '2026-01-01',
            'period_to' => '2026-12-31',
            'direction' => LegalTaxAdjustment::ADDED_BACK,
            'name' => 'Isolation fixture',
            'currency_code' => 'KWD',
            'basis' => 'Written by the isolation fixture.',
            'recorded_at' => now(),
        ]);
    }

    /** What was earned in one of the places it is in. */
    private function taxPlaceFigureFor(LegalEntity $entity): LegalTaxPlaceFigure
    {
        return LegalTaxPlaceFigure::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'company_id' => Company::query()->withoutGlobalScopes()->value('id'),
            'jurisdiction_id' => $this->jurisdictionForIsolation()->id,
            'period_from' => '2026-01-01',
            'period_to' => '2026-12-31',
            'measure' => 'profit',
            'here' => '100.000000',
            'currency_code' => 'KWD',
            'basis' => 'Written by the isolation fixture.',
            'recorded_at' => now(),
        ]);
    }

    /** What that entity's taxable result came to for one period — R10.17's recorded half. */
    private function taxPeriodResultFor(LegalEntity $entity): LegalTaxPeriodResult
    {
        return LegalTaxPeriodResult::query()->withoutLegalEntityScope()->create([
            ...$this->taxEntryFor($entity, 'corporate_income'),
            'result' => '-1000.000000',
            'basis' => 'Written by the isolation fixture.',
            'basis_ar' => 'كتبه تثبيت العزل التجريبي.',
        ]);
    }

    /**
     * What a row on any of §10's three tax registers has in common with the others.
     *
     * @return array<string, mixed>
     */
    private function taxEntryFor(LegalEntity $entity, string $tax): array
    {
        return [
            'legal_entity_id' => $entity->id,
            'jurisdiction_id' => $this->jurisdictionForIsolation()->id,
            'tax_type' => $tax,
            'period_from' => '2026-01-01',
            'period_to' => '2026-12-31',
            'currency_code' => 'KWD',
            'status' => LegalTaxProvision::PROPOSED,
            'content_digest' => hash('sha256', 'the isolation fixture'),
            'proposed_by' => $this->linkVerifier()->id,
            'proposed_at' => now(),
        ];
    }

    /**
     * One §11 audit sweep: a run, a period, a finding and a remediation request.
     *
     * Written directly rather than through `HistoricalAudit`, because the engine's own reads go
     * through this very scope — a fixture that ran a sweep would need a reader who reaches the
     * entity, which is the thing under test. The four rows are what a settled period looks like,
     * and the finding deliberately carries both a period and an `affected_periods` list so the row
     * exercises the nullable-period foreign key from its non-null side.
     */
    private function auditSweepFor(LegalEntity $entity): LegalAuditFinding
    {
        /** @var LegalAuditRun $run */
        $run = LegalAuditRun::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'scope_from' => '2026-01-01',
            'scope_to' => '2026-12-31',
            'requested_to' => '2026-12-31',
            'period_frequency' => AuditPeriod::YEAR,
            'company_ids' => [],
            'currency_code' => 'KWD',
            'state' => LegalAuditRun::COMPLETE,
            'periods_total' => 1,
            'periods_examined' => 1,
            'opened_at' => now(),
            'finished_at' => now(),
        ]);

        /** @var LegalAuditPeriod $period */
        $period = LegalAuditPeriod::query()->withoutLegalEntityScope()->create([
            'legal_audit_run_id' => $run->id,
            'legal_entity_id' => $entity->id,
            'period_key' => '2026',
            'period_start' => '2026-01-01',
            'period_end' => '2026-12-31',
            'state' => LegalAuditPeriod::EXAMINED,
            'rule_version_ids' => [],
            'rules_resolved_on' => '2026-01-01',
            'findings_count' => 1,
            'settled_at' => now(),
        ]);

        /** @var LegalAuditFinding $finding */
        $finding = LegalAuditFinding::query()->withoutLegalEntityScope()->create([
            'legal_audit_run_id' => $run->id,
            'legal_entity_id' => $entity->id,
            'legal_audit_period_id' => $period->id,
            'finding_type' => FindingType::SALES_WITHOUT_A_DECIDED_RATE,
            'scope' => ['legal_entity_id' => (int) $entity->id],
            'evidence' => [],
            'methodology' => 'Written by the isolation fixture.',
            'methodology_ar' => 'كتبه تثبيت العزل التجريبي.',
            'confidence' => FindingConfidence::INCOMPLETE_EVIDENCE,
            'affected_periods' => ['2026'],
            'remediation' => 'Written by the isolation fixture.',
            'remediation_ar' => 'كتبه تثبيت العزل التجريبي.',
            'figures' => [],
            'rule_version_ids' => [],
            'recorded_at' => now(),
        ]);

        LegalAuditRemediationRequest::query()->withoutLegalEntityScope()->create([
            'legal_audit_finding_id' => $finding->id,
            'legal_entity_id' => $entity->id,
            'note' => 'Written by the isolation fixture.',
            'state' => LegalAuditRemediationRequest::REQUESTED,
            'requested_at' => now(),
        ]);

        return $finding;
    }

    /**
     * One legal risk on that entity — §21's register.
     *
     * `possible` and with no penalty, so the fixture satisfies every CHECK without claiming a
     * finding nobody made. This suite is about scope, not about what a risk may say.
     */
    private function riskFor(LegalEntity $entity): LegalRisk
    {
        return LegalRisk::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'jurisdiction_id' => $this->jurisdictionForIsolation()->id,
            'title' => 'Written by the isolation fixture',
            'title_ar' => 'كتبه تثبيت العزل التجريبي',
            'description' => 'Written by the isolation fixture.',
            'description_ar' => 'كتبه تثبيت العزل التجريبي.',
            'severity' => RiskVocabulary::LOW,
            'likelihood' => RiskVocabulary::RARE,
            'provenance' => 'observed',
            'detected_on' => '2026-01-01',
            'recorded_at' => now(),
        ]);
    }

    /**
     * One product compliance file of this entity's, and one document held against it — §16.
     *
     * The mirrored product deliberately carries a NULL `company_id`: that is how Odoo leaves a
     * product shared between the companies of one account, and a profile that inherited the
     * product's scope rather than carrying its own would be visible to every reader of that
     * account. So two entities of one account keep their files about the same products here.
     * `ProductComplianceProfile` is the first model in this codebase carrying both
     * `LegalEntityScoped` and `CompanyScoped`, so writing one here needs both opt-outs.
     */
    private function productComplianceFileFor(LegalEntity $entity, Company $company): ProductComplianceProfile
    {
        $sequence = 1 + ProductComplianceProfile::query()->withoutLegalEntityScope()->withoutCompanyScope()->where('legal_entity_id', $entity->id)->count();

        $jurisdiction = Jurisdiction::query()->firstOrCreate(
            ['code' => 'KW'],
            [
                'level' => 'country',
                'country_code' => 'KW',
                'name' => 'Kuwait',
                'name_ar' => 'الكويت',
                'coverage_status' => 'active',
            ],
        );

        $mirrored = Product::query()->withoutCompanyScope()->firstOrCreate([
            'odoo_connection_id' => $company->odoo_connection_id,
            'odoo_id' => 9000 + $sequence,
        ], [
            'name' => 'Isolation fixture product '.$sequence,
            'active' => true,
        ]);

        $profile = ProductComplianceProfile::query()
            ->withoutLegalEntityScope()
            ->withoutCompanyScope()
            ->create([
                'legal_entity_id' => $entity->id,
                'company_id' => $company->id,
                'product_id' => $mirrored->id,
                'jurisdiction_id' => $jurisdiction->id,
                'role' => 'importer',
                'research_state' => 'not_researched',
            ]);

        ProductComplianceRecord::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'product_compliance_profile_id' => $profile->id,
            'kind' => 'market_registration',
            'status' => 'not_submitted',
            'recorded_at' => now(),
        ]);

        $this->restOfTheProductFileFor($profile);
        $this->businessAcrossBordersFor($profile);

        return $profile;
    }

    /** One row of everything recorded about business abroad and with related parties. */
    private function businessAcrossBordersFor(ProductComplianceProfile $profile): void
    {
        $entity = ['legal_entity_id' => (int) $profile->legal_entity_id];
        $said = $entity + ['provenance' => LegalFactKey::ASSERTED, 'effective_from' => '2026-01-01', 'recorded_at' => now()];
        $write = static fn (string $model, array $values) => $model::query()->withoutGlobalScopes()->create($values);

        $write(SupplyClassification::class, $said + ['product_id' => $profile->product_id, 'kind' => 'goods', 'basis' => 'A fixture reading']);
        $write(CrossBorderFact::class, $said + ['transaction_class' => 'A fixture class']);
        $write(CrossBorderPresence::class, $said + ['jurisdiction_id' => $profile->jurisdiction_id, 'kind' => 'office']);
        // An entity has one answer standing for a country, however many products it sells there.
        CrossBorderDetermination::query()->withoutGlobalScopes()->firstOrCreate($entity + [
            'question' => 'permanent_establishment', 'subject_type' => 'country', 'subject_id' => $profile->jurisdiction_id,
        ], [
            'jurisdiction_id' => $profile->jurisdiction_id, 'status' => 'undetermined', 'result' => ['reasons' => []], 'case_put' => ['asked' => []],
            'rule_version_ids' => [], 'as_of' => '2026-01-01', 'engine_version' => '1', 'fingerprint' => str_repeat('0', 64),
            'reviewer_permission' => 'legal.manage_obligations', 'determined_at' => now(),
        ]);

        $party = $write(RelatedParty::class, $said + ['name' => 'A fixture affiliate', 'basis' => 'common_ownership']);
        $write(RelatedPartyFact::class, $said + ['related_party_id' => $party->id, 'kind' => 'tax_residency', 'country_code' => 'KW']);

        $terms = $entity + ['currency_code' => 'KWD', 'effective_from' => '2026-01-01', 'our_side' => 'provider', 'title' => 'A fixture arrangement'];
        $shared = $write(IntercompanyArrangement::class, $terms + ['kind' => 'shared_expense', 'allocation_basis' => 'headcount']);
        $entry = $write(IntercompanyArrangementEntry::class, $entity + [
            'intercompany_arrangement_id' => $shared->id, 'kind' => 'pooled_cost', 'entry_on' => '2026-01-31', 'amount' => '1',
        ]);
        $write(IntercompanyAllocationShare::class, $entity + ['intercompany_arrangement_entry_id' => $entry->id, 'quantity' => '1']);
        $write(IntercompanyArrangementEvidence::class, $entity + [
            'intercompany_arrangement_id' => $shared->id, 'purpose' => 'contract', 'side' => 'ours',
            'legal_document_id' => $this->documentFor(LegalEntity::query()->withoutLegalEntityScope()->findOrFail($profile->legal_entity_id))->id,
        ]);
        $write(TransferPricingWorkpaper::class, $entity + [
            'related_party_id' => $party->id, 'category' => 'services', 'period_from' => '2026-01-01', 'period_to' => '2026-12-31',
            'tested_transactions' => [], 'rule_version_ids' => [],
        ]);

        // A relationship is between two entities and is kept under the one with the lower id, so
        // each fixture entity is given a neighbour above it.
        $neighbour = LegalEntity::query()->withoutGlobalScopes()->create(['name' => 'A fixture neighbour '.$profile->id, 'country_code' => 'KW']);
        $relationship = $write(IntercompanyRelationship::class, $entity + [
            'counterparty_legal_entity_id' => $neighbour->id, 'state' => 'requested', 'purpose' => 'A fixture purpose',
        ]);
        $company = Company::query()->findOrFail($profile->company_id);
        $payment = static fn (): int => (int) DB::table('payments')->insertGetId([
            'odoo_connection_id' => $company->odoo_connection_id, 'odoo_id' => random_int(5_000_000, 9_000_000),
            'company_id' => $company->id, 'name' => 'A fixture payment', 'payment_type' => 'outbound', 'partner_type' => 'supplier',
            'state' => 'paid', 'date' => '2026-01-31', 'amount' => '1', 'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $write(IntercompanyLink::class, $entity + [
            'intercompany_relationship_id' => $relationship->id, 'payment_id' => $payment(), 'counterparty_payment_id' => $payment(),
        ]);
    }

    /** One row of everything else a product's file can hold, so that each is proved to fail closed. */
    private function restOfTheProductFileFor(ProductComplianceProfile $profile): void
    {
        $entity = ['legal_entity_id' => (int) $profile->legal_entity_id];
        $owned = $entity + ['company_id' => (int) $profile->company_id];
        $ofTheProduct = $owned + ['product_id' => (int) $profile->product_id];
        $ofTheFile = $entity + ['product_compliance_profile_id' => (int) $profile->id];

        $write = static fn (string $model, array $values) => $model::query()->withoutGlobalScopes()->create($values);

        $party = $write(ProductParty::class, $owned + ['name' => 'Isolation fixture maker '.$profile->id, 'country_code' => 'KW']);
        $site = $write(ProductSite::class, $owned + ['product_party_id' => $party->id, 'name' => 'Isolation fixture plant']);
        $write(ProductMarketParty::class, $ofTheFile + ['product_party_id' => $party->id, 'product_site_id' => $site->id, 'role' => 'manufacturer']);

        $certificate = $write(ProductSiteCertificate::class, $owned + [
            'product_site_id' => $site->id, 'kind' => 'good_manufacturing_practice',
            'standard_reference' => 'FIXTURE-STANDARD-1', 'number' => 'FX-1', 'issued_by' => 'A fixture body',
        ]);
        $write(ProductSiteCertificateCoverage::class, $ofTheFile + [
            'product_site_certificate_id' => $certificate->id, 'recorded_at' => now(),
        ]);

        $write(ProductClassification::class, $ofTheFile + [
            'scheme' => 'fixture scheme', 'code' => 'F-1', 'legal_source_version_id' => $this->textForIsolation()->id,
        ]);

        $formulation = $write(ProductFormulation::class, $ofTheProduct + ['version' => 1]);
        $write(ProductFormulationIngredient::class, $entity + [
            'product_formulation_id' => $formulation->id, 'position' => 1, 'name' => 'Fixture ingredient',
        ]);
        $write(ProductLabel::class, $ofTheFile + ['version' => 1, 'language' => 'en', 'elements' => []]);

        $claim = $write(ProductClaim::class, $ofTheProduct + ['text' => 'A fixture claim']);
        $write(ProductClaimVerdict::class, $ofTheFile + ['product_claim_id' => $claim->id]);
        $write(ProductSafetyDocument::class, $ofTheFile + [
            'kind' => 'safety_assessment', 'title' => 'A fixture assessment',
            'reviewed_by' => 'A fixture assessor', 'reviewed_on' => '2026-01-01',
        ]);
        $write(ProductImportRestriction::class, $ofTheFile + [
            'kind' => 'prohibited', 'summary' => 'A fixture restriction', 'effective_from' => '2026-01-01',
            'legal_rule_version_id' => $this->ruleVersionForIsolation()->id,
        ]);

        $event = $write(ProductAdverseEvent::class, $ofTheProduct + [
            'reference' => 'AE-FIXTURE-'.$profile->id, 'reported_on' => '2026-01-01', 'source' => 'consumer',
            'severity' => 'not_known', 'state' => 'recorded',
        ]);
        $write(ProductAdverseEventChange::class, $entity + [
            'product_adverse_event_id' => (int) $event->id, 'changes' => ['severity' => ['from' => 'serious', 'to' => 'not_known']],
            'reason' => 'A fixture reason', 'recorded_at' => now(),
        ]);
        $recall = $write(ProductRecall::class, $ofTheProduct + [
            'reference' => 'RC-FIXTURE-'.$profile->id, 'kind' => 'recall', 'title' => 'A fixture recall',
            'reason' => 'A fixture reason', 'state' => 'open', 'product_adverse_event_id' => $event->id, 'opened_at' => now(),
        ]);
        $ofTheRecall = $entity + ['product_recall_id' => (int) $recall->id];

        $write(ProductRecallMarket::class, $ofTheRecall + ['jurisdiction_id' => $profile->jurisdiction_id]);
        $write(ProductRecallBatch::class, $ofTheRecall + ['batch' => 'FIXTURE-1']);
        $write(ProductRecallEvent::class, $ofTheRecall + ['action' => 'opened', 'note' => 'A fixture note', 'occurred_at' => now()]);
        $write(ProductRecallText::class, $ofTheRecall + ['audience' => 'customers', 'language' => 'en', 'body' => 'A fixture draft']);
    }

    private function caseFor(LegalEntity $entity): LegalCase
    {
        return LegalCase::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'jurisdiction_id' => $this->jurisdictionForIsolation()->id,
            'type' => CaseVocabulary::DISPUTE,
            'forum' => CaseVocabulary::BETWEEN_THE_PARTIES,
            'posture' => CaseVocabulary::BROUGHT_AGAINST_US,
            'title' => 'Written by the isolation fixture',
            'title_ar' => 'كتبه تثبيت العزل التجريبي',
            'description' => 'Written by the isolation fixture.',
            'description_ar' => 'كتبه تثبيت العزل التجريبي.',
            'recorded_at' => now(),
        ]);
    }

    /** What that case concerns. The entity is copied from the case, as every child here copies its parent's. */
    private function caseRiskFor(LegalCase $case, LegalRisk $risk): LegalCaseRisk
    {
        return LegalCaseRisk::query()->withoutLegalEntityScope()->firstOrCreate([
            'legal_entity_id' => $case->legal_entity_id,
            'legal_case_id' => $case->id,
            'legal_risk_id' => $risk->id,
            'link' => CaseVocabulary::CONTESTS_PENALTY,
        ], ['recorded_at' => now()]);
    }

    /** What was corrected on each of them, and why. */
    private function correctionsFor(LegalCase $case, LegalRisk $risk): void
    {
        $why = ['reason' => 'Written by the isolation fixture', 'recorded_at' => now()];

        LegalRiskChange::query()->withoutLegalEntityScope()->create($why + [
            'legal_risk_id' => $risk->id, 'legal_entity_id' => $risk->legal_entity_id, 'changes' => ['likelihood' => ['from' => 'likely', 'to' => 'rare']],
        ]);
        LegalCaseChange::query()->withoutLegalEntityScope()->create($why + [
            'legal_case_id' => $case->id, 'legal_entity_id' => $case->legal_entity_id, 'kind' => LegalCaseChange::CORRECTED,
            'changes' => ['action_deadline' => ['from' => null, 'to' => '2026-12-01']],
        ]);
    }

    /** What an authority decided about the fine of that risk. */
    private function fineFor(LegalRisk $risk): LegalRiskFine
    {
        return LegalRiskFine::query()->withoutLegalEntityScope()->create([
            'legal_risk_id' => $risk->id, 'legal_entity_id' => $risk->legal_entity_id, 'amount' => '10', 'currency' => 'AED',
            'decided_on' => '2026-05-02', 'due_on' => '2026-06-20', 'reason' => 'Written by the isolation fixture', 'paper' => 'Notice '.$risk->id,
            'was' => (object) [], 'state' => LegalRiskFine::STANDS, 'recorded_at' => now(),
        ]);
    }

    /** The first thing that happened to that letter. */
    private function correspondenceEventFor(LegalCorrespondence $thread): LegalCorrespondenceEvent
    {
        return LegalCorrespondenceEvent::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $thread->legal_entity_id,
            'legal_correspondence_id' => $thread->id,
            'to_state' => CorrespondenceVocabulary::RECEIVED,
            'acted_at' => now(),
            'proof_reference' => 'ISO-'.$thread->id,
            'proof_party' => 'Written by the isolation fixture',
            'proof_received_on' => '2026-12-01',
        ]);
    }

    /**
     * One piece of evidence under that risk.
     *
     * The entity is copied from the risk, for the reason the obligation's evidence copies it: the
     * composite foreign key refuses a mismatched pair, and a fixture passing it separately would
     * be the first thing to work around the protection this suite exists to prove.
     */
    private function riskEvidenceFor(LegalRisk $risk): LegalRiskEvidence
    {
        return LegalRiskEvidence::query()->withoutLegalEntityScope()->create([
            'legal_risk_id' => $risk->id,
            'legal_entity_id' => $risk->legal_entity_id,
            'kind' => LegalRiskEvidence::DOCUMENT,
            'reference' => 'ISO-RISK-'.$risk->id,
            'provenance' => 'the isolation fixture',
            'recorded_at' => now(),
        ]);
    }

    /** One penalty worked out for the risk that evidence belongs to. */
    private function penaltyEstimateFor(LegalRiskEvidence $evidence): LegalPenaltyEstimate
    {
        return LegalPenaltyEstimate::query()->withoutLegalEntityScope()->create([
            'legal_risk_id' => $evidence->legal_risk_id,
            'legal_entity_id' => $evidence->legal_entity_id,
            'legal_rule_version_id' => $this->ruleVersionForIsolation()->id,
            'governed_on' => '2026-01-01',
            'low' => '1.000000',
            'high' => '1.000000',
            'currency' => 'AED',
            'working' => [],
            'method_version' => 'iso',
            'recorded_at' => now(),
        ]);
    }

    /**
     * One sanctions-screening run under that entity — §24's R24.10.
     *
     * Deliberately a run that searched a real, dated list: a blocked run is the easy case, and what
     * this suite has to prove is that a *completed* screening — the one that carries a count and a
     * potential match under it — is still invisible to a reader who holds another entity.
     */
    private function screeningRunFor(LegalEntity $entity): SanctionsScreeningRun
    {
        /** @var SanctionsListVersion $list */
        $list = SanctionsListVersion::query()->firstOrCreate(
            ['source_key' => 'sanctions_lists', 'list_key' => 'isolation', 'content_digest' => hash('sha256', 'isolation')],
            [
                'publisher' => 'Written by the isolation fixture',
                'publisher_ar' => 'كتبه تثبيت العزل التجريبي',
                'published_at' => now()->toDateString(),
                'retrieved_at' => now(),
                'entry_count' => 1,
            ],
        );

        return SanctionsScreeningRun::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'sanctions_list_version_id' => $list->id,
            'subject_kind' => SanctionsVocabulary::SUBJECT_DIRECTOR,
            'subject_label' => 'Written by the isolation fixture',
            'criteria' => ['name' => 'Written by the isolation fixture'],
            'outcome' => SanctionsVocabulary::COMPLETED,
            'potential_matches' => 1,
            'ran_at' => now(),
        ]);
    }

    /**
     * One potential match under that run.
     *
     * The entity is copied from the run, for the reason the risk's evidence copies it: the composite
     * foreign key refuses a mismatched pair.
     */
    private function potentialMatchFor(SanctionsScreeningRun $run): SanctionsPotentialMatch
    {
        return SanctionsPotentialMatch::query()->withoutLegalEntityScope()->create([
            'sanctions_screening_run_id' => $run->id,
            'legal_entity_id' => $run->legal_entity_id,
            'list_entry_reference' => 'ISO-LIST-'.$run->id,
            'list_entry_label' => 'Written by the isolation fixture',
            'matched_on' => ['name'],
            'adjudication' => SanctionsVocabulary::PENDING,
        ]);
    }

    /** One complete internal control under that entity — §24's R24.26. */
    private function controlFor(LegalEntity $entity): ComplianceControl
    {
        return ComplianceControl::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'control_key' => 'isolation.control',
            'title' => 'Written by the isolation fixture',
            'title_ar' => 'كتبه تثبيت العزل التجريبي',
            'objective' => 'Written by the isolation fixture.',
            'objective_ar' => 'كتبه تثبيت العزل التجريبي.',
            'owner_user_id' => $this->userWith([])->id,
            'required_evidence' => ['reviewer_signoff'],
            'test_frequency' => ControlVocabulary::ANNUAL,
            'status' => ControlVocabulary::ACTIVE,
            'recorded_at' => now(),
        ]);
    }

    /** One recorded test of that control, which found it wanting. */
    private function controlTestFor(ComplianceControl $control): ComplianceControlTest
    {
        return ComplianceControlTest::query()->withoutLegalEntityScope()->create([
            'compliance_control_id' => $control->id,
            'legal_entity_id' => $control->legal_entity_id,
            'tested_by' => $this->userWith([])->id,
            'tested_on' => now()->toDateString(),
            'period_start' => now()->subMonth()->toDateString(),
            'period_end' => now()->toDateString(),
            'evidence_examined' => ['sample:ISO-1'],
            'result' => ControlVocabulary::INEFFECTIVE,
            'recorded_at' => now(),
        ]);
    }

    /** The exception that test raised — §24's R24.27. */
    private function controlExceptionFor(ComplianceControlTest $test): ComplianceControlException
    {
        return ComplianceControlException::query()->withoutLegalEntityScope()->create([
            'compliance_control_id' => $test->compliance_control_id,
            'compliance_control_test_id' => $test->id,
            'legal_entity_id' => $test->legal_entity_id,
            'tested_by' => $test->tested_by,
            'severity' => RiskVocabulary::LOW,
            'description' => 'Written by the isolation fixture.',
            'description_ar' => 'كتبه تثبيت العزل التجريبي.',
            'owner_user_id' => $this->userWith([])->id,
            'state' => ControlVocabulary::EXCEPTION_OPEN,
            'recorded_at' => now(),
        ]);
    }

    /** One recorded legal cost under that entity — §4's R4.18 and §24's R24.25. */
    private function legalCostFor(LegalEntity $entity): LegalCost
    {
        return LegalCost::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'category' => LegalCostVocabulary::ADVISOR_FEE,
            'state' => LegalCostVocabulary::INCURRED,
            'amount' => '1.000000',
            'currency' => 'AED',
            'period_start' => now()->subMonth()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'incurred_on' => now()->toDateString(),
            'reference' => 'ISO-COST-'.$entity->id,
            'description' => 'Written by the isolation fixture.',
            'description_ar' => 'كتبه تثبيت العزل التجريبي.',
            'recorded_at' => now(),
        ]);
    }

    /** One row of every compliance table under that entity, each hung from the last. */
    private function complianceFor(LegalEntity $entity): void
    {
        $id = ['legal_entity_id' => $entity->id];
        $country = $this->jurisdictionForIsolation()->id;
        $document = LegalDocument::query()->withoutLegalEntityScope()->where($id)->firstOrFail();

        $record = ComplianceRecord::query()->withoutLegalEntityScope()->create($id + [
            'module_key' => 'privacy', 'kind' => 'processing_activity', 'label' => 'Written by the isolation fixture',
        ]);
        $other = ComplianceRecord::query()->withoutLegalEntityScope()->create($id + [
            'module_key' => 'privacy', 'kind' => 'processing_activity', 'label' => 'Written by the isolation fixture too',
        ]);

        ComplianceRecordAmount::query()->withoutLegalEntityScope()->create($id + [
            'compliance_record_id' => $record->id, 'field_key' => 'cost', 'amount' => '1.000000', 'currency' => 'AED',
        ]);
        ComplianceRecordLink::query()->withoutLegalEntityScope()->create($id + [
            'compliance_record_id' => $record->id, 'relation' => 'isolation', 'linked_record_id' => $other->id,
        ]);
        ComplianceRecordDeadline::query()->withoutLegalEntityScope()->create($id + [
            'compliance_record_id' => $record->id, 'jurisdiction_id' => $country, 'clock_key' => 'isolation',
            'state' => 'undated', 'absent_because' => 'Written by the isolation fixture', 'computed_at' => now(),
        ]);
        ComplianceRecordReading::query()->withoutLegalEntityScope()->create($id + [
            'compliance_record_id' => $record->id, 'legal_document_id' => $document->id, 'about' => 'label',
            'reading_sha256' => str_repeat('0', 64), 'outcome' => ComplianceRecordReading::LEFT, 'decided_at' => now(),
        ]);
        ComplianceNotice::query()->withoutLegalEntityScope()->create($id + [
            'compliance_record_id' => $record->id, 'purpose' => 'authority_notice', 'language' => 'en',
            'recipient' => 'Written by the isolation fixture', 'body' => 'Written by the isolation fixture',
        ]);

        $requirement = ComplianceRequirement::query()->withoutLegalEntityScope()->create($id + [
            'module_key' => 'privacy', 'source_class' => 'guidance', 'title' => 'Written by the isolation fixture',
            'issuer' => 'Written by the isolation fixture', 'is_binding' => false,
        ]);
        ComplianceAssessment::query()->withoutLegalEntityScope()->create($id + [
            'compliance_requirement_id' => $requirement->id, 'outcome' => 'not_met', 'assessed_on' => now()->toDateString(),
            'assessed_by_name' => 'Isolation', 'note' => 'Written by the isolation fixture', 'recorded_at' => now(),
        ]);
        ComplianceEvidence::query()->withoutLegalEntityScope()->create($id + [
            'legal_document_id' => $document->id, 'document_version' => 1, 'linked_at' => now(),
            'compliance_requirement_id' => $requirement->id,
        ]);
        ComplianceRequirementControl::query()->withoutLegalEntityScope()->create($id + [
            'compliance_requirement_id' => $requirement->id,
            'compliance_control_id' => ComplianceControl::query()->withoutLegalEntityScope()->where($id)->firstOrFail()->id,
        ]);

        ComplianceReportDefinition::query()->withoutLegalEntityScope()->create($id + [
            'name' => 'Written by the isolation fixture', 'dataset' => 'registers', 'columns' => ['label'], 'filters' => [],
        ]);

        $workflow = ComplianceWorkflow::query()->withoutLegalEntityScope()->create($id + [
            'module_key' => 'workflow_builder', 'title' => 'Written by the isolation fixture',
        ]);
        ComplianceWorkflowStep::query()->withoutLegalEntityScope()->create($id + [
            'compliance_workflow_id' => $workflow->id, 'position' => 1, 'title' => 'Written by the isolation fixture',
        ]);
        $run = ComplianceWorkflowRun::query()->withoutLegalEntityScope()->create($id + [
            'compliance_workflow_id' => $workflow->id, 'started_on' => now()->toDateString(),
        ]);
        ComplianceWorkflowRunStep::query()->withoutLegalEntityScope()->create($id + [
            'compliance_workflow_run_id' => $run->id, 'position' => 1, 'title' => 'Written by the isolation fixture',
            'due_on' => now()->toDateString(), 'state' => 'current',
        ]);
    }

    /**
     * A rule version for the contribution to cite, built directly.
     *
     * Not through `LegalRuleRegistry`: a reviewed version costs an approval, an accepted source text
     * and a curator, and this suite is about scope rather than about the registry's own rules. The
     * contribution only needs a row to point at, and `draft` is the honest status for one nobody
     * reviewed.
     */
    /** A text of nobody's, for whatever names the one it was read in. */
    private function textForIsolation(): LegalSourceVersion
    {
        $source = LegalSource::query()->firstOrCreate(
            ['url' => 'https://tax.example.gov/isolation'],
            ['country_code' => 'AE', 'kind' => 'tax_authority', 'name' => 'Isolation', 'original_language' => 'ar', 'trust_tier' => 'official'],
        );

        return LegalSourceVersion::query()->firstOrCreate(['legal_source_id' => $source->id, 'version_label' => 'iso'], [
            'status' => LegalSourceVersion::PENDING_REVIEW, 'original_language' => 'ar', 'recorded_at' => now(),
            'content_digest' => hash('sha256', 'iso'), 'normalised_digest' => hash('sha256', 'iso'), 'original_text' => 'iso',
        ]);
    }

    private function ruleVersionForIsolation(): LegalRuleVersion
    {
        /** @var CountryPack $pack */
        $pack = CountryPack::query()->firstOrCreate(
            ['jurisdiction_id' => $this->jurisdictionForIsolation()->id, 'code' => 'AE.iso'],
            ['topic' => 'value_added_tax', 'title' => 'Isolation', 'title_ar' => 'العزل'],
        );

        /** @var CountryPackVersion $packVersion */
        $packVersion = CountryPackVersion::query()->firstOrCreate(
            ['country_pack_id' => $pack->id, 'version_label' => 'iso'],
            ['status' => CountryPackVersion::DRAFT, 'effective_from' => '2026-01-01', 'recorded_at' => now()],
        );

        /** @var LegalRule $rule */
        $rule = LegalRule::query()->firstOrCreate(
            ['country_pack_id' => $pack->id, 'key' => 'iso.rule'],
            ['kind' => RuleOutcome::FILING_REQUIREMENT, 'title' => 'Isolation', 'title_ar' => 'العزل'],
        );

        /** @var LegalRuleVersion $version */
        $version = LegalRuleVersion::query()->firstOrCreate(
            ['legal_rule_id' => $rule->id, 'version_label' => 'iso'],
            [
                'country_pack_version_id' => $packVersion->id,
                'status' => LegalRuleVersion::DRAFT,
                'expression' => ['always' => true],
                'expression_digest' => hash('sha256', 'iso'),
                'inputs' => [],
                'outcome' => ['form' => 'ISO', 'frequency' => 'quarter'],
                'effective_from' => '2026-01-01',
                'recorded_at' => now(),
            ],
        );

        return $version;
    }

    /** A filing somebody handed in, with the document they handed in and the record of it. */
    private function filingFor(LegalObligation $obligation, Company $company): LegalFiling
    {
        $authority = LegalAuthority::query()->firstOrCreate(
            ['jurisdiction_id' => $obligation->jurisdiction_id, 'code' => 'ISO'],
            ['kind' => 'tax', 'name' => 'Isolation fixture authority', 'name_ar' => 'جهة تثبيت العزل'],
        );
        $of = ['legal_entity_id' => $obligation->legal_entity_id, 'company_id' => $company->id];

        $filing = LegalFiling::query()->withoutLegalEntityScope()->withoutCompanyScope()->create([
            ...$of,
            'jurisdiction_id' => $obligation->jurisdiction_id,
            'authority_id' => $authority->id,
            'legal_obligation_id' => $obligation->id,
            'period_from' => '2026-10-01',
            'period_to' => '2026-12-31',
            'status' => LegalFiling::SUBMITTED,
            'version' => 1,
            'answers' => [],
        ]);

        $lines = DB::table('calculation_artifacts')->insertGetId([
            'company_id' => $company->id, 'kind' => 'filing', 'subject' => 'filing:'.$filing->id,
            'artifact_key' => str_repeat('a', 64), 'metric_ids' => '[]', 'scope_fingerprint' => str_repeat('b', 64),
            'engine_version' => 'fixture', 'rule_pack_versions' => '[]', 'payload' => '{}', 'payload_digest' => str_repeat('c', 64),
            'inputs' => '{}', 'record_references' => '[]', 'created_at' => now(),
        ]);
        $file = DB::table('report_exports')->insertGetId([
            'user_id' => User::factory()->create()->id, 'report_key' => 'package:filing', 'format' => 'csv', 'filters' => '{}',
            'status' => 'completed', 'download_token' => 'isolation-'.$filing->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $document = LegalFilingArtifact::query()->withoutLegalEntityScope()->withoutCompanyScope()->create([
            ...$of, 'legal_filing_id' => $filing->id, 'report_export_id' => $file, 'kind' => LegalFilingArtifact::STATEMENT,
            'format' => 'csv', 'language' => 'en', 'calculation_artifact_id' => $lines, 'figures_digest' => str_repeat('d', 64),
            'content_sha256' => str_repeat('e', 64), 'made_from' => [],
            'validation' => ['outcome' => 'complete', 'validator' => 'fixture', 'validator_version' => '1', 'findings' => []],
        ]);
        LegalFilingSubmission::query()->withoutLegalEntityScope()->withoutCompanyScope()->create([
            ...$of, 'legal_filing_id' => $filing->id, 'artifact_id' => $document->id,
            'channel' => LegalFilingSubmission::MANUAL, 'submitted_at' => now(), 'submission_reference' => 'ISO-REF',
        ]);

        return $filing;
    }

    /** The one jurisdiction these fixtures hang obligations from. */
    private function jurisdictionForIsolation(): Jurisdiction
    {
        /** @var Jurisdiction $jurisdiction */
        $jurisdiction = Jurisdiction::query()->firstOrCreate(
            ['code' => 'AE'],
            [
                'level' => 'country',
                'country_code' => 'AE',
                'name' => 'United Arab Emirates',
                'name_ar' => 'الإمارات العربية المتحدة',
                'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
            ],
        );

        return $jurisdiction;
    }

    /** @param  class-string  $model */
    private function unscopedCount(string $model): int
    {
        $query = $model::query()->withoutLegalEntityScope();

        /*
         * §16's product compliance file is the first model carrying `CompanyScoped` as well, so
         * dropping one scope leaves the other filtering and the count reads zero for rows the
         * fixture certainly wrote. Asked of the model rather than listed by name, so the next
         * doubly scoped model needs no edit here.
         */
        if (in_array(CompanyScoped::class, class_uses_recursive($model), true)) {
            $query->withoutCompanyScope();
        }

        return $query->count();
    }

    /**
     * Resolve both scopes the way the middlewares do, in that order.
     *
     * @param  list<int>|null  $companyIds
     */
    private function resolveFor(User $user, ?array $companyIds = null): void
    {
        app(CompanyContext::class)->resolve($user, $companyIds);
        app(LegalEntityContext::class)->resolve($user);
    }

    private function studyFor(?LegalEntity $entity, User $author): ExpansionStudy
    {
        /** @var ExpansionStudy $study */
        $study = ExpansionStudy::query()->create([
            'legal_entity_id' => $entity?->id,
            'title' => 'Where next', 'title_ar' => 'إلى أين',
            'jurisdiction_ids' => [1, 2], 'profile' => [],
            'definition_version' => ExpansionStudyVersion::CURRENT, 'reporting_currency' => 'KWD',
            'created_by' => $author->id, 'recorded_at' => now(),
        ]);

        return $study;
    }

    /**
     * @param  list<int>  $ids
     * @return list<int>
     */
    private function sorted(array $ids): array
    {
        sort($ids);

        return array_values($ids);
    }
}
