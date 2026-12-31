<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Executives\StepTold;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Advisers\AdviceSubject;
use App\Domain\Legal\Audit\AuditPeriod;
use App\Domain\Legal\Audit\AuditSubject;
use App\Domain\Legal\Audit\ComparedLine;
use App\Domain\Legal\Audit\FindingType;
use App\Domain\Legal\Audit\TaxBesideItsRecord;
use App\Domain\Legal\Cases\CaseVocabulary;
use App\Domain\Legal\Closing\ClosingDuties;
use App\Domain\Legal\Closing\ClosingOffers;
use App\Domain\Legal\Closing\ClosingPeople;
use App\Domain\Legal\Closing\ClosingReadiness;
use App\Domain\Legal\CrossBorder\Arrangements;
use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\CrossBorder\IntercompanyMatching;
use App\Domain\Legal\CrossBorder\OnTheGround;
use App\Domain\Legal\CrossBorder\RelatedDealings;
use App\Domain\Legal\CrossBorder\Treaties;
use App\Domain\Legal\Derived\DealingFigure;
use App\Domain\Legal\Derived\OwnBooks;
use App\Domain\Legal\Documents\Contracts\ContractVocabulary;
use App\Domain\Legal\Documents\Correspondence\ResponseDeadline;
use App\Domain\Legal\Documents\Correspondence\StatementSupport;
use App\Domain\Legal\Documents\CorrespondenceVocabulary;
use App\Domain\Legal\Documents\DocumentExpiry;
use App\Domain\Legal\Documents\Reading\NoticeBeforeTheEnd;
use App\Domain\Legal\Documents\Reading\ValueReader;
use App\Domain\Legal\Expansion\Conditions;
use App\Domain\Legal\Expansion\ExpansionDimension;
use App\Domain\Legal\Expansion\ExpansionProfile;
use App\Domain\Legal\Filings\FilingReadiness;
use App\Domain\Legal\Filings\FormField;
use App\Domain\Legal\Filings\LayoutPlace;
use App\Domain\Legal\Filings\LayoutSettings;
use App\Domain\Legal\Governance\ActReferences;
use App\Domain\Legal\Governance\BankOpenings;
use App\Domain\Legal\Governance\GovernanceActKind;
use App\Domain\Legal\Guardrails\GuardrailMode;
use App\Domain\Legal\Industries\ActivityCoverage;
use App\Domain\Legal\Industries\ActivityRequirements;
use App\Domain\Legal\Industries\BusinessScope;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Modules\ComplianceModule;
use App\Domain\Legal\Modules\Due\DueItems;
use App\Domain\Legal\Modules\ModuleApplicability;
use App\Domain\Legal\Modules\Records\PaperReading;
use App\Domain\Legal\Modules\Requirements\ModuleCoverage;
use App\Domain\Legal\Modules\Requirements\RequirementVocabulary;
use App\Domain\Legal\Obligations\ApplicabilityMatrix;
use App\Domain\Legal\Obligations\DutyTransactions;
use App\Domain\Legal\Products\ProductComplianceVocabulary;
use App\Domain\Legal\Products\ProductRequirements;
use App\Domain\Legal\Products\ProductSafetyVocabulary;
use App\Domain\Legal\Profile\ActivityComparison;
use App\Domain\Legal\Profile\Gap;
use App\Domain\Legal\Profile\Onboarding;
use App\Domain\Legal\Profile\OwnershipRegister;
use App\Domain\Legal\Profile\RecordKind;
use App\Domain\Legal\Risk\RiskConditions;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Domain\Legal\Rules\RecordAttribute;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleReach;
use App\Domain\Legal\Simulation\ScenarioCosts;
use App\Domain\Legal\Simulation\ScenarioEffect;
use App\Domain\Legal\Simulation\StatedRate;
use App\Domain\Legal\Simulation\SupposedChange;
use App\Domain\Legal\Tax\DomainCoverage;
use App\Domain\Legal\Tax\RateDecision;
use App\Domain\Legal\Tax\SaleAttribute;
use App\Domain\Legal\Tax\TaxDomain;
use App\Domain\Legal\Tax\TaxRegistrations;
use App\Domain\Legal\Tax\TaxRelief;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Legal\Tax\WithholdingRates;
use App\Domain\Legal\Work\Inbox;
use App\Domain\Reporting\AuditFindingsView;
use App\Domain\Support\ArtifactClass;
use App\Domain\Support\CharacterSet;
use App\Models\AiAttachment;
use App\Models\Approval;
use App\Models\ApprovalEvent;
use App\Models\BooksAuditSweep;
use App\Models\ClosingBlocker;
use App\Models\CountryPack;
use App\Models\CountryPackDryRun;
use App\Models\LegalAccountingImport;
use App\Models\LegalBookExpectation;
use App\Models\LegalCorrespondenceRequirement;
use App\Models\LegalDocument;
use App\Models\LegalDocumentFinding;
use App\Models\LegalDocumentLink;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\LegalFilingSubmission;
use App\Models\LegalFormLayout;
use App\Models\LegalGovernanceAct;
use App\Models\LegalGovernanceActRegistration;
use App\Models\LegalGuardrailRelease;
use App\Models\LegalLifecycleCase;
use App\Models\LegalLifecycleStage;
use App\Models\LegalMonitoringRun;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvaluation;
use App\Models\LegalObligationEvidence;
use App\Models\LegalObligationOverride;
use App\Models\LegalRiskEvidence;
use App\Models\LegalRuleMergeReview;
use App\Models\LegalSourceChange;
use App\Models\LegalTaxAdjustment;
use App\Models\LegalTaxCredit;
use App\Models\LegalTaxonomyFile;
use App\Models\LegalTaxonomyMapping;
use App\Models\Task;
use App\Models\UserLegalEntityAccess;
use App\Providers\Legal\ClosingPackages;
use App\Providers\Legal\RuleWorkings;
use App\Providers\Legal\TaxMissingData;
use Illuminate\Support\Arr;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClassConstant;
use Tests\TestCase;

/**
 * Every code the legal centre sends has words, in both languages, on each client that prints it.
 *
 * `i18n.test.mjs` and `strings_parity_test.dart` read the keys a page asks for by name. A key put
 * together from what a record holds does not exist until the record does, and one without words is
 * printed as it is: `share_transfer` on an Arabic page. So this goes the other way, from the one
 * place that declares the codes to the words.
 *
 * Both clients name a family alike, so one row serves both, and a client that does not print a
 * family is not asked for it. A row is the list itself, never a copy of it: a code added to a
 * constant and forgotten in a dictionary fails here.
 */
