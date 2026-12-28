<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\CompanyContext;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Registry\LegalRecords;
use App\Domain\Money\CurrencyPrecision;
use App\Http\Support\Requests\AboutPlans;
use App\Models\Approval;
use App\Models\ClosingException;
use App\Models\Company;
use App\Models\ComplianceNotice;
use App\Models\ConsolidationGroup;
use App\Models\CountryPackVersion;
use App\Models\CrossBorderDetermination;
use App\Models\LegalExchangeRateList;
use App\Models\LegalGovernanceActRegistration;
use App\Models\LegalObligationEvidence;
use App\Models\LegalObligationOverride;
use App\Models\LegalRiskFine;
use App\Models\LegalRuleMergeReview;
use App\Models\LegalSourceVersion;
use App\Models\LegalTaxBookEntry;
use App\Models\LegalTaxCredit;
use App\Models\LegalTaxLiabilityEvent;
use App\Models\LegalTaxPeriodResult;
use App\Models\LegalTaxProvision;
use App\Models\ProductRecallText;
use App\Models\TaxTreatyVersion;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * What a list of requests for approval says of each: the record it is about, whose it is, and the facts a
 * decision turns on. Read for all of them at once.
 *
 * The names are those this reader may have. The facts come out of what was asked, so they go only to
 * whoever may read the request itself.
 */
