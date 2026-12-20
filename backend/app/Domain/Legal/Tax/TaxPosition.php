<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\Money;
use App\Domain\Money\MoneySum;
use App\Models\Invoice;
use App\Models\LegalEntity;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * What one legal entity's tax position was over one period — V4 §10 and §12, and the first half
 * of M4's acceptance: *"recorded versus estimated tax separated, unknowns visible, approved rule
 * versions reproducible."*
 *
 * Three figures and a gap, and the whole design is about what is **not** allowed to happen
 * between them.
 *
 * | | Where it comes from | What it is |
 * |---|---|---|
 * | collected | `invoice_taxes` on customer documents | a fact Odoo posted |
 * | paid | `invoice_taxes` on supplier documents | a fact Odoo posted |
 * | net | collected less paid | arithmetic on two facts |
 * | estimated | an approved rule version's rate, applied to the recorded base | an interpretation |
 *
 * **The recorded figures and the estimate are never substituted for one another.** Where no
 * approved rule states a rate, the estimate is unavailable and the recorded tax stands alone —
 * the platform does not fall back to the rate the business happens to have been charging, which
 * would be the recorded figure wearing an estimate's name, nor to a standard rate for the
 * country, which §11 forbids in as many words. And where the estimate is unavailable, the
 * difference between them is unavailable too: not the recorded figure on its own, which would
 * report the whole of it as a discrepancy, and not nought, which would report an agreement
 * nobody tested.
 *
 * **Nothing here is stored.** A tax position computed last night and read this morning is a
 * figure about a mirror that has moved, and the first time it disagrees with the ledger the
 * owner has two numbers and no way to tell which is the business. It is derived per request, as
 * the Control Tower is, and for the same reason.
 *
 * ## Which companies are counted, and which are not
 *
 * Only companies linked to the entity with `link_state = 'verified'`. A proposed link is somebody
 * or something saying a company probably belongs to this entity, and attributing tax on a
 * probably is how a figure becomes evidence in the wrong file. The count of companies left out
 * for that reason travels with the answer, because a figure over three of five companies that
 * does not say so is a figure that will be read as covering all five.
 *
 * ## Which rate, where there are several
 *
 * A jurisdiction usually states more than one — standard, reduced, zero. Which one a given sale
 * falls under is decided by {@see RateDecision}, which evaluates each rate rule's own approved
 * applicability expression against what the mirror records about the goods. **Nothing here picks
 * the first, the highest, or the most common**: a guessed tax liability is the single most
 * dangerous number this product could print, so sales no rule covers, sales several disagreeing
 * rules cover, and sales a rule could not answer are each left out of the estimate and published
 * as base it does not cover.
 *
 * ## Two bases, from two sources, and they are not the same figure
 *
 * `taxable_base` is read from `invoice_taxes`: the base Odoo's own tax rows were computed on,
 * which exists only where a tax applied. `sales_base` is read from the sale lines themselves and
 * covers the sale whether a tax was charged on it or not. The estimate is built on the second,
 * because a line that should have borne the standard rate and bore nothing is exactly the
 * discrepancy this engine exists to surface and it has no `invoice_taxes` row at all. §11 asks
 * for recorded tax to be reconciled "separately from modeled statutory liability", and a reader
 * comparing the two is owed the knowledge that a difference can come from either side.
 */
final class TaxPosition
{
    /** The rule kinds that can state a rate. An exemption narrows one; it does not create one. */
    private const RATE_KINDS = [RuleOutcome::RATE];

    /**
     * A figure Odoo posted, as opposed to one this platform worked out.
     *
     * `Metric::isAvailable()` is true of an estimate as well, and the whole point of this class is
     * that the two are not interchangeable — so every place that needs "a recorded figure" asks
     * for exactly that, and an estimate arriving where a record was expected is caught rather
     * than silently folded in.
     */
    private static function isRecorded(Metric $metric): bool
    {
        return $metric->state === Metric::OK;
    }