final class WordsOfCodesTest extends TestCase
{
    /**
     * Families put together from something the client works out for itself. What it may choose from
     * stands beside the choice, and the two suites of the clients read those.
     */
    private const CHOSEN_BY_THE_CLIENT = [
        // Pages, tabs and groups of the client's own.
        'legal.groups',
        'legal.modules',
        'legal.taxEntry.*.',
        'legal.taxLedger.tabs',
        // What the officer does alone, may not do here, and what takes a person.
        'legal.officer.gate',
        'legal.filing.*.notProven',
        'legal.filing.*.one',
        // The five steps of a filing and where each stands, out of `lib/filings.js`.
        'legal.filing.steps',
        'legal.filing.steps.at',
        // What a register of credits, provisions and losses is counted by.
        'legal.taxEntry.count',
        'legal.portal.about',
        'legal.portal.requests',
        'legal.portal.tabs',
        'legal.portal.*.none',
        // The colour a bead of the day stands for; every one of them has its word in the client's own list.
        'notifications.severities',
        // One of several sentences, chosen by looking at more than one thing.
        'legal.tower',
        'legal.compliance.requirement',
        'legal.contractText.none',
        'legal.crossBorder.supply',
        'legal.crossBorder.supply.titled',
        'legal.decision.near',
        'legal.duty.period.fiscalHalf*',
        'legal.duty.period.half*',
        'legal.filing.signing',
        'legal.filing.standing',
        'legal.letter.approval',
        'legal.letter.checklist',
        'legal.lifecycle.lacks',
        'legal.otherTax.credit',
        'legal.products.file',
        'legal.scenario.different',
        'legal.scenario.different.charge',
        'legal.scenario.different.left',
        'legal.scenario.different.profit',
        'legal.scenario.group',
        'legal.shared',
        'legal.source',
        'legal.taxEntry.status',
        'legal.threshold',
        'legal.threshold.state',
        // What a button does.
        'legal.duty.work',
        'legal.guardrail.acts.*.act',
        'legal.guardrail.acts.*.does',
        'legal.guardrail.steps.*.',
        // The code of the key is itself chosen by the kind of thing it is about.
        'legal.crossBorder.*.',
        'legal.products.*.',
        // Held by tests of their own: `RefusalsSpeakBothLanguagesTest` and `UnavailableReasonCoverageTest`.
        'legal.problem',
        'metric.reason',
        // Two codes in one key, which the last test here puts together.
        'legal.expansion.answer.*.',
    ];

