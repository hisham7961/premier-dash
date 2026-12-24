<?php

declare(strict_types=1);

namespace App\Domain\Legal\Registry;

use App\Domain\Access\Permissions;
use App\Models\Approval;
use App\Models\BooksAuditFinding;
use App\Models\ClosingPeriod;
use App\Models\ComplianceControl;
use App\Models\ComplianceNotice;
use App\Models\ComplianceRecord;
use App\Models\ComplianceReportDefinition;
use App\Models\ComplianceRequirement;
use App\Models\ComplianceWorkflow;
use App\Models\CountryPack;
use App\Models\CrossBorderPresence;
use App\Models\ExpansionStudy;
use App\Models\IntercompanyArrangement;
use App\Models\IntercompanyRelationship;
use App\Models\Jurisdiction;
use App\Models\LegalAdviceNote;
use App\Models\LegalAdviceRequest;
use App\Models\LegalAdviceReview;
use App\Models\LegalAuditRun;
use App\Models\LegalAuthority;
use App\Models\LegalBankOpening;
use App\Models\LegalCase;
use App\Models\LegalChangeRecommendation;
use App\Models\LegalContractText;
use App\Models\LegalCorrespondence;
use App\Models\LegalDataRoom;
use App\Models\LegalDiscovery;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalEntityEstablishment;
use App\Models\LegalEntityRegistration;
use App\Models\LegalExecutiveRun;
use App\Models\LegalFiling;
use App\Models\LegalFilingEndpoint;
use App\Models\LegalFormDefinition;
use App\Models\LegalGovernanceAct;
use App\Models\LegalGuardrailDecision;
use App\Models\LegalLifecycleStage;
use App\Models\LegalModuleSwitch;
use App\Models\LegalMonitoringRun;
use App\Models\LegalObligation;
use App\Models\LegalOfficerProposal;
use App\Models\LegalOfficerRun;
use App\Models\LegalOutwardAttempt;
use App\Models\LegalOutwardOutcome;
use App\Models\LegalResearchErrand;
use App\Models\LegalResearchPreference;
use App\Models\LegalRisk;
use App\Models\LegalRuleResearchRun;
use App\Models\LegalRuleVersion;
use App\Models\LegalSource;
use App\Models\LegalSourceChange;
use App\Models\LegalSourceSearch;
use App\Models\LegalStandingTask;
use App\Models\LegalTaxPeriodResult;
use App\Models\ProductComplianceProfile;
use App\Models\ProductRecall;
use App\Models\RelatedParty;
use App\Models\SupplyClassification;
use App\Models\Task;
use App\Models\TaxTreaty;
use App\Models\TransferPricingWorkpaper;
use App\Models\UserLegalEntityAccess;
use App\Models\WhatIfScenario;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Every kind of legal record, and what can happen to each. One list, because a run of the officer, an
 * attempt to act outside and the trail all have to name the same thing by the same name.
 *
 * It holds nothing and does nothing: each kind is written by the module it names, which is where its
 * rules are. An act on the trail belongs to the kind with the longest beginning it matches.
 */
final class LegalRecords
{
    /** @var array<string, LegalRecordKind>|null */
    private static ?array $kinds = null;