final readonly class RequestsInAList
{
    /** A version of something, a proof of it or a word about it is known by that thing: its kind, and where its number stands. */
    private const PART_OF = [
        CountryPackVersion::class => ['country_pack', 'country_pack_id'],
        LegalRuleMergeReview::class => ['country_pack', 'country_pack_id'],
        LegalSourceVersion::class => ['source', 'legal_source_id'],
        TaxTreatyVersion::class => ['treaty', 'tax_treaty_id'],
        LegalExchangeRateList::class => ['jurisdiction', 'jurisdiction_id'],
        LegalObligationEvidence::class => ['duty', 'legal_obligation_id'],
        LegalObligationOverride::class => ['duty', 'legal_obligation_id'],
        LegalRiskFine::class => ['risk', 'legal_risk_id'],
        LegalGovernanceActRegistration::class => ['governance_act', 'legal_governance_act_id'],
        ComplianceNotice::class => ['record', 'compliance_record_id'],
        ProductRecallText::class => ['recall', 'product_recall_id'],
        LegalTaxProvision::class => ['jurisdiction', 'jurisdiction_id'],
        LegalTaxCredit::class => ['jurisdiction', 'jurisdiction_id'],
        LegalTaxPeriodResult::class => ['jurisdiction', 'jurisdiction_id'],
        LegalTaxLiabilityEvent::class => ['jurisdiction', 'jurisdiction_id'],
        LegalTaxBookEntry::class => ['jurisdiction', 'jurisdiction_id'],
        CrossBorderDetermination::class => ['jurisdiction', 'jurisdiction_id'],
        ClosingException::class => ['closing', 'closing_period_id'],
    ];

    private const A_VERSION = [['version', 'typed', 'version_label'], ['from', 'day', 'effective_from']];

    private const A_FORM = [['version', 'typed', 'version'], ['from', 'day', 'effective_from']];

    private const A_CLOSE = [['period', 'days', 'period_start', 'period_end']];

    private const OF_STRATEGY = [['what', 'typed', 'title'], ['amount', 'money', 'budget', 'currency'], ['until', 'day', 'until']];

    private const A_RETURN = [['form', 'typed', 'form'], ['version', 'typed', 'version']];

    /**
     * What a decision turns on, as the request holds it: the word for it, how it is written, and where it stands.
     *
     * @var array<string, list<array{0: string, 1: string, 2: string, 3?: string}>>
     */
    private const TURNS_ON = [
        ApprovalOperation::PAYMENT_AUTHORISE => [['amount', 'money', 'amount', 'currency'], ['to', 'typed', 'pay_to'], ['due', 'day', 'due_on']],
        ApprovalOperation::PROCEDURE_PERFORM => [['what', 'typed', 'what'], ['with', 'typed', 'with_whom'], ['due', 'day', 'due_on']],
        ApprovalOperation::DOCUMENT_SHARE_EXTERNAL => [['to', 'typed', 'recipient'], ['until', 'day', 'until']],
        ApprovalOperation::CONTRACT_TEXT_APPROVE => [['what', 'code', 'kind', 'legal_contracts.kinds'], ['version', 'typed', 'version']],

        ApprovalOperation::RULE_ACTIVATE => self::A_VERSION,
        ApprovalOperation::COUNTRY_PACK_PUBLISH => self::A_VERSION,
        ApprovalOperation::SOURCE_ACCEPT => self::A_VERSION,
        ApprovalOperation::TREATY_ACTIVATE => self::A_VERSION,
        ApprovalOperation::SOURCE_CHANGE_ACCEPT => [['from', 'day', 'takes_effect_on']],
        ApprovalOperation::FILING_FORM_ADOPT => self::A_FORM,
        ApprovalOperation::TAXONOMY_ADOPT => self::A_FORM,
        ApprovalOperation::FILING_LAYOUT_ADOPT => self::A_FORM,

        ApprovalOperation::TAX_PROVISION_APPROVE => [['amount', 'money', 'amount', 'currency_code'], ['period', 'days', 'period_from', 'period_to']],
        ApprovalOperation::TAX_CREDIT_APPROVE => [['amount', 'money', 'amount', 'currency_code'], ['period', 'days', 'period_from', 'period_to']],
        ApprovalOperation::TAX_PERIOD_RESULT_APPROVE => [['amount', 'money', 'result', 'currency_code'], ['period', 'days', 'period_from', 'period_to']],
        ApprovalOperation::TAX_LIABILITY_RESOLVE => [['amount', 'money', 'amount', 'currency'], ['period', 'days', 'period_from', 'period_to']],
        ApprovalOperation::TAX_REGISTRATION_CHANGE => [['from', 'day', 'effective_on']],
        ApprovalOperation::TAX_REGISTER_SWITCH => [['what', 'code', 'module', 'legal_modules.name']],
        ApprovalOperation::TAX_SETTINGS_CHANGE => [['what', 'typed', 'tax']],
        // What is in it stays in the books, for the same reason.
        ApprovalOperation::OWN_BOOKS_RECORD => [['what', 'code', 'kind', 'legal_books.kinds'], ['period', 'days', 'covers_from', 'covers_to']],
        ApprovalOperation::OWN_BOOKS_COMPLETE => [['period', 'days', 'month_from', 'month_to']],
        ApprovalOperation::CLOSING_REVIEW => self::A_CLOSE,
        ApprovalOperation::CLOSING_APPROVE => self::A_CLOSE,
        ApprovalOperation::CLOSING_COUNTERSIGN => self::A_CLOSE,
        ApprovalOperation::CLOSING_REOPEN => self::A_CLOSE,
        ApprovalOperation::CLOSING_EXCEPTION => [...self::A_CLOSE, ['until', 'day', 'until']],
        ApprovalOperation::FILING_REVIEW => self::A_RETURN,
        ApprovalOperation::FILING_APPROVE => self::A_RETURN,
        ApprovalOperation::FILING_SUBMIT_EXTERNAL => self::A_RETURN,

        // Its amounts are not in the request, because not everybody who reads the list may see them.
        ApprovalOperation::RISK_FINE_LOWER => [['on', 'day', 'decided_on']],
        ApprovalOperation::EVIDENCE_ACCEPT => [['on', 'day', 'occurred_on']],
        ApprovalOperation::STATUS_OVERRIDE => [['until', 'day', 'until']],
        ApprovalOperation::WORKFLOW_STEP_APPROVE => [['what', 'typed', 'title']],
        ApprovalOperation::PRODUCT_CLAIM_DECIDE => [['what', 'typed', 'claim']],
        ApprovalOperation::GOVERNANCE_ACT_RECORD => [['on', 'day', 'decided_on']],
        ApprovalOperation::ADVISER_ENGAGE => [['who', 'typed', 'adviser'], ['until', 'day', 'until']],
        ApprovalOperation::GUARDRAIL_RELEASE => [['what', 'code', 'operation', 'guardrails.operation']],

        ApprovalOperation::CONSOLIDATION_STRUCTURE_APPROVE => self::A_FORM,
        ApprovalOperation::CONSOLIDATION_POLICY_APPROVE => self::A_FORM,
        ApprovalOperation::CONSOLIDATION_CHART_APPROVE => self::A_FORM,
        ApprovalOperation::CONSOLIDATION_ADJUSTMENT_APPROVE => [['from', 'day', 'effective_on']],

        ApprovalOperation::PLANNED_CASH_APPROVE => [['what', 'typed', 'label'], ['amount', 'money', 'amount', 'currency'], ['on', 'day', 'expected_on']],
        ApprovalOperation::EXPENSE_KIND_APPROVE => [['from', 'day', 'valid_from']],
        ApprovalOperation::STRATEGY_PLAN_APPROVE => self::OF_STRATEGY,
        ApprovalOperation::STRATEGY_DECISION_APPROVE => self::OF_STRATEGY,
        ApprovalOperation::STRATEGY_OPPORTUNITY_ADVANCE => self::OF_STRATEGY,
        ApprovalOperation::STRATEGY_SCORE_MODEL_CHANGE => self::OF_STRATEGY,
        ApprovalOperation::STRATEGY_OFFICER_MANDATE => self::OF_STRATEGY,
        ApprovalOperation::RESEARCH_BUDGET_APPROVE => self::OF_STRATEGY,
        ApprovalOperation::WORKFORCE_BUDGET_RAISE => self::OF_STRATEGY,
        ApprovalOperation::ENTERPRISE_AUTHORITY_APPROVE => [['what', 'code', 'fact', 'enterprise_trust.facts'], ['what', 'code', 'dataset', 'enterprise_facts.datasets'], ['from', 'day', 'from'], ['version', 'typed', 'version']],
        ApprovalOperation::ENTERPRISE_PLAN_APPROVE => [['what', 'typed', 'name'], ['version', 'typed', 'version']],
        ApprovalOperation::ENTERPRISE_PROCEDURE_APPROVE => [['what', 'code', 'kind', 'enterprise_keep.kinds_of_procedure'], ['number', 'typed', 'number'], ['version', 'typed', 'version']],
        ApprovalOperation::ENTERPRISE_CONNECTOR_APPROVE => [['what', 'named', 'names'], ['version', 'typed', 'version']],
        ApprovalOperation::ENTERPRISE_ASKING_BUDGET => [['what', 'typed', 'title'], ['amount', 'money', 'amount', 'currency']],
        ApprovalOperation::ENTERPRISE_PROCESS_AGREE => [['what', 'code', 'process', 'enterprise_ops.processes'], ['what', 'typed', 'name'], ['measure', 'code', 'measure', 'enterprise_ops.measures'], ['version', 'typed', 'version']],
        ApprovalOperation::ENTERPRISE_BUDGET_APPROVE => [['what', 'code', 'scope', 'enterprise_plan.scopes'], ['version', 'typed', 'version']],
        ApprovalOperation::ENTERPRISE_PROJECT_PLAN_APPROVE => [['what', 'typed', 'project_name'], ['version', 'typed', 'version']],
        ApprovalOperation::ENTERPRISE_COST_RULE_CHANGE => [['what', 'code', 'kind', 'enterprise_tech.rules.kinds'], ['version', 'typed', 'version']],
        ApprovalOperation::ENTERPRISE_IMPROVEMENT_APPROVE => [['what', 'code', 'cause', 'enterprise_assure.causes'], ['what', 'typed', 'title'], ['amount', 'money', 'to', 'currency']],
        ApprovalOperation::ENTERPRISE_LEAK_ACCEPT => [['what', 'code', 'title', 'enterprise_assure.kinds'], ['amount', 'money', 'exposure', 'currency']],
        ApprovalOperation::ENTERPRISE_CASE_ACCEPT => [['what', 'code', 'title', 'enterprise_ties.kinds'], ['amount', 'money', 'difference', 'currency']],
        ApprovalOperation::ENTERPRISE_TIE_DECIDE => [['what', 'code', 'title', 'enterprise_ties.pairs'], ['amount', 'money', 'amount', 'currency']],
        ApprovalOperation::ENTERPRISE_TERM_VERIFY => [['number', 'typed', 'term'], ['version', 'typed', 'version']],
        ApprovalOperation::ENTERPRISE_PRICE_RULE_CHANGE => [['what', 'code', 'kind', 'enterprise_commerce.rules.kinds'], ['version', 'typed', 'version']],
        ApprovalOperation::ENTERPRISE_TOLERANCE_CHANGE => [['what', 'code', 'title', 'enterprise_ties.kinds'], ['version', 'typed', 'version']],
        ApprovalOperation::ENTERPRISE_SUPPLY_RULE_CHANGE => [['what', 'code', 'kind', 'enterprise_supply.rules.kinds'], ['version', 'typed', 'version']],
        ApprovalOperation::WORKFORCE_VERSION_APPROVE => [['version', 'typed', 'version']],
        ApprovalOperation::WORKFORCE_GRANT_GIVE => [['what', 'typed', 'purpose'], ['until', 'day', 'ends_at']],
        ApprovalOperation::WORKFORCE_WORK_APPROVE => [['version', 'typed', 'plan']],
        ApprovalOperation::WORKFORCE_LESSON_ADOPT => [['what', 'typed', 'title']],
        ApprovalOperation::WORKFORCE_PLAN_START => [['what', 'typed', 'purpose']],
        ApprovalOperation::WORKFORCE_DELIVERABLE_ACCEPT => [['what', 'typed', 'purpose']],
        ApprovalOperation::STRATEGY_GUARDIAN_CHANGE => self::OF_STRATEGY,
        ApprovalOperation::STRATEGY_REMEDY_APPROVE => self::OF_STRATEGY,

        ApprovalOperation::REORDER_APPROVE => [['what', 'typed', 'product'], ['quantity', 'measured', 'quantity', 'unit']],
    ];

    /** Longer than this and a line of a list is not a line any more. The request itself has the whole of it. */
    private const A_LINE = 120;

    public function __construct(
        private RecordNames $names,
        private CompanyContext $companies,
    ) {}

    /**
     * @param  iterable<Approval>  $requests
     * @param  array<int, ?Model>  $records  what each is about (`RequestedRecords::recordsOf()`)
     * @param  callable(Approval): bool  $mayRead  whether this reader may read what one asks
     * @return array<int, array{about: array{en: string, ar: string}|null, whose: array{en: string, ar: string}|null, turns_on: list<array<string, mixed>>}> by request
     */
    public function of(iterable $requests, array $records, ?User $reader, callable $mayRead): array
    {
        if ($reader === null) {
            return [];
        }

        [$asked, $about] = [['entity' => []], []];

        foreach ($requests as $one) {
            $about[(int) $one->id] = $named = self::knownBy($records[(int) $one->id] ?? null);

            if ($named !== null) {
                $asked[$named[0]][] = $named[1];
            }
            if ($one->legal_entity_id !== null) {
                $asked['entity'][] = (int) $one->legal_entity_id;
            }
        }

        $names = [];
        foreach ($asked as $kind => $ids) {
            $names[$kind] = $this->names->of($kind, $ids, $reader);
        }

        $companies = $this->companiesNamed($requests);
        $groups = self::groupsNamed($requests);
        $said = [];

        foreach ($requests as $one) {
            [$kind, $id] = $about[(int) $one->id] ?? [null, null];
            $whose = $names['entity'][(int) $one->legal_entity_id] ?? null;
            $company = $companies[(int) $one->company_id] ?? null;

            $said[(int) $one->id] = [
                // Of an entity itself nothing more is said than whose it is.
                'about' => $kind === null || $kind === 'entity' ? null : self::both($names[$kind][$id] ?? null, $kind, $id),
                'whose' => match (true) {
                    $whose !== null && $whose['title'] !== null => ['en' => $whose['title'], 'ar' => (string) ($whose['title_ar'] ?? $whose['title'])],
                    $company !== null => ['en' => $company, 'ar' => $company],
                    default => $groups[(int) $one->consolidation_group_id] ?? null,
                },
                'turns_on' => $mayRead($one) ? self::factsOf($one) : [],
            ];
        }

        return $said;
    }

    /**
     * @param  iterable<Approval>  $requests
     * @return array<int, array{en: string, ar: string}> the groups of companies this reader may open
     */
    private static function groupsNamed(iterable $requests): array
    {
        $ids = [];

        foreach ($requests as $one) {
            $ids[] = $one->consolidation_group_id;
        }

        return array_filter($ids) === [] ? [] : ConsolidationGroup::query()->findMany(array_unique(array_filter($ids)))
            ->mapWithKeys(static fn (ConsolidationGroup $group): array => [(int) $group->id => ['en' => $group->name('en'), 'ar' => $group->name('ar')]])->all();
    }

    /** @return array{0: string, 1: int}|null the kind and the number of what somebody would call it by */
    private static function knownBy(?Model $record): ?array
    {
        if ($record === null) {
            return null;
        }

        [$kind, $column] = self::PART_OF[$record::class] ?? [LegalRecords::keyOf($record), $record->getKeyName()];
        $id = $kind === null ? null : ($record->getAttributes()[$column] ?? null);

        return $id === null ? null : [$kind, (int) $id];
    }

    /**
     * A record by its name, or by its number for a reader who may not have the name.
     *
     * @param  array{title: ?string, title_ar: ?string, to: ?string}|null  $named
     * @return array{en: string, ar: string}|null
     */
    private static function both(?array $named, string $kind, int $id): ?array
    {
        return match (true) {
            $named === null => null,
            $named['title'] !== null => ['en' => $named['title'], 'ar' => (string) ($named['title_ar'] ?? $named['title'])],
            default => [
                'en' => (string) __('legal.approval_about_number', ['what' => LegalRecords::get($kind)->label, 'number' => (string) $id], 'en'),
                'ar' => (string) __('legal.approval_about_number', ['what' => LegalRecords::get($kind)->labelAr, 'number' => (string) $id], 'ar'),
            ],
        };
    }

    /** @return list<array<string, mixed>> */
    private static function factsOf(Approval $request): array
    {
        $payload = (array) $request->payload;
        $facts = [];

        foreach (self::TURNS_ON[(string) $request->operation] ?? [] as $fact) {
            [$word, $how, $key] = $fact;
            $value = $payload[$key] ?? null;
            $with = isset($fact[3]) && $how !== 'code' ? ($payload[$fact[3]] ?? null) : null;

            $written = match ($how) {
                // Goods that do not agree are counted in pieces, which are no money.
                'money' => is_numeric($value) && is_string($with) && preg_match('/^[A-Z]{3}$/', $with) === 1
                    ? ['amount' => (string) $value, 'currency' => $with, 'decimals' => CurrencyPrecision::for($with)] : null,
                'day' => is_string($value) && $value !== '' ? ['on' => substr($value, 0, 10)] : null,
                'days' => is_string($value) && is_string($with) ? ['from' => substr($value, 0, 10), 'to' => substr($with, 0, 10)] : null,
                'code' => is_string($value) ? ['text' => self::called((string) $fact[3], $value)] : null,
                'measured' => ($measured = AboutPlans::measured($value, $with)) === null ? null : ['text' => self::typed($measured)],
                'named' => is_string($value['en'] ?? null) && is_string($value['ar'] ?? null) ? ['text' => ['en' => self::typed($value['en'])['en'], 'ar' => self::typed($value['ar'])['ar']]] : null,
                default => is_scalar($value) && trim((string) $value) !== '' ? ['text' => self::typed((string) $value)] : null,
            };

            if ($written !== null) {
                $facts[] = ['what' => $word, 'kind' => $how === 'named' ? 'typed' : $how, ...$written];
            }
        }

        return $facts;
    }

    /** What somebody wrote, on one line, in the language they wrote it in. @return array{en: string, ar: string} */
    private static function typed(string $text): array
    {
        $line = mb_strimwidth((string) preg_replace('/\s+/u', ' ', trim($text)), 0, self::A_LINE, '…');

        return ['en' => $line, 'ar' => $line];
    }

    /** Looked up in the list and not by its path, because the codes have dots of their own. @return array{en: string, ar: string} */
    private static function called(string $list, string $code): array
    {
        $said = [];

        foreach (['en', 'ar'] as $language) {
            $words = __($list, [], $language);
            $said[$language] = is_array($words) && is_string($words[$code] ?? null) ? $words[$code] : $code;
        }

        return $said;
    }

    /**
     * @param  iterable<Approval>  $requests
     * @return array<int, string> by number, those this reader may have the name of
     */
    private function companiesNamed(iterable $requests): array
    {
        $ids = [];
        foreach ($requests as $one) {
            $ids[] = (int) $one->company_id;
        }
        $ids = array_values(array_intersect(array_unique(array_filter($ids)), $this->companies->nameableCompanyIds()));

        return $ids === [] ? [] : Company::query()->whereKey($ids)->pluck('name', 'id')->map(strval(...))->all();
    }
}