    /**
     * Each family of keys with the codes it is put together from. A star stands where the code does
     * when it is not the last part of the key.
     *
     * @return array<string, list<string>>
     */
    private static function families(): array
    {
        return [
            // Activities, companies and what is on record about them
            'legal.access.kinds' => UserLegalEntityAccess::KINDS,
            'legal.activity' => [ActivityComparison::LICENSED, ActivityComparison::NOT_LICENSED, ActivityComparison::NOT_MATCHED, ActivityComparison::NOTHING_LICENSED_ON_RECORD],
            'legal.activity.metric' => self::written('Http/Support/ObservedFootprint.php', '/\'(\w+_count)\'/'),
            'legal.activity.seen' => self::written('Http/Support/ObservedFootprint.php', '/=> \'(withheld|unknown|read)\',/'),
            'legal.bank.answers' => self::kept(BankOpenings::class, 'NEXT', 'requested'),
            'legal.books.close' => [LegalAccountingImport::READ, LegalAccountingImport::ACCEPTED],
            'legal.books.closeBody' => [LegalAccountingImport::READ, LegalAccountingImport::ACCEPTED],
            'legal.books.complete' => ['agrees', 'differs'],
            'legal.books.complete.kinds' => LegalBookExpectation::KINDS,
            'legal.books.complete.on' => ['debit', 'credit'],
            'legal.books.entry.hand_in' => ['now', 'later'],
            'legal.books.hand' => self::written('../resources/js/components/legal/entity/BooksInHand.vue', '/step\(one, \'([a-z-]+)\'/'),
            'legal.books.months.why' => [OwnBooks::RUNNING, OwnBooks::UNKNOWN],
            'legal.books.rights.does' => array_map(
                static fn (string $right): string => str_replace('books.', '', $right),
                array_values(array_filter(Permissions::all(), static fn (string $one): bool => str_starts_with($one, 'books.'))),
            ),
            'legal.entities.fact' => LegalFactKey::all(),
            'legal.entity.fact' => LegalFactKey::all(),
            'legal.entities.group' => LegalEntity::KINDS,
            'legal.entities.kind' => LegalEntity::KINDS,
            'legal.entities.source' => self::written('Http/Controllers/Api/V1/Legal/LegalEntityController.php', '/(?:return|\?|:) \'(planned|link_proposed|standalone|multi_source|odoo_linked)\'/'),
            'legal.lifecycle.open' => LegalLifecycleCase::KINDS,
            'legal.lifecycle.outcomes' => LegalLifecycleStage::OUTCOMES,
            'legal.lifecycle.task' => Task::LIVE,
            'legal.onboarding.alike.because' => self::written('Domain/Legal/Profile/IdentityConflicts.php', '/\'(same_\w+|similar_name)\'/'),
            'legal.onboarding.state' => [Onboarding::DONE, Onboarding::LATER, Onboarding::OPEN],
            'legal.owners' => [OwnershipRegister::UNKNOWN, OwnershipRegister::INCOMPLETE, OwnershipRegister::COMPLETE, OwnershipRegister::OVER],
            'legal.owners.through' => array_diff(self::written('Domain/Legal/Profile/OwnershipRegister.php', '/(?:=>|ends =) \'([a-z_]+)\'[,;]/'), ['here']),
            'legal.record.companies.state' => LegalEntityCompany::STATES,
            'legal.succession.was' => self::written('Http/Support/EntityActs.php', '/\'side\' => \$went \? \'(\w+)\' : \'(\w+)\'/'),
            'legal.twin.kind' => RecordKind::all(),
            'legal.twin.own.state' => self::written('Http/Support/EntityTwin.php', '/\'(withheld|no_year|none_this_year)\'/'),
            'legal.twin.state' => Gap::STATES,
            'legal.twin.window' => self::written('Http/Support/EntityTwin.php', '/DerivedFigure::\w+, \'(\w+)\'\]/'),

            // Duties and what becomes of them
            'legal.duty.applicability' => ApplicabilityMatrix::ANSWERS,
            'legal.duty.evidence.entryKind' => DutyTransactions::WHAT,
            'legal.duty.evidenceKind' => LegalObligationEvidence::KINDS,
            'legal.duty.evidenceShows' => LegalObligationEvidence::SHOWS,
            'legal.duty.history.cause' => LegalObligationEvaluation::CAUSES,
            'legal.duty.judgement.ended' => [LegalObligationOverride::STATUS_MOVED, LegalObligationOverride::TIME_RAN_OUT, LegalObligationOverride::TAKEN_BACK],
            'legal.duty.judgement.state' => LegalObligationOverride::STATES,
            'legal.duty.provenance' => LegalObligationEvidence::PROVENANCES,
            'legal.duty.stages' => LegalObligation::LIFECYCLE_STATES,
            'legal.inbox.count' => Inbox::DUE,
            'legal.monitoring.passes' => [LegalMonitoringRun::RE_EVALUATION, LegalMonitoringRun::LOOK_BACK, LegalMonitoringRun::STANDING_TASK],
            'legal.status' => LegalObligation::STATUSES,
            'legal.topic' => CountryPack::TOPICS,
            'legal.change.passage' => self::written('Domain/Support/Reading/TextComparison.php', '/\'(changed|added|removed)\' => \$count/'),
            'legal.lawSearch.company.kinds' => self::written('Domain/Legal/Discovery/LawResearchShown.php', '/\'kind\' => .*\'(search)\' : \'(walk)\'/'),
            'legal.lawSearch.found.states' => self::written('Http/Controllers/Api/V1/Legal/ObservedSourceController.php', '/\'(observed|taken_up|set_aside)\' => \[LegalSource/'),
            'legal.change.*By' => array_diff(LegalSourceChange::STATES, [LegalSourceChange::OPEN]),
            'legal.tower.paperKind' => self::written('Domain/Legal/Tower/LicencesInScope.php', '/\'(licence|certificate|registration|product_paper|site_certificate)\'/'),
            'legal.twin.duty' => LegalObligation::STATUSES,

            // Approvals and guardrails
            'legal.approval.closed' => Approval::DECIDED,
            'legal.approval.event' => ApprovalEvent::ACTIONS,
            'legal.approval.fact' => self::written('Http/Support/RequestsInAList.php', '/\[\'(\w+)\', \'(?:money|typed|day|days|code|measured)\'/'),
            'legal.approval.state' => Approval::STATUSES,
            'legal.approval.withheld' => self::written('Http/Controllers/Api/V1/Legal/LegalApprovalController.php', '/=> \'((?:it_is_about|the_operation_is)\w+)\',/'),
            'legal.guardrail.answers.*.act' => LegalGuardrailRelease::KINDS,
            'legal.guardrail.answers.*.does' => LegalGuardrailRelease::KINDS,
            'legal.guardrail.answers.*.done' => LegalGuardrailRelease::KINDS,
            'legal.guardrail.answers.*.name' => LegalGuardrailRelease::KINDS,
            'legal.guardrail.doesWhat' => GuardrailMode::POSTURES,

            // Advisers from outside and the reviews of the executives
            'legal.adviser.invite' => array_diff(self::written('Models/AdvisorInvitation.php', '/(?:null|isPast\(\)|default) => \'(\w+)\',/'), ['accepted']),
            'legal.portal.papers.shut' => [AiAttachment::WAITING, AiAttachment::QUARANTINED],
            'legal.portal.review.sign' => array_keys(AdviceSubject::SIGNED),
            'legal.workspace.review.tone' => [StepTold::OPEN, StepTold::UNKNOWN],

            // The audit of the books
            'legal.audit.check.empty' => self::kept(AuditFindingsView::class, 'STATES'),
            'legal.audit.confidence' => self::kept(AuditFindingsView::class, 'CONFIDENCES'),
            'legal.audit.law.beside' => [TaxBesideItsRecord::RETURNS, TaxBesideItsRecord::DOCUMENTS],
            'legal.audit.law.by' => [...AuditPeriod::FREQUENCIES, AuditPeriod::FINANCIAL_YEAR],
            'legal.audit.law.stands' => ComparedLine::ALL,
            'legal.audit.law.subject' => AuditSubject::ALL,
            'legal.audit.law.type' => FindingType::ALL,
            'legal.audit.severity' => self::kept(AuditFindingsView::class, 'SEVERITIES'),
            'legal.audit.state' => self::kept(AuditFindingsView::class, 'STATES'),
            'legal.audit.task' => Task::STATES,
            'legal.audit.years.begins' => BooksAuditSweep::STARTS,

            // Closing a period and filing
            'legal.closing.missing.state' => ClosingBlocker::STATUSES,
            'legal.closing.packages.inLanguage' => ['ar', 'en'],
            'legal.closing.packages.make' => ClosingPackages::KINDS,
            'legal.closing.parts' => ClosingDuties::ALL,
            'legal.closing.parts.done' => ClosingDuties::ALL,
            'legal.closing.parts.state' => ClosingPeople::STATES,
            'legal.closing.signing.by' => Approval::DECIDED,
            'legal.closing.signing.status' => Approval::STATUSES,
            'legal.closing.state' => ClosingReadiness::STATES,
            'legal.closing.turn' => ClosingPeople::NEXT,
            'legal.closing.waits' => ClosingOffers::STAGES,
            'legal.filing.adjustments.*.record' => LegalTaxAdjustment::DIRECTIONS,
            'legal.filing.authorityPart.answered' => LegalFilingSubmission::OUTCOMES,
            'legal.filing.authorityPart.outcome' => LegalFilingSubmission::OUTCOMES,
            'legal.filing.documents.in' => ['ar', 'en'],
            'legal.filing.forms.sources' => FormField::SOURCES,
            'legal.filing.forms.types' => FormField::TYPES,
            'legal.filing.layouts.characterSets' => CharacterSet::ALL,
            'legal.filing.layouts.kinds' => LegalFormLayout::KINDS,
            'legal.filing.layouts.lineEnds' => array_keys(LayoutSettings::LINE_ENDS),
            'legal.filing.layouts.named' => LegalFormLayout::KINDS,
            'legal.filing.layouts.separators' => array_keys(LayoutSettings::SEPARATORS),
            'legal.filing.layouts.sheetFiles' => LayoutSettings::SHEETS,
            'legal.filing.layouts.sources' => LayoutPlace::SOURCES,
            'legal.filing.needs' => [...FilingReadiness::BEFORE_REVIEW, FilingReadiness::CLOSES],
            'legal.filing.reports.kinds.*.body' => [ArtifactClass::DRAFT, ArtifactClass::ACCOUNTING_STATEMENT, ArtifactClass::WORKPAPER],
            'legal.filing.reports.kinds.*.title' => [ArtifactClass::DRAFT, ArtifactClass::ACCOUNTING_STATEMENT, ArtifactClass::WORKPAPER],
            'legal.filing.signing.by' => Approval::DECIDED,
            'legal.filing.signing.status' => Approval::STATUSES,
            'legal.filing.taxonomies.role' => LegalTaxonomyFile::ROLES,
            'legal.filing.taxonomies.when' => [LegalTaxonomyMapping::INSTANT, LegalTaxonomyMapping::DURATION],

            // Controls and technology
            'legal.compliance.about' => ComplianceModule::WORKSPACES,
            'legal.compliance.applies' => [...ModuleApplicability::STATES, ...RequirementVocabulary::APPLICABILITY],
            'legal.compliance.coverage' => [ModuleCoverage::NO_APPROVED_RULE, ModuleCoverage::NOT_SETTLED],
            'legal.compliance.date' => self::kept(DueItems::class, 'RECORD_DATES'),
            'legal.compliance.invoice.isRequired' => RuleEvaluator::ANSWERS,
            'legal.compliance.paperRead.before' => NoticeBeforeTheEnd::UNITS,
            'legal.compliance.paperRead.from' => PaperReading::COUNTED_FROM,
            'legal.compliance.paperRead.state' => PaperReading::STATES,
            'legal.compliance.markets' => [ModuleCoverage::NO_APPROVED_RULE, ModuleCoverage::NOT_SETTLED, ModuleCoverage::NOT_VERIFIED],

            // Trade across borders
            'legal.contractText.column' => ContractVocabulary::KINDS,
            'legal.crossBorder.agreement.basis' => CrossBorderVocabulary::ALLOCATION_BASES,
            'legal.crossBorder.agreement.dayCount' => CrossBorderVocabulary::DAY_COUNTS,
            'legal.crossBorder.agreement.kind' => CrossBorderVocabulary::ARRANGEMENT_KINDS,
            'legal.crossBorder.agreement.price' => CrossBorderVocabulary::PRICE_BASES,
            'legal.crossBorder.agreement.purpose' => CrossBorderVocabulary::EVIDENCE_PURPOSES,
            'legal.crossBorder.agreement.side' => CrossBorderVocabulary::SIDES,
            'legal.crossBorder.agreement.status' => [...self::written('Domain/Legal/CrossBorder/ArrangementView.php', '/\? \'(documented)\'/'), CrossBorderVocabulary::REVIEW_REQUIRED],
            'legal.crossBorder.agreement.term' => array_diff(array_merge(...array_values(Arrangements::TERMS_OF)), ['shareholding_fact_id']),
            'legal.crossBorder.agreement.total' => CrossBorderVocabulary::ARRANGEMENT_KINDS,
            'legal.crossBorder.answer.outcome' => [...array_merge(...array_values(array_diff_key(CrossBorderVocabulary::ANSWERS, ['place_of_supply' => []]))), ...self::written('Domain/Legal/CrossBorder/Withholding.php', '/\'(nothing_is_withheld|domestic_rate_applies|treaty_rate_applies)\'/')],
            'legal.crossBorder.answer.question' => CrossBorderVocabulary::DETERMINED_QUESTIONS,
            'legal.crossBorder.answer.said' => RuleEvaluator::ANSWERS,
            'legal.crossBorder.answer.status' => CrossBorderVocabulary::STATUSES,
            'legal.crossBorder.data' => CrossBorderVocabulary::DATA_CATEGORIES,
            'legal.crossBorder.dealing.customer' => DealingFigure::CUSTOMERS,
            'legal.crossBorder.dealing.from' => [DealingFigure::FROM_SALES, DealingFigure::FROM_PAYMENTS, DealingFigure::FROM_OWN],
            'legal.crossBorder.dealing.lead' => [DealingFigure::FROM_SALES, ...self::written('Domain/Legal/Derived/DealingsShown.php', '/^ +\'(\w+)\' => \$this->movement/m')],
            'legal.crossBorder.dealing.leadAbroad' => [DealingFigure::FROM_SALES, ...self::written('Domain/Legal/Derived/DealingsShown.php', '/^ +\'(\w+)\' => \$this->movement/m')],
            'legal.crossBorder.direction' => CrossBorderVocabulary::DIRECTIONS,
            'legal.crossBorder.field' => array_filter(RecordAttribute::all(), static fn (string $key): bool => in_array(RecordAttribute::subjectOf($key), [RecordAttribute::CROSSING, RecordAttribute::PRESENCE, RecordAttribute::PAYMENT], true)),
            'legal.crossBorder.flow' => [...RelatedDealings::FLOWS, 'credit_sold', 'credit_bought', ...CrossBorderVocabulary::ENTRY_KINDS, ...array_diff(CrossBorderVocabulary::PAYMENT_OF, [CrossBorderVocabulary::DIVIDEND]), CrossBorderVocabulary::SHARED_EXPENSE],
            'legal.crossBorder.kinds.books' => self::kept(SaleAttribute::class, 'KINDS_FROM_ODOO'),
            'legal.crossBorder.ledger.basis' => self::kept(IntercompanyMatching::class, 'BASES'),
            'legal.crossBorder.ledger.flow' => RelatedDealings::FLOWS,
            'legal.crossBorder.ledger.state' => [RelatedDealings::DRAFT, RelatedDealings::CANCELLED],
            'legal.crossBorder.ledger.why' => self::written('Domain/Legal/CrossBorder/IntercompanyMatching.php', '/^ +\'((?:the|only|it)_\w+)\' => (?:!|\$)/m'),
            'legal.crossBorder.link.state' => CrossBorderVocabulary::RELATIONSHIP_STATES,
            'legal.crossBorder.moves' => CrossBorderVocabulary::SUPPLY_KINDS,
            'legal.crossBorder.party.basis' => CrossBorderVocabulary::RELATED_PARTY_BASES,
            'legal.crossBorder.party.factKind' => CrossBorderVocabulary::PARTY_FACTS,
            'legal.crossBorder.payment' => CrossBorderVocabulary::PAYMENT_KINDS,
            'legal.crossBorder.presence.conclusion' => CrossBorderVocabulary::CONCLUSIONS,
            'legal.crossBorder.presence.kind' => OnTheGround::KINDS,
            'legal.crossBorder.pricing.category' => CrossBorderVocabulary::WORKPAPER_CATEGORIES,
            'legal.crossBorder.pricing.method' => CrossBorderVocabulary::PRICING_METHODS,
            'legal.crossBorder.pricing.state' => CrossBorderVocabulary::WORKPAPER_STATES,
            'legal.crossBorder.pricing.tested' => CrossBorderVocabulary::EVIDENCE_SIDES,
            'legal.crossBorder.supply.kindOf' => CrossBorderVocabulary::RECORD_KINDS,
            'legal.crossBorder.supply.type' => ['out_invoice', 'in_invoice', 'out_refund', 'in_refund'],
            'legal.crossBorder.treaty.relief' => CrossBorderVocabulary::RELIEF_METHODS,
            'legal.crossBorder.treaty.state' => [Treaties::NONE_ON_RECORD, Treaties::RECORDED, Treaties::IN_FORCE],
            'legal.crossBorder.treaty.versionState' => CrossBorderVocabulary::TREATY_STATES,
            'legal.crossBorder.withhold.treaty' => self::written('Domain/Legal/CrossBorder/Withholding.php', '/(?:\'treaty\' =>.*|: )\'((?:none|no)_\w+)\'/'),
            'legal.crossBorder.withhold.relief' => CrossBorderVocabulary::RELIEF_METHODS,

            // Decisions
            'legal.decision.carryOut' => self::written('Http/Support/EntityActs.php', '/\$line\(\'(\w+)\'/'),
            'legal.decision.gives' => ActReferences::AUTHORITIES,
            'legal.decision.instrument' => LegalGovernanceActRegistration::INSTRUMENTS,
            'legal.decision.mode' => GovernanceActKind::DECISION_MODES,
            'legal.decision.outcome' => LegalGovernanceActRegistration::OUTCOMES,
            'legal.decision.request' => self::written('Http/Support/EntityActs.php', '/\$line\(\'(\w+)\'/'),
            'legal.governance.body' => GovernanceActKind::BODIES,
            'legal.governance.entityStatus' => LegalEntity::STATUSES,
            'legal.governance.kind' => GovernanceActKind::all(),
            'legal.governance.problem' => self::written('Domain/Legal/Governance/GovernanceRegistry.php', '/(?:actProblems\[\] = (?:\$withdrawn \? \'(\w+)\' : )?|null, null, \[|\'act_id\' => null, \'problems\' => \[)\'(\w+)\'/'),
            'legal.governance.requirement' => GovernanceActKind::REQUIREMENTS,
            'legal.governance.state' => LegalGovernanceAct::RECORD_STATES,

            // Documents and letters
            'legal.document.clauses' => LegalDocumentFinding::REVIEW_STATES,
            'legal.document.file' => [AiAttachment::EXTRACTED, AiAttachment::EMPTY, AiAttachment::NO_TEXT_LAYER, AiAttachment::UNREADABLE_TEXT, AiAttachment::UNSUPPORTED, AiAttachment::TOO_LARGE, AiAttachment::FAILED, AiAttachment::WAITING, AiAttachment::QUARANTINED, LegalDocument::WITHHELD_STATE],
            'legal.document.history' => self::written(['Domain/Legal/Documents/DocumentRegister.php', 'Domain/Legal/Documents/DocumentPrivilege.php', 'Domain/Legal/Documents/DocumentReadings.php', 'Domain/Legal/Documents/DocumentLinks.php', 'Http/Support/LegalDocumentDelivery.php', 'Http/Support/LegalDocumentView.php', 'Jobs/ReadLegalDocument.php'], '/\'legal\.document\.(\w+)\'/'),
            'legal.document.linkKind' => array_keys(LegalDocumentLink::KINDS),
            'legal.document.period' => ['calendar', 'working'],
            'legal.document.provenance' => LegalFactKey::PROVENANCES,
            'legal.document.runsFrom' => ['receipt', 'issue'],
            'legal.document.state' => LegalDocument::STATES,
            'legal.document.valueKind' => [...self::kept(ValueReader::class, 'IDENTIFIERS'), ...self::kept(ValueReader::class, 'DATES'), ...self::kept(ValueReader::class, 'ROLES'), ...self::kept(ValueReader::class, 'AMOUNTS')],
            'legal.document.values.state' => LegalDocumentFinding::REVIEW_STATES,
            'legal.document.view' => array_diff(DocumentExpiry::POSITIONS, [DocumentExpiry::UNKNOWN]),
            'legal.letter.case' => self::written('Http/Support/LegalCorrespondenceView.php', '/ProductRecall \? \'(\w+)\' : \'(\w+)\'/'),
            'legal.letter.checklist.state' => LegalCorrespondenceRequirement::STATES,
            'legal.letter.deadline.missing' => self::written(['Domain/Legal/Calendar/WorkingDays.php', 'Domain/Legal/Documents/Correspondence/ResponseDeadline.php'], '/\'what\' => (?:.+ \? )?\'(\w+)\'(?: : \'(\w+)\')?,/'),
            'legal.letter.direction' => CorrespondenceVocabulary::DIRECTIONS,
            'legal.letter.move.to' => array_diff(CorrespondenceVocabulary::STATES, [CorrespondenceVocabulary::INTERNAL_DRAFT]),
            'legal.letter.position' => ResponseDeadline::POSITIONS,
            'legal.letter.reply.gapFor' => self::written(['Domain/Legal/Documents/Correspondence/ReplyComposer.php', 'Domain/Legal/Documents/Correspondence/ReplyDrafts.php', 'Domain/Legal/Products/ProductCaseLetters.php'], '/(?:self|ReplyComposer)::gap\(\'(\w+)\'/'),
            'legal.letter.reply.source' => StatementSupport::SOURCES,
            'legal.letter.reply.why' => StatementSupport::REASONS,
            'legal.letter.tasks.state' => Task::STATES,
            'legal.letter.timeline' => [...self::written('Domain/Legal/Documents/Correspondence/Exchange.php', '/self::entry\(\'(?!moved)([a-z]+_[a-z]+)\'/'), ...array_map(static fn (string $state): string => 'item_'.$state, LegalCorrespondenceRequirement::STATES), ...array_map(static fn (string $act): string => 'approval_'.$act, array_diff(ApprovalEvent::ACTIONS, [ApprovalEvent::CONSUMED, ApprovalEvent::REFUSED]))],
            'legal.letter.timeline.moved' => CorrespondenceVocabulary::STATES,

            // Products
            'legal.products.element' => ProductComplianceVocabulary::LABEL_ELEMENTS,
            'legal.products.file.limitKind' => ProductComplianceVocabulary::IMPORT_RESTRICTION_KINDS,
            'legal.products.file.paperKind' => ProductComplianceVocabulary::RECORD_KINDS,
            'legal.products.file.paperStatus' => ProductComplianceVocabulary::RECORD_STATUSES,
            'legal.products.file.researchState' => ProductComplianceVocabulary::RESEARCH_STATES,
            'legal.products.file.safetyKind' => ProductSafetyVocabulary::SAFETY_DOCUMENTS,
            'legal.products.file.safetyState' => ProductSafetyVocabulary::SAFETY_STATES,
            'legal.products.file.answer' => self::written('Domain/Legal/Products/ProductFileView.php', '/=> \'(yes|no|not_yet|unknown)\',/'),
            'legal.products.file.selling' => self::written('Domain/Legal/Products/ProductFileView.php', '/=> \'(yes|no|not_yet|unknown)\',/'),
            'legal.products.file.states' => ProductRequirements::STATES,
            'legal.products.file.verdict' => ProductComplianceVocabulary::CLAIM_VERDICTS,
            'legal.products.parties.kind' => ProductComplianceVocabulary::SITE_CERTIFICATE_KINDS,
            'legal.products.recalls.action' => self::written('Domain/Legal/Products/ProductRecalls.php', '/->note\(\$\w+, \'(\w+)\'/'),
            'legal.products.recalls.audience' => ProductSafetyVocabulary::TEXT_AUDIENCES,
            'legal.products.recalls.kind' => ProductSafetyVocabulary::RECALL_KINDS,
            'legal.products.recalls.kindMeans' => ProductSafetyVocabulary::RECALL_KINDS,
            'legal.products.recalls.state' => ProductSafetyVocabulary::RECALL_STATES,
            'legal.products.recalls.taskState' => Task::STATES,
            'legal.products.recalls.textState' => ProductSafetyVocabulary::TEXT_STATES,
            'legal.products.reports.howSerious' => ProductSafetyVocabulary::SEVERITIES,
            'legal.products.reports.kindOfSource' => ProductSafetyVocabulary::EVENT_SOURCES,
            'legal.products.reports.state' => ProductSafetyVocabulary::EVENT_STATES,
            'legal.products.role' => ProductComplianceVocabulary::ROLES,
            'legal.products.state' => ProductComplianceVocabulary::STATUSES,
            'legal.products.what' => self::written('Domain/Legal/Products/ProductExpiry.php', '/\$add\(\'(\w+)\'/'),

            // Rules, markets and industries
            'legal.industries.applicability' => ApplicabilityMatrix::ANSWERS,
            'legal.industries.group' => [ActivityRequirements::BROUGHT, ActivityRequirements::REGARDLESS, ActivityRequirements::ELSEWHERE],
            'legal.industries.groupEmpty' => [ActivityRequirements::BROUGHT, ActivityRequirements::REGARDLESS],
            'legal.industries.reached' => RuleReach::MARKET_FACTS,
            'legal.industries.reason' => [ActivityCoverage::RULES_APPROVED, ActivityCoverage::NOT_APPROVED, ActivityCoverage::NOT_RESEARCHED],
            'legal.industries.standing' => BusinessScope::STANDINGS,
            'legal.law.expects' => RuleEvaluator::ANSWERS,
            'legal.law.pair_*' => LegalRuleMergeReview::STATUSES,
            'legal.law.verdict' => [CountryPackDryRun::PASSED, CountryPackDryRun::FAILED, 'outdated'],
            'legal.law.whose' => array_map(strtolower(...), self::written('Domain/Legal/Packs/PathToForce.php', '/Permissions::LEGAL_(\w+)/')),

            // Risks and cases
            'legal.case.contestDecision' => CaseVocabulary::CONTESTS_SOMETHING,
            'legal.case.sideWith' => CaseVocabulary::POSTURES,
            'legal.risk.actionState' => Task::STATES,
            'legal.risk.caseForumKind' => CaseVocabulary::FORUMS,
            'legal.risk.casePosture' => CaseVocabulary::POSTURES,
            'legal.risk.caseRiskLink' => CaseVocabulary::RISK_LINKS,
            'legal.risk.caseStage' => CaseVocabulary::STAGES,
            'legal.risk.caseType' => CaseVocabulary::TYPES,
            'legal.risk.closingWords.moved' => self::written('Domain/Legal/Risk/RiskClosure.php', '/\'(evidence|risk)\'[,;]/'),
            'legal.risk.determination' => RiskVocabulary::DETERMINATIONS,
            'legal.risk.determinationNote' => RiskVocabulary::DETERMINATIONS,
            'legal.risk.estimate.governedBy' => self::written('Domain/Legal/Risk/RiskConditions.php', '/, \'(the_d\w+|today)\'\]/'),
            'legal.risk.evidenceKind' => LegalRiskEvidence::KINDS,
            'legal.risk.likelihood' => RiskVocabulary::LIKELIHOODS,
            'legal.risk.penaltyBasis' => RiskVocabulary::PENALTY_BASES,
            'legal.risk.remediation' => RiskVocabulary::REMEDIATION_STATES,
            'legal.risk.rule.outcome' => RiskConditions::STATES,
            'legal.risk.rule.readOn' => array_diff(self::written('Domain/Legal/Risk/RiskConditions.php', '/, \'(the_d\w+|today)\'\]/'), ['the_date_it_was_due']),
            'legal.risk.rule.state' => RiskConditions::STATES,
            'legal.risk.severity' => RiskVocabulary::SEVERITIES,
            'legal.risk.source' => LegalFactKey::PROVENANCES,

            // Plans: new countries and scenarios
            'legal.expansion.changes' => self::kept(ExpansionProfile::class, 'DECLARED'),
            'legal.expansion.group' => self::written('Domain/Legal/Expansion/ExpansionDimension.php', '/\'group\' => \'(\w+)\'/'),
            'legal.expansion.next' => self::written(['Domain/Legal/Expansion/AskedFor.php', 'Domain/Legal/Expansion/PlaceRemarks.php'], '/\'kind\' => \'(\w+)\'/'),
            'legal.expansion.none' => [ExpansionDimension::TAXES, ExpansionDimension::RELIEFS, Unavailable::NOT_YET_MEASURED, Unavailable::NO_LEGAL_COVERAGE, Unavailable::NOT_PERMITTED],
            'legal.expansion.standing' => LegalFactKey::PROVENANCES,
            'legal.expansion.zone' => array_keys(Conditions::ZONES),
            'legal.scenario.applies' => RuleEvaluator::ANSWERS,
            'legal.scenario.effect.of' => [SupposedChange::COMPANY, SupposedChange::PLANNED, SupposedChange::UNNAMED, ScenarioEffect::GROUP],
            'legal.scenario.effect.paid' => [ScenarioCosts::ONE_OFF, ScenarioCosts::YEARLY],
            'legal.scenario.effect.rate' => [StatedRate::TYPED, StatedRate::ON_FILE],
            'legal.scenario.effect.statedBy' => [ScenarioCosts::BY_AUTHOR, ScenarioCosts::BY_RESEARCH, ScenarioCosts::BY_RULE],
            'legal.scenario.owed' => RuleEvaluator::ANSWERS,
            'legal.scenario.plan' => self::written('Domain/Legal/Simulation/LegalScenarioLibrary.php', '/\'state\' => \'(\w+)\'/'),
            'legal.scenario.standing' => self::written('Domain/Legal/Simulation/LegalScenarioLibrary.php', '/\'state\' => \'(\w+)\'/'),
            'legal.scenario.table.borneBy' => self::written('Domain/Legal/Simulation/HiringScenario.php', '/=> \'(employer|employee)\',/'),
            'legal.scenario.table.registers' => RuleEvaluator::ANSWERS,

            // Tax
            'legal.otherTax.chargedOn' => array_diff(TaxDomain::CHARGED, TaxType::ON_SALES),
            'legal.otherTax.tax' => TaxDomain::CHARGED,
            'legal.tax.appliesTo' => [...RuleEvaluator::ANSWERS, WithholdingRates::BY_PAYMENT],
            'legal.tax.attribute' => SaleAttribute::all(),
            'legal.tax.missing' => [TaxMissingData::BOOKS, TaxMissingData::TAX_LINES, TaxMissingData::EXCHANGE_RATE, TaxMissingData::APPROVED_RULE, TaxMissingData::SALES, TaxMissingData::LINE_KINDS, TaxMissingData::TAXES, TaxMissingData::REGISTRATION],
            'legal.tax.state' => [RateDecision::DECIDED, RateDecision::RELIEVED, RateDecision::NO_RULE_APPLIES, RateDecision::SEVERAL_RATES_APPLY, RateDecision::NOT_SETTLED],
            'legal.tax.treatment' => TaxRelief::TREATMENTS,
            'legal.taxEntry.credits.may' => LegalTaxCredit::ELIGIBILITIES,
            'legal.taxEntry.credits.mayLine' => LegalTaxCredit::ELIGIBILITIES,
            'legal.taxEntry.credits.paid' => LegalTaxCredit::TAXED_ON,
            'legal.taxRegister.evidence' => [TaxRegistrations::BORNE_OUT, TaxRegistrations::ANOTHER_IS_HELD, TaxRegistrations::NONE_IS_HELD, TaxRegistrations::NO_BOOKS],
            'legal.taxRegister.matters.state' => DomainCoverage::STATES,
            'legal.taxRegister.stands' => [TaxRegistrations::IN_FORCE, TaxRegistrations::NOT_YET, TaxRegistrations::ENDED, TaxRegistrations::NOT_ACTIVE],
            'legal.taxWork.alternatives' => self::written('Providers/Legal/TaxAlternatives.php', '/\[\'kind\' => \'(\w+)\', \'count\'/'),
            'legal.taxWork.kind' => RuleWorkings::KINDS,
        ];
    }