    /**
     * A figure this reader may not see, named rather than dropped.
     *
     * §4's rule about coverage applies to money too: a figure absent from a payload reads as a
     * figure that is nought, so every figure is returned and the ones that are withheld say which
     * grant would open them.
     */
    private static function withheld(string $permission): Metric
    {
        return Metric::unavailable(
            Unavailable::NOT_PERMITTED,
            'This figure needs the '.$permission.' permission.',
            ['permission' => $permission],
            'يتطلب هذا الرقم صلاحية '.$permission.'.',
        );
    }

    public function __construct(
        private readonly RulesInForce $rules = new RulesInForce,
        private readonly RateDecision $decision = new RateDecision,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function for(LegalEntity $entity, string $from, string $to, TaxDisclosure $disclosure): array
    {
        $companies = $this->verifiedCompanies($entity);
        $proposed = $this->proposedCompanyCount($entity);
        $currency = $this->currencyFor($entity, $companies);

        $collected = $this->recorded($companies, $from, $to, Invoice::CUSTOMER_TYPES, $currency);
        $paid = $this->recorded($companies, $from, $to, Invoice::SUPPLIER_TYPES, $currency);
        $base = $this->recordedBase($companies, $from, $to, Invoice::CUSTOMER_TYPES, $currency);

        $rates = $this->ratesInForce($entity, $to);
        $decision = $this->decision->over($companies, $from, $to, $rates['versions'], $currency);
        $classified = $this->classified($decision, $currency);
        $estimated = $this->estimate($classified, $rates, $decision, $currency);

        // Withheld at the end rather than skipped at the start, so that a reader holding one half
        // still gets the other's shape: the basis counts, the rules in force and the reasons a
        // shape was not settled are the same answer whoever is asking.
        if (! $disclosure->recorded) {
            $collected = self::withheld('finance.view_tax');
            $paid = self::withheld('finance.view_tax');
            $base = self::withheld('finance.view_tax');
            $classified['total'] = self::withheld('finance.view_tax');
            $classified['covered'] = self::withheld('finance.view_tax');
            $classified['uncovered'] = self::withheld('finance.view_tax');
        }

        return [
            'entity' => [
                'id' => (int) $entity->id,
                'name' => (string) $entity->name,
                'country_code' => (string) $entity->country_code,
            ],
            'period' => ['from' => $from, 'to' => $to],
            'currency' => $currency,
            'figures' => [
                'tax_collected' => $collected,
                'tax_paid' => $paid,
                'tax_net' => $disclosure->recorded
                    ? $this->net($collected, $paid, $currency)
                    : self::withheld('finance.view_tax'),
                'taxable_base' => $base,
                'sales_base' => $classified['total'],
                'base_at_a_decided_rate' => $classified['covered'],
                'base_without_a_decided_rate' => $classified['uncovered'],
                'tax_estimated' => $disclosure->modelled ? $estimated : self::withheld('legal.view_financial_exposure'),
                // The gap needs both halves. A reader allowed only one of them cannot be shown it,
                // and the reason says which grant is missing rather than reporting the two figures
                // as incomparable — which would be true of the figures and false of the reader.
                'estimate_difference' => match (true) {
                    ! $disclosure->modelled => self::withheld('legal.view_financial_exposure'),
                    ! $disclosure->recorded => self::withheld('finance.view_tax'),
                    default => $this->difference($estimated, $collected, $classified, $currency),
                },
            ],
            // What the figures were computed over, so a reader can tell a complete answer from a
            // narrow one. §4's control tower publishes its denominator for the same reason.
            'basis' => [
                'companies_counted' => count($companies),
                'companies_excluded_unverified' => $proposed,
                // Every percentage rate in force, whether or not it decided anything. §33 asks an
                // approved rule version's calculations to be reproducible, and a reader checking
                // this period needs to know which rules were asked, not only which answered.
                'rates_in_force' => array_map(
                    static fn (array $rate): array => [
                        'rule_key' => $rate['key'],
                        'rule_version_id' => $rate['version_id'],
                        'rate' => $rate['rate'],
                    ],
                    $rates['rates'],
                ),
                'sale_attributes_read' => $decision['attributes_read'],
                'sale_shapes' => $decision['signatures'],
                'sale_shapes_decided' => $classified['decided'],
                'sale_shapes_undecided' => $classified['undecided'],
                'undecided_by_reason' => $classified['by_reason'],
            ],
            // The group-by-group answer, which is what makes the estimate checkable: each distinct
            // shape of sale, what the rules said about it, and the gaps behind any that were not
            // settled. It is a decomposition of the ledger — the goods, the customers, the amounts
            // — so it costs the same grant the recorded figures do, and the refusal is a state
            // rather than an absence.
            'classification' => $disclosure->recorded
                ? ['state' => 'ok', 'reason' => null, 'reason_ar' => null, 'shapes' => $classified['groups']]
                : [
                    'state' => 'not_permitted',
                    'reason' => 'Seeing which goods fell under which rate needs permission to view tax.',
                    'reason_ar' => 'يتطلب عرض السلع التي خضعت لكل نسبة صلاحية عرض الضريبة.',
                    'shapes' => [],
                ],
        ];
    }

    /**
     * The companies whose books are this entity's, and only those.
     *
     * @return list<int>
     */
    private function verifiedCompanies(LegalEntity $entity): array
    {
        return DB::table('legal_entity_companies')
            ->where('legal_entity_id', $entity->id)
            ->where('link_state', 'verified')
            ->distinct()
            ->pluck('company_id')
            ->map(intval(...))
            ->values()
            ->all();
    }

    /** Linked but not verified: counted, named as excluded, and never summed. */
    private function proposedCompanyCount(LegalEntity $entity): int
    {
        return DB::table('legal_entity_companies')
            ->where('legal_entity_id', $entity->id)
            ->where('link_state', 'proposed')
            ->distinct()
            ->count('company_id');
    }

    /**
     * The currency this position is stated in.
     *
     * The entity's own functional currency where it has one — a legal entity files in the currency
     * of its jurisdiction, not in whichever currency its Odoo company happens to keep books in.
     * Where it has none, the company currency of its companies, but only if they agree: adding
     * dinars to dirhams because both are "the company currency" is the error this falls back
     * through rather than into.
     */
    private function currencyFor(LegalEntity $entity, array $companies): ?string
    {
        $declared = $entity->functional_currency;

        if (is_string($declared) && $declared !== '') {
            return strtoupper($declared);
        }

        if ($companies === []) {
            return null;
        }

        $currencies = DB::table('companies')
            ->whereIn('id', $companies)
            ->distinct()
            ->pluck('currency_code')
            ->filter()
            ->map(static fn ($code): string => strtoupper((string) $code))
            ->unique()
            ->values();

        return $currencies->count() === 1 ? (string) $currencies->first() : null;
    }

    /**
     * Tax Odoo actually posted, over these document types, summed into one currency.
     *
     * `removed_at` is excluded and only posted documents count, for the reason the rest of the
     * platform excludes them: a draft is somebody's unfinished work and a removed row is one Odoo
     * no longer has. The sign column carries a credit note's direction, so a refund reduces the
     * tax collected rather than adding to it.
     *
     * @param  list<int>  $companies
     * @param  list<string>  $moveTypes
     */
    private function recorded(array $companies, string $from, string $to, array $moveTypes, ?string $currency): Metric
    {
        return $this->sum('t.tax_amount_company', $companies, $from, $to, $moveTypes, $currency);
    }

    /**
     * The base those taxes were charged on — what an estimate would be applied to.
     *
     * @param  list<int>  $companies
     * @param  list<string>  $moveTypes
     */
    private function recordedBase(array $companies, string $from, string $to, array $moveTypes, ?string $currency): Metric
    {
        return $this->sum('t.base_amount_company', $companies, $from, $to, $moveTypes, $currency);
    }

    /**
     * @param  list<int>  $companies
     * @param  list<string>  $moveTypes
     */
    private function sum(string $column, array $companies, string $from, string $to, array $moveTypes, ?string $currency): Metric
    {
        if ($companies === []) {
            return Metric::unavailable(
                Unavailable::NO_COMPANY_IN_SCOPE,
                'No company is linked to this legal entity with a verified link.',
                [],
                'لا شركة مرتبطة بهذا الكيان القانوني برابط موثَّق.',
            );
        }

        if ($currency === null) {
            return Metric::unavailable(
                Unavailable::MISSING_EXCHANGE_RATE,
                'This entity states no functional currency and its companies do not agree on one, so these figures cannot be added together.',
                [],
                'لا يحدّد هذا الكيان عملة تشغيلية ولا تتفق شركاته على واحدة، فلا يمكن جمع هذه الأرقام.',
            );
        }

        $rows = DB::table('invoice_taxes as t')
            ->whereIn('t.company_id', $companies)
            ->whereNull('t.removed_at')
            ->whereIn('t.move_type', $moveTypes)
            ->where('t.move_state', 'posted')
            ->whereNotNull('t.invoice_date')
            ->whereBetween('t.invoice_date', [$from, $to])
            ->selectRaw(
                'coalesce(t.company_currency_code, t.currency_code) as code, t.invoice_date, '
                ."sum({$column} * t.sign) as amount"
            )
            ->groupBy('code', 't.invoice_date')
            ->get();

        $sum = new MoneySum($currency, CurrencyConverter::make());

        foreach ($rows as $row) {
            $sum->add(
                (string) $row->amount,
                (string) $row->code,
                CarbonImmutable::parse((string) $row->invoice_date),
            );
        }

        if (! $sum->isComplete()) {
            return Metric::unavailable(
                Unavailable::MISSING_EXCHANGE_RATE,
                $sum->failureSummary(),
                [],
                null,
            );
        }

        return Metric::ok($sum->total(), ['contributions' => $sum->contributions()]);
    }

    /**
     * Collected less paid: what the entity owes the authority on these records.
     *
     * Arithmetic on two figures, so it exists exactly where both do. Where either is unavailable
     * this is too — a net computed from one side is the one side, mislabelled.
     */
    private function net(Metric $collected, Metric $paid, ?string $currency): Metric
    {
        if (! self::isRecorded($collected) || ! self::isRecorded($paid) || $currency === null) {
            return Metric::unavailable(
                Unavailable::NOTHING_TO_COMPARE,
                'The net is collected tax less tax paid, and one of the two is not available.',
                [],
                'الصافي هو الضريبة المحصَّلة ناقص الضريبة المدفوعة، وأحدهما غير متاح.',
            );
        }

        // `Money` and not a bare `BigDecimal`. A metric holding a decimal serialises the digits
        // and nothing else — no currency code and no scale — so the screen printed a tax figure
        // with no currency beside it and at the engine's six-place working precision. Money
        // rounds to the currency's own scale at the edge, which is where the rounding belongs.
        return Metric::ok(
            Money::of(
                BigDecimal::of($collected->decimal())->minus(BigDecimal::of($paid->decimal())),
                $currency,
            ),
        );
    }

    /**
     * Every approved percentage rate in force for this entity's jurisdiction, or why there is none.
     *
     * The rule versions go to {@see RateDecision}, which asks each of them about each shape of
     * sale; the flattened list travels in the basis so a reader can see which rules were asked.
     * A jurisdiction that states none is a different answer from one whose rates could not be
     * matched to the goods, and the two are not merged.
     *
     * @return array{
     *     versions: list<array{0: LegalRule, 1: LegalRuleVersion}>,
     *     rates: list<array{key: string, version_id: int, rate: string}>,
     *     problem: ?string,
     *     problem_ar: ?string,
     * }
     */
    private function ratesInForce(LegalEntity $entity, string $on): array
    {
        $jurisdiction = $entity->jurisdiction_id;

        if ($jurisdiction === null) {
            return [
                'versions' => [],
                'rates' => [],
                'problem' => 'This legal entity names no jurisdiction, so no rule applies to it.',
                'problem_ar' => 'لا يحدّد هذا الكيان القانوني ولاية قضائية، فلا تنطبق عليه قاعدة.',
            ];
        }

        $versions = $this->rules->forJurisdiction((int) $jurisdiction, $on, self::RATE_KINDS);
        $rates = [];

        foreach ($versions as [$rule, $version]) {
            $outcome = (array) ($version->outcome ?? []);

            // A percentage and nothing else. A rate stated in days or in a count is a real rule
            // about something this figure is not, and applying it to money would be nonsense
            // computed confidently.
            if (($outcome['unit'] ?? null) !== 'percent' || ! isset($outcome['rate'])) {
                continue;
            }

            $rates[] = [
                'key' => (string) $rule->key,
                'version_id' => (int) $version->id,
                'rate' => (string) $outcome['rate'],
            ];
        }

        return [
            'versions' => $versions,
            'rates' => $rates,
            'problem' => $rates === []
                ? 'No approved rule states a percentage rate for this jurisdiction over this period.'
                : null,
            'problem_ar' => $rates === []
                ? 'لا توجد قاعدة معتمدة تنصّ على نسبة مئوية لهذه الولاية القضائية في هذه الفترة.'
                : null,
        ];
    }

    /**
     * The sale base split into what a rate was settled on and what was not.
     *
     * A group counts as covered only when a rate was decided **and** its base is a recorded
     * figure: a group whose currencies could not be summed has no base to apply a rate to, and
     * treating it as covered would put a rate on nothing and call the result tax.
     *
     * The uncovered total is itself a figure that must not be guessed. Where any uncovered
     * group's base is unavailable, the uncovered total is unavailable too — reporting only the
     * part that could be summed would understate exactly the quantity a reader is checking.
     *
     * @param  array{groups: list<array<string, mixed>>, attributes_read: list<string>, signatures: int, problem: ?string, problem_ar: ?string}  $decision
     * @return array{
     *     total: Metric, covered: Metric, uncovered: Metric,
     *     decided: int, undecided: int, by_reason: array<string, int>,
     *     groups: list<array<string, mixed>>, covered_rates: list<array<string, mixed>>,
     * }
     */
    private function classified(array $decision, ?string $currency): array
    {
        $total = BigDecimal::zero();
        $covered = BigDecimal::zero();
        $uncovered = BigDecimal::zero();
        $decided = 0;
        $undecided = 0;
        $byReason = [];
        $groups = [];
        $coveredRates = [];
        $totalWhole = true;
        $uncoveredWhole = true;

        foreach ($decision['groups'] as $group) {
            /** @var Metric $base */
            $base = $group['base'];
            $isCovered = $group['state'] === RateDecision::DECIDED && self::isRecorded($base);

            if ($base->isAvailable()) {
                $total = $total->plus(BigDecimal::of($base->decimal()));
            } else {
                $totalWhole = false;
            }

            if ($isCovered) {
                $decided++;
                $covered = $covered->plus(BigDecimal::of($base->decimal()));
                $coveredRates[] = [
                    'rule_key' => $group['rule_key'],
                    'rule_version_id' => $group['rule_version_id'],
                    'rate' => $group['rate'],
                    'base' => (string) $base->decimal(),
                    'lines' => $group['lines'],
                ];
            } else {
                $undecided++;
                $reason = $group['state'] === RateDecision::DECIDED
                    ? Unavailable::MISSING_EXCHANGE_RATE
                    : (string) $group['state'];
                $byReason[$reason] = ($byReason[$reason] ?? 0) + 1;

                if ($base->isAvailable()) {
                    $uncovered = $uncovered->plus(BigDecimal::of($base->decimal()));
                } else {
                    $uncoveredWhole = false;
                }
            }

            $groups[] = [
                'attributes' => $group['attributes'],
                'lines' => $group['lines'],
                'base' => $base,
                'state' => $group['state'],
                'rule_key' => $group['rule_key'],
                'rule_version_id' => $group['rule_version_id'],
                'rate' => $group['rate'],
                'agreed_with' => $group['agreed_with'],
                'gaps' => $group['gaps'],
                'reason' => $group['reason'],
                'reason_ar' => $group['reason_ar'],
            ];
        }

        $refusal = static fn (string $what, string $whatAr): Metric => Metric::unavailable(
            Unavailable::MISSING_EXCHANGE_RATE,
            $what,
            [],
            $whatAr,
        );

        return [
            'total' => $currency === null || ! $totalWhole
                ? $refusal(
                    'Part of this period\'s sales could not be stated in one currency, so the sales base cannot be totalled.',
                    'تعذّر بيان جزء من مبيعات هذه الفترة بعملة واحدة، فلا يمكن جمع وعاء المبيعات.',
                )
                : Metric::ok(Money::of($total, (string) $currency)),
            'covered' => $currency === null
                ? $refusal(
                    'These figures cannot be stated in one currency.',
                    'لا يمكن بيان هذه الأرقام بعملة واحدة.',
                )
                : Metric::ok(Money::of($covered, $currency), ['shapes' => $decided]),
            'uncovered' => $currency === null || ! $uncoveredWhole
                ? $refusal(
                    'Part of the sales no rate was settled on could not be stated in one currency, so how much is not covered cannot be totalled either.',
                    'تعذّر بيان جزء من المبيعات التي لم تُحدَّد لها نسبة بعملة واحدة، فلا يمكن كذلك جمع ما هو غير مغطّى.',
                )
                : Metric::ok(Money::of($uncovered, $currency), ['shapes' => $undecided]),
            'decided' => $decided,
            'undecided' => $undecided,
            'by_reason' => $byReason,
            'groups' => $groups,
            'covered_rates' => $coveredRates,
        ];
    }

    /**
     * Each decided group's base at its own rule's rate, added up.
     *
     * Reported as an **estimate**, never as a measurement, and carrying every rule version it was
     * computed from: §33 requires an approved rule version's calculations to be reproducible, and
     * a figure that does not name the versions behind it cannot be.
     *
     * Where some of the period's sales were settled and some were not, the estimate covers the
     * settled part and **says so in its own basis**. The alternative — withholding the figure
     * entirely because one shape of sale could not be placed — would leave an owner with nothing
     * where the answer is "this much, over this much of the business", which is §4's discipline
     * about publishing a denominator applied to a figure rather than to a score.
     *
     * @param  array{total: Metric, covered: Metric, uncovered: Metric, decided: int, undecided: int, by_reason: array<string, int>, groups: list<array<string, mixed>>, covered_rates: list<array<string, mixed>>}  $classified
     * @param  array{versions: list<mixed>, rates: list<array{key: string, version_id: int, rate: string}>, problem: ?string, problem_ar: ?string}  $rates
     * @param  array{groups: list<array<string, mixed>>, attributes_read: list<string>, signatures: int, problem: ?string, problem_ar: ?string}  $decision
     */
    private function estimate(array $classified, array $rates, array $decision, ?string $currency): Metric
    {
        if ($rates['rates'] === []) {
            return Metric::unavailable(
                Unavailable::NO_RATE_RULE_IN_FORCE,
                $rates['problem'],
                [],
                $rates['problem_ar'],
            );
        }

        if ($decision['problem'] !== null) {
            return Metric::unavailable(
                Unavailable::RATE_NOT_SETTLED,
                $decision['problem'],
                [],
                $decision['problem_ar'],
            );
        }

        if ($currency === null) {
            return Metric::unavailable(
                Unavailable::MISSING_EXCHANGE_RATE,
                'An estimate is the sales base at the approved rate, and these figures cannot be stated in one currency.',
                [],
                'التقدير هو وعاء المبيعات بالنسبة المعتمدة، ولا يمكن بيان هذه الأرقام بعملة واحدة.',
            );
        }

        if ($classified['covered_rates'] === []) {
            return Metric::unavailable(
                Unavailable::RATE_NOT_SETTLED,
                $decision['signatures'] === 0
                    ? 'There are no posted sales in this period for a rate to apply to.'
                    : 'No approved rate could be settled on any of this period\'s sales, so there is nothing to estimate from.',
                ['shapes' => $decision['signatures'], 'by_reason' => $classified['by_reason']],
                $decision['signatures'] === 0
                    ? 'لا توجد مبيعات مرحَّلة في هذه الفترة لتنطبق عليها نسبة.'
                    : 'تعذّر تحديد نسبة معتمدة لأي من مبيعات هذه الفترة، فلا شيء يُبنى عليه التقدير.',
            );
        }

        $amount = BigDecimal::zero();

        foreach ($classified['covered_rates'] as $row) {
            $amount = $amount->plus(
                BigDecimal::of((string) $row['base'])
                    ->multipliedBy(BigDecimal::of((string) $row['rate']))
                    ->dividedBy(100, 6, RoundingMode::HalfUp)
            );
        }

        $whole = $classified['undecided'] === 0;

        return Metric::estimated(
            Money::of($amount, $currency),
            $whole
                ? 'Each of this period\'s sales at the rate the rule approved for it, over all '.$decision['signatures'].' shapes of sale in the period.'
                : 'Each of this period\'s sales at the rate the rule approved for it, over '.$classified['decided'].' of the '.$decision['signatures'].' shapes of sale in the period. No rate was settled on the rest.',
            [
                'rates' => $classified['covered_rates'],
                'shapes_covered' => $classified['decided'],
                'shapes_in_period' => $decision['signatures'],
                'covers_the_whole_period' => $whole,
            ],
            $whole
                ? 'كل مبيعات هذه الفترة بالنسبة التي اعتمدتها القاعدة لها، على جميع أشكال البيع في الفترة وعددها '.$decision['signatures'].'.'
                : 'كل مبيعات هذه الفترة بالنسبة التي اعتمدتها القاعدة لها، على '.$classified['decided'].' من أصل '.$decision['signatures'].' من أشكال البيع في الفترة. ولم تُحدَّد نسبة لما تبقّى.',
        );
    }

    /**
     * What the estimate says should have been collected, less what was.
     *
     * A difference between two figures exists only when both do — never the one side on its own,
     * which would report the whole of the recorded tax as a discrepancy, and never nought, which
     * would report an agreement nobody tested.
     *
     * **And only where the estimate covers the whole period.** An estimate over three of five
     * shapes of sale, set against tax recorded on all five, produces a difference whose size is
     * mostly the two shapes nobody placed — a figure that looks like under-collection and is
     * arithmetic about coverage. Gated on the *count* of unsettled shapes rather than on their
     * value, because an unsettled shape whose base nets to nought through a credit note is still
     * a shape no rate was settled on.
     *
     * @param  array{total: Metric, covered: Metric, uncovered: Metric, decided: int, undecided: int, by_reason: array<string, int>, groups: list<array<string, mixed>>, covered_rates: list<array<string, mixed>>}  $classified
     */
    private function difference(Metric $estimated, Metric $collected, array $classified, ?string $currency): Metric
    {
        if (! $estimated->isAvailable() || ! self::isRecorded($collected) || $currency === null) {
            return Metric::unavailable(
                Unavailable::NOTHING_TO_COMPARE,
                'The difference is the estimate less the tax recorded, and one of the two is not available.',
                [],
                'الفرق هو التقدير ناقص الضريبة المسجَّلة، وأحدهما غير متاح.',
            );
        }

        if ($classified['undecided'] > 0) {
            return Metric::unavailable(
                Unavailable::RATE_NOT_SETTLED,
                'No rate was settled on '.$classified['undecided'].' of this period\'s '.($classified['decided'] + $classified['undecided']).' shapes of sale, so the estimate covers less of the business than the recorded tax does and the two cannot be set against each other.',
                ['shapes_undecided' => $classified['undecided'], 'by_reason' => $classified['by_reason']],
                'لم تُحدَّد نسبة لـ'.$classified['undecided'].' من أصل '.($classified['decided'] + $classified['undecided']).' من أشكال البيع في هذه الفترة، فالتقدير يغطّي من النشاط أقل مما تغطّيه الضريبة المسجَّلة، ولا يمكن مقابلة أحدهما بالآخر.',
            );
        }

        // An estimate less a fact is an estimate: the result can be no more certain than the
        // least certain of its parts, and labelling it `ok` would launder one into the other.
        return Metric::estimated(
            Money::of(
                BigDecimal::of($estimated->decimal())->minus(BigDecimal::of($collected->decimal())),
                $currency,
            ),
            'An estimate less the tax actually recorded. No more certain than the estimate it is derived from, and a difference can come from either side: the estimate is built on the sale lines and the record on Odoo\'s own tax rows.',
            ['currency' => $currency],
            'تقدير ناقص الضريبة المسجَّلة فعلاً. وليس أوثق من التقدير المشتق منه، وقد ينشأ الفرق من أي من الطرفين: التقدير مبني على سطور البيع والمسجَّل على صفوف الضريبة في أودو نفسها.',
        );
    }
}