    /** @return array<string, LegalRecordKind> */
    public static function all(): array
    {
        if (self::$kinds !== null) {
            return self::$kinds;
        }

        $kinds = [
            // Who the law applies to.
            new LegalRecordKind('entity', LegalEntity::class, 'Legal/Profile', 'Legal entity', 'كيان قانوني', ['legal.entity.', 'legal.fact.', 'legal.link.', 'legal.books.', 'legal.ownership.', 'legal.succession.', 'legal.group_viewed', 'legal.settings_changed']),
            new LegalRecordKind('establishment', LegalEntityEstablishment::class, 'Legal/Profile', 'Establishment', 'فرع أو مقر', ['legal.establishment.']),
            new LegalRecordKind('registration', LegalEntityRegistration::class, 'Legal/Profile', 'Registration', 'تسجيل', ['legal.registration.']),
            new LegalRecordKind('lifecycle_step', LegalLifecycleStage::class, 'Legal/Profile', 'Step in a company\'s life', 'خطوة في حياة الشركة', ['legal.lifecycle.']),
            new LegalRecordKind('bank_opening', LegalBankOpening::class, 'Legal/Modules', 'Opening of a bank account', 'فتح حساب بنكي', ['legal.bank_opening.']),
            new LegalRecordKind('governance_act', LegalGovernanceAct::class, 'Legal/Governance', 'Decision of the owners', 'قرار الملاك', ['legal.governance_act.', 'legal.governance.']),

            // What the law says.
            new LegalRecordKind('jurisdiction', Jurisdiction::class, 'Legal/Rules', 'Jurisdiction', 'ولاية قضائية', ['legal.jurisdiction.', 'legal.place_researched', 'legal.holidays_recorded', 'legal.weekend_recorded', 'legal.exchange_rates.']),
            new LegalRecordKind('authority', LegalAuthority::class, 'Legal/Rules', 'Authority', 'جهة رسمية', ['legal.authority.']),
            new LegalRecordKind('country_pack', CountryPack::class, 'Legal/Rules', 'Country file', 'ملف الدولة', ['legal.country_pack']),
            new LegalRecordKind('rule_version', LegalRuleVersion::class, 'Legal/Rules', 'Rule', 'قاعدة', ['legal.rule']),
            new LegalRecordKind('rule_drafts', LegalRuleResearchRun::class, 'Legal/Packs', 'Drafts of rules from official texts', 'مسودات قواعد من نصوص رسمية', ['legal.rule_research.']),
            new LegalRecordKind('source', LegalSource::class, 'Legal/Monitoring', 'Legal source', 'مصدر قانوني', ['legal.source.', 'legal.source_version.', 'legal.source_text.', 'legal.source_check.', 'legal.observed_source.']),
            new LegalRecordKind('source_search', LegalSourceSearch::class, 'Legal/Fetch', 'Search for where a law is published', 'بحث عن جهة نشر القانون', ['legal.source_search.', 'legal.source_find.']),
            new LegalRecordKind('law_discovery', LegalDiscovery::class, 'Legal/Discovery', 'Walk through the sites of public bodies', 'جولة في مواقع الجهات الرسمية', ['legal.law_discovery.', 'legal.law_research.limits_', 'legal.host_rule.']),
            // What one company asked for and wants. The shared walk above names no company, so these stand on that company's own trail.
            new LegalRecordKind('law_errand', LegalResearchErrand::class, 'Legal/Discovery', 'Research into the law for a company', 'بحث في القانون لأجل شركة'),
            new LegalRecordKind('law_wishes', LegalResearchPreference::class, 'Legal/Discovery', 'What a company wants looked for in the law', 'ما تريد الشركة البحث عنه في القانون', ['legal.law_research.preferences_']),
            new LegalRecordKind('source_change', LegalSourceChange::class, 'Legal/Monitoring', 'Change in a published text', 'تغيّر في نص منشور', ['legal.source_change.']),
            new LegalRecordKind('change_recommendation', LegalChangeRecommendation::class, 'Legal/Monitoring', 'What a change may mean', 'ما قد يعنيه التغيّر', ['legal.change_recommendation.']),
            new LegalRecordKind('treaty', TaxTreaty::class, 'Legal/CrossBorder', 'Tax treaty', 'اتفاقية ضريبية', ['legal.treaty']),

            // What is owed, and what is missing.
            new LegalRecordKind('duty', LegalObligation::class, 'Legal/Obligations', 'Obligation', 'التزام', ['legal.obligation']),
            new LegalRecordKind('requirement', ComplianceRequirement::class, 'Legal/Modules', 'Requirement', 'متطلب', ['legal.requirement.', 'legal.evidence.']),
            new LegalRecordKind('record', ComplianceRecord::class, 'Legal/Modules', 'Compliance record', 'سجل امتثال', ['legal.record.']),
            new LegalRecordKind('control', ComplianceControl::class, 'Legal/Modules', 'Control', 'ضابط رقابي', ['legal.control']),
            new LegalRecordKind('workflow', ComplianceWorkflow::class, 'Legal/Modules', 'Workflow', 'مسار عمل', ['legal.workflow.']),
            new LegalRecordKind('notice', ComplianceNotice::class, 'Legal/Modules', 'Notice to people', 'إشعار للأشخاص', ['legal.notice']),
            new LegalRecordKind('sanctions_screening', RelatedParty::class, 'Legal/Modules', 'Check against a list', 'فحص مقابل قائمة', ['legal.sanctions']),
            new LegalRecordKind('compliance_report', ComplianceReportDefinition::class, 'Legal/Modules', 'Report somebody composed', 'تقرير أعدّه أحد', ['legal.compliance_report.', 'legal.custom_report.']),
            new LegalRecordKind('risk', LegalRisk::class, 'Legal/Risk', 'Risk', 'خطر', ['legal.risk_']),
            new LegalRecordKind('case', LegalCase::class, 'Legal/Cases', 'Case', 'قضية', ['legal.case_', 'legal.cost.']),

            // Papers and letters.
            new LegalRecordKind('document', LegalDocument::class, 'Legal/Documents', 'Document', 'مستند', ['legal.document.']),
            new LegalRecordKind('contract_text', LegalContractText::class, 'Legal/Documents', 'Draft or template of a contract', 'مسودة عقد أو قالب له', ['legal.contract_text.']),
            new LegalRecordKind('letter', LegalCorrespondence::class, 'Legal/Documents', 'Letter', 'مراسلة', ['legal.correspondence.']),
            new LegalRecordKind('data_room', LegalDataRoom::class, 'Legal/DataRooms', 'Data room', 'غرفة بيانات', ['dataroom.'], Permissions::LEGAL_MANAGE_ADVISORS),
            new LegalRecordKind('filing', LegalFiling::class, 'Legal/Filings', 'Filing', 'إقرار', ['legal.filing_']),
            new LegalRecordKind('filing_form', LegalFormDefinition::class, 'Legal/Filings', 'Form', 'نموذج', ['legal.filing_reference', 'legal.taxonomy_', 'legal.filing_layout_']),
            new LegalRecordKind('filing_address', LegalFilingEndpoint::class, 'Legal/Filings', 'Address to file at', 'عنوان التقديم', ['legal.filing_address']),

            // What the books say, and what is worked out from them.
            new LegalRecordKind('finding', BooksAuditFinding::class, 'Legal/Audit', 'Finding in the books', 'ملاحظة على الدفاتر', ['legal.audit.']),
            new LegalRecordKind('audit_run', LegalAuditRun::class, 'Legal/Audit', 'Audit of a period', 'تدقيق فترة', ['legal.audit.run_', 'legal.audit.books_run_']),
            new LegalRecordKind('closing', ClosingPeriod::class, 'Legal/Closing', 'Closing of a period', 'إقفال فترة', ['legal.closing_', 'legal.restatement.']),
            new LegalRecordKind('tax_result', LegalTaxPeriodResult::class, 'Legal/Tax', 'Tax working', 'احتساب ضريبي', ['legal.tax_']),
            new LegalRecordKind('presence', CrossBorderPresence::class, 'Legal/CrossBorder', 'Work in another country', 'نشاط في دولة أخرى', ['legal.presence.', 'legal.cross_border.', 'legal.crossing.', 'legal.permanent_establishment.', 'legal.tax_standing.']),
            new LegalRecordKind('arrangement', IntercompanyArrangement::class, 'Legal/CrossBorder', 'Agreement between companies of the group', 'اتفاق بين شركات المجموعة', ['legal.intercompany_arrangement.']),
            new LegalRecordKind('relationship', IntercompanyRelationship::class, 'Legal/CrossBorder', 'Dealing between companies of the group', 'تعامل بين شركات المجموعة', ['legal.intercompany_relationship', 'legal.intercompany_pair.']),
            new LegalRecordKind('transfer_pricing', TransferPricingWorkpaper::class, 'Legal/CrossBorder', 'Transfer pricing file', 'ملف تسعير المعاملات', ['legal.transfer_pricing_workpaper.']),
            new LegalRecordKind('supply', SupplyClassification::class, 'Legal/Tax', 'How a supply is taxed', 'المعاملة الضريبية لتوريد', ['legal.supply_classification.']),

            // Products, plans and places to go.
            new LegalRecordKind('product_file', ProductComplianceProfile::class, 'Legal/Products', 'Product compliance file', 'ملف امتثال منتج', ['legal.product_']),
            new LegalRecordKind('recall', ProductRecall::class, 'Legal/Products', 'Product recall', 'سحب منتج', ['legal.product_recall_']),
            new LegalRecordKind('expansion_study', ExpansionStudy::class, 'Legal/Expansion', 'Study of a new market', 'دراسة سوق جديدة', ['legal.expansion_study.']),
            new LegalRecordKind('scenario', WhatIfScenario::class, 'Legal/Simulation', 'What-if', 'سيناريو افتراضي', ['legal.scenario.', 'legal.simulation.']),

            // People from outside: who was let in, what they were asked and what they asked for.
            new LegalRecordKind('engagement', UserLegalEntityAccess::class, 'Legal/Advisers', 'Adviser from outside', 'مستشار خارجي', ['advisor.'], Permissions::LEGAL_MANAGE_ADVISORS),
            new LegalRecordKind('advice_review', LegalAdviceReview::class, 'Legal/Advisers', 'Question to an adviser', 'سؤال لمستشار', ['advisor.review'], Permissions::LEGAL_MANAGE_ADVISORS),
            new LegalRecordKind('advice_request', LegalAdviceRequest::class, 'Legal/Advisers', 'Request of an adviser', 'طلب من مستشار', ['advisor.request_'], Permissions::LEGAL_MANAGE_ADVISORS),
            new LegalRecordKind('advice_note', LegalAdviceNote::class, 'Legal/Advisers', 'Note with an adviser', 'ملاحظة مع مستشار', ['advisor.note_'], Permissions::LEGAL_MANAGE_ADVISORS),

            // Work, decisions and what the officer does.
            new LegalRecordKind('task', Task::class, 'Legal/Work', 'Task', 'مهمة', ['legal.task.']),
            new LegalRecordKind('standing_task', LegalStandingTask::class, 'Legal/Work', 'Recurring task', 'مهمة متكررة', ['legal.standing_task_']),
            new LegalRecordKind('approval', Approval::class, 'Approvals', 'Approval', 'اعتماد', ['legal.approval.']),
            new LegalRecordKind('guardrail_decision', LegalGuardrailDecision::class, 'Legal/Guardrails', 'Hold by a safeguard', 'إيقاف بضابط وقائي', ['legal.guardrail.']),
            new LegalRecordKind('part_of_the_centre', LegalModuleSwitch::class, 'Legal/Capabilities', 'Part of the center', 'جزء من المركز', ['legal.module.']),
            new LegalRecordKind('monitoring_run', LegalMonitoringRun::class, 'Legal/Monitoring', 'Look at an entity', 'متابعة كيان'),
            new LegalRecordKind('officer_run', LegalOfficerRun::class, 'Legal/Officer', 'Run of the legal officer', 'جولة للمسؤول القانوني', ['legal.officer.']),
            new LegalRecordKind('executive_review', LegalExecutiveRun::class, 'Ai/Executives', 'Review by the executives together', 'مراجعة مشتركة من المديرين', ['legal.executive_review.']),
            new LegalRecordKind('proposal', LegalOfficerProposal::class, 'Legal/Officer', 'Suggestion', 'اقتراح', ['legal.officer_proposal.']),
            new LegalRecordKind('outward_attempt', LegalOutwardAttempt::class, 'Legal/Outward', 'Attempt to act outside', 'محاولة إجراء خارجي', ['legal.outward.']),
            new LegalRecordKind('outward_outcome', LegalOutwardOutcome::class, 'Legal/Outward', 'Act somebody carried out', 'إجراء نفّذه شخص', ['legal.outward_outcome.']),
        ];

        return self::$kinds = array_combine(array_map(static fn (LegalRecordKind $kind): string => $kind->key, $kinds), $kinds);
    }

    public static function has(string $key): bool
    {
        return isset(self::all()[$key]);
    }

    public static function get(string $key): LegalRecordKind
    {
        return self::all()[$key] ?? throw new InvalidArgumentException("{$key} is not a kind of legal record.");
    }

    /** @param  Model|class-string<Model>  $record */
    public static function keyOf(Model|string $record): ?string
    {
        $class = is_string($record) ? $record : $record::class;

        foreach (self::all() as $key => $kind) {
            if ($kind->model === $class) {
                return $key;
            }
        }

        return null;
    }

    /** The kind an act on the trail is about, or null for one that is not a legal act. */
    public static function ofEvent(string $act): ?string
    {
        $found = null;
        $longest = 0;

        foreach (self::all() as $key => $kind) {
            foreach ($kind->events as $begins) {
                if (strlen($begins) > $longest && str_starts_with($act, $begins)) {
                    [$found, $longest] = [$key, strlen($begins)];
                }
            }
        }

        return $found;
    }
}