    #[Test]
    public function every_code_has_words_on_each_client_that_prints_it(): void
    {
        $clients = $this->clients();
        $checked = 0;
        $missing = [];

        foreach (self::families() as $family => $codes) {
            self::assertNotSame([], $codes, "nothing declares the codes of {$family}");
            $printed = false;

            foreach ($clients as $client => ['asked' => $asked, 'words' => $words]) {
                if (! isset($asked[self::whole($family)])) {
                    continue;
                }

                $printed = true;

                foreach ($codes as $code) {
                    $key = str_replace('*', $code, self::whole($family));
                    $checked++;

                    foreach ($words as $language => $said) {
                        if (trim($said[$key] ?? '') === '') {
                            $missing[] = "{$client}, {$language}: {$key}";
                        }
                    }
                }
            }

            self::assertTrue($printed, "no client prints {$family} any more, so its row can go");
        }

        self::assertGreaterThan(1500, $checked);
        self::assertSame([], $missing, 'these would be printed as the machine writes them');
    }

    #[Test]
    public function every_family_put_together_from_a_record_is_listed(): void
    {
        $listed = array_map(self::whole(...), [...array_keys(self::families()), ...self::CHOSEN_BY_THE_CLIENT]);
        $unknown = [];

        foreach ($this->clients() as $client => ['asked' => $asked]) {
            foreach ($asked as $family => $where) {
                if ($where['record'] !== null && ! in_array($family, $listed, true)) {
                    $unknown[] = "{$client}: {$family} in {$where['record']}";
                }
            }
        }

        self::assertSame([], $unknown, 'name the list these codes come from in families()');
    }

    /** The page of rights names each group of them, and a group that comes with a new part of the product is one more. */
    #[Test]
    public function every_group_of_permissions_has_a_name_on_both_clients(): void
    {
        $missing = [];

        foreach ($this->clients() as $client => ['words' => $words]) {
            foreach ($words as $language => $said) {
                foreach (array_unique(array_column(Permissions::catalogue(), 0)) as $group) {
                    if (trim($said['permissions.group.'.$group] ?? '') === '') {
                        $missing[] = "{$client}, {$language}: {$group}";
                    }
                }
            }
        }

        self::assertSame([], $missing);
    }

    /** What was found about a country is worded for the question it answers, on both clients. */
    #[Test]
    public function a_finding_about_a_country_has_words_for_every_answer(): void
    {
        $questions = [
            ExpansionDimension::FOREIGN_OWNERSHIP, ExpansionDimension::PERMITTED_ACTIVITIES,
            ExpansionDimension::RESIDENCE, ExpansionDimension::AUDIT_REQUIREMENTS,
        ];

        foreach ($this->clients() as $client => ['words' => $words]) {
            foreach ($questions as $question) {
                foreach (ExpansionDimension::OUTCOMES as $outcome) {
                    foreach ($words as $language => $said) {
                        self::assertNotSame('', trim($said["legal.expansion.answer.{$question}.{$outcome}"] ?? ''), "{$client}, {$language}: {$question} answered {$outcome}");
                    }
                }
            }
        }
    }

    private static function whole(string $family): string
    {
        return str_contains($family, '*') ? $family : $family.'.*';
    }

    /**
     * What a list that its class keeps to itself is made of, or one of several it keeps by name.
     *
     * @param  class-string  $class
     * @return list<string>
     */
    private static function kept(string $class, string $constant, ?string $name = null): array
    {
        $list = (array) (new ReflectionClassConstant($class, $constant))->getValue();
        $list = $name === null ? $list : (array) $list[$name];

        return array_map(strval(...), array_is_list($list) ? $list : array_keys($list));
    }

    /**
     * Codes that are written where they are sent and nowhere else.
     *
     * @param  string|list<string>  $files
     * @return list<string>
     */
    private static function written(string|array $files, string $pattern): array
    {
        $source = implode("\n", array_map(static fn (string $file): string => (string) file_get_contents(app_path($file)), (array) $files));
        preg_match_all($pattern, $source, $found);

        return array_values(array_unique(array_filter(array_merge(...array_slice($found, 1)))));
    }

    /**
     * Each client: the families its pages put together, and its words in both languages.
     *
     * @return array<string, array{asked: array<string, array{record: string|null}>, words: array<string, array<string, string>>}>
     */
    private function clients(): array
    {
        return [
            'web' => [
                'asked' => $this->asked(resource_path('js'), ['vue', 'js'], '/`((?:legal|metric|notifications)\.[\w.]*)\$\{([^`{}]*)\}([\w.]*)/', ['/i18n/', '/testing/', '.test.']),
                'words' => ['ar' => $this->webWords('ar'), 'en' => $this->webWords('en')],
            ],
            'phone' => [
                'asked' => $this->asked(base_path('../mobile/lib'), ['dart'], '/\'((?:legal|metric|notifications)\.[\w.]*)\$(?|\{((?:[^{}\n]|\{[^{}\n]*\})*)\}|(\w+))([\w.]*)\'/', ['/l10n/']),
                'words' => ['ar' => $this->phoneWords('_ar'), 'en' => $this->phoneWords('_en')],
            ],
        ];
    }

    /**
     * @param  list<string>  $kinds
     * @param  list<string>  $without
     * @return array<string, array{record: string|null}>
     */
    private function asked(string $root, array $kinds, string $pattern, array $without): array
    {
        $asked = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = $file->getPathname();

            if (! in_array($file->getExtension(), $kinds, true) || str_replace($without, '', $path) !== $path) {
                continue;
            }

            preg_match_all($pattern, (string) file_get_contents($path), $found, PREG_SET_ORDER);

            foreach ($found as [, $before, $code, $after]) {
                $family = $before.'*'.$after;
                $asked[$family] ??= ['record' => null];

                // A property or an index is read off a record. A bare name is the page's own, and so
                // is a choice between words that are written out.
                if (preg_match('/[\w\])]!?\??\.[a-z]|\w\)?!?\[/', $code) === 1 && preg_match('/^[^?]*\?[^?:]*\'[\w.]*\'\s*:\s*\'[\w.]*\'$/', trim($code)) !== 1) {
                    $asked[$family]['record'] ??= substr($path, strlen($root) + 1);
                }
            }
        }

        self::assertGreaterThan(100, count($asked), "few keys were found under {$root}, so it is not being read");

        return $asked;
    }

    /** @return array<string, string> */
    private function webWords(string $locale): array
    {
        $file = tempnam(sys_get_temp_dir(), 'words').'.mjs';
        file_put_contents($file, sprintf(
            "import dictionary from '%s';\nprocess.stdout.write(JSON.stringify(dictionary));",
            resource_path("js/i18n/{$locale}.js"),
        ));
        $json = (string) shell_exec('node '.escapeshellarg($file).' 2>/dev/null');
        @unlink($file);

        self::assertNotSame('', $json, "could not read {$locale}.js: is Node there?");

        // A count keeps its forms under the key, and the last of them serves every number.
        return collect(Arr::dot((array) json_decode($json, true, flags: JSON_THROW_ON_ERROR)))
            // A part of the strategic center that says nothing yet is an empty group, which is no word.
            ->reject(static fn (mixed $words): bool => $words === [])
            ->mapWithKeys(static fn (mixed $words, string $key): array => [(string) preg_replace('/\.other$/', '', $key) => (string) $words, $key => (string) $words])
            ->all();
    }

    /** @return array<string, string> */
    private function phoneWords(string $table): array
    {
        $source = (string) file_get_contents(base_path('../mobile/lib/l10n/strings.dart'));
        $from = (int) strpos($source, "const Map<String, String> {$table} = {");
        preg_match_all('/^ {2}\'([^\']+)\':\s*(\S.*)$/m', substr($source, $from, (int) strpos($source, "\n};", $from) - $from), $found);

        self::assertGreaterThan(1500, count($found[1]), "{$table} was not read");
        $words = array_combine($found[1], $found[2]);

        // The strategic center has a file for each of its parts, with a table for each language.
        foreach (glob(base_path('../mobile/lib/l10n/strategy/*.dart')) ?: [] as $file) {
            $source = (string) file_get_contents($file);
            $from = strpos($source, ucfirst(ltrim($table, '_')).' = {');

            if ($from !== false) {
                preg_match_all('/^ {2}\'([^\']+)\':\s*(\S.*)$/m', substr($source, $from, (int) strpos($source, '};', $from) - $from), $found);
                $words += array_combine($found[1], $found[2]);
            }
        }

        return $words;
    }
}
