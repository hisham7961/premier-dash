<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MoneySum;
use App\Models\Invoice;
use App\Models\LegalEntity;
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
 * A jurisdiction usually states more than one — standard, reduced, zero. Choosing between them
 * for a given sale needs the rule's own applicability expression evaluated against what was sold,
 * which is M4b's work. Until then: exactly one approved rate rule in force gives an estimate, and
 * anything else gives an unavailable figure whose detail says which case it is. **Picking the
 * first, the highest, or the most common would each be a guess**, and a guessed tax liability is
 * the single most dangerous number this product could print.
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

    public function __construct(
        private readonly RulesInForce $rules = new RulesInForce,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function for(LegalEntity $entity, string $from, string $to): array
    {
        $companies = $this->verifiedCompanies($entity);
        $proposed = $this->proposedCompanyCount($entity);
        $currency = $this->currencyFor($entity, $companies);

        $collected = $this->recorded($companies, $from, $to, Invoice::CUSTOMER_TYPES, $currency);
        $paid = $this->recorded($companies, $from, $to, Invoice::SUPPLIER_TYPES, $currency);
        $base = $this->recordedBase($companies, $from, $to, Invoice::CUSTOMER_TYPES, $currency);

        $rate = $this->rateInForce($entity, $to);
        $estimated = $this->estimate($base, $rate, $currency);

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
                'tax_net' => $this->net($collected, $paid, $currency),
                'taxable_base' => $base,
                'tax_estimated' => $estimated,
                'estimate_difference' => $this->difference($estimated, $collected, $currency),
            ],
            // What the figures were computed over, so a reader can tell a complete answer from a
            // narrow one. §4's control tower publishes its denominator for the same reason.
            'basis' => [
                'companies_counted' => count($companies),
                'companies_excluded_unverified' => $proposed,
                'rate_rule_version_id' => $rate['version_id'],
                'rate_rule_key' => $rate['key'],
                'rate' => $rate['rate'],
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

        return Metric::ok(
            BigDecimal::of($collected->decimal())->minus(BigDecimal::of($paid->decimal())),
            ['currency' => $currency],
        );
    }

    /**
     * The one approved rate in force for this entity's jurisdiction, or why there is not one.
     *
     * @return array{version_id: ?int, key: ?string, rate: ?string, problem: ?string, problem_ar: ?string}
     */
    private function rateInForce(LegalEntity $entity, string $on): array
    {
        $none = ['version_id' => null, 'key' => null, 'rate' => null];

        $jurisdiction = $entity->jurisdiction_id;

        if ($jurisdiction === null) {
            return $none + [
                'problem' => 'This legal entity names no jurisdiction, so no rule applies to it.',
                'problem_ar' => 'لا يحدّد هذا الكيان القانوني ولاية قضائية، فلا تنطبق عليه قاعدة.',
            ];
        }

        $found = [];

        foreach ($this->rules->forJurisdiction((int) $jurisdiction, $on, self::RATE_KINDS) as [$rule, $version]) {
            $outcome = (array) ($version->outcome ?? []);

            // A percentage and nothing else. A rate stated in days or in a count is a real rule
            // about something this figure is not, and applying it to money would be nonsense
            // computed confidently.
            if (($outcome['unit'] ?? null) !== 'percent' || ! isset($outcome['rate'])) {
                continue;
            }

            $found[] = [$rule->key, $version, (string) $outcome['rate']];
        }

        if ($found === []) {
            return $none + [
                'problem' => 'No approved rule states a percentage rate for this jurisdiction over this period.',
                'problem_ar' => 'لا توجد قاعدة معتمدة تنصّ على نسبة مئوية لهذه الولاية القضائية في هذه الفترة.',
            ];
        }

        if (count($found) > 1) {
            // Standard, reduced, zero. Choosing between them needs each rule's own applicability
            // evaluated against what was actually sold, which is M4b. Picking one here would be a
            // guess, and a guessed tax liability is the most dangerous figure this product has.
            $keys = implode(', ', array_map(static fn (array $row): string => (string) $row[0], $found));

            return $none + [
                'problem' => 'More than one approved rate applies to this jurisdiction ('.$keys.'), and which one a given sale falls under is not yet decided from the records.',
                'problem_ar' => 'تنطبق أكثر من نسبة معتمدة على هذه الولاية القضائية، ولم يُحدَّد بعد من السجلات أيُّها تخضع له كل عملية بيع.',
            ];
        }

        [$key, $version, $rate] = $found[0];

        return [
            'version_id' => (int) $version->id,
            'key' => (string) $key,
            'rate' => $rate,
            'problem' => null,
            'problem_ar' => null,
        ];
    }

    /**
     * Base × rate, where an approved rule states the rate and nothing else does.
     *
     * Reported as an **estimate**, never as a measurement, and carrying the rule version it came
     * from: §33 requires an approved rule version's calculations to be reproducible, and a figure
     * that does not name the version it was computed under cannot be.
     *
     * @param  array{version_id: ?int, key: ?string, rate: ?string, problem: ?string, problem_ar: ?string}  $rate
     */
    private function estimate(Metric $base, array $rate, ?string $currency): Metric
    {
        if ($rate['rate'] === null) {
            return Metric::unavailable(
                Unavailable::NO_RATE_RULE_IN_FORCE,
                $rate['problem'],
                [],
                $rate['problem_ar'],
            );
        }

        if (! self::isRecorded($base) || $currency === null) {
            return Metric::unavailable(
                Unavailable::NOTHING_TO_COMPARE,
                'An estimate is the recorded base at the approved rate, and the base is not available.',
                [],
                'التقدير هو الوعاء المسجَّل بالنسبة المعتمدة، والوعاء غير متاح.',
            );
        }

        $amount = BigDecimal::of($base->decimal())
            ->multipliedBy(BigDecimal::of($rate['rate']))
            ->dividedBy(100, 6, RoundingMode::HalfUp);

        return Metric::estimated(
            $amount,
            'The recorded base at the '.$rate['rate'].'% rule approved for this jurisdiction ('.$rate['key'].').',
            [
                'rule_version_id' => $rate['version_id'],
                'rule_key' => $rate['key'],
                'rate' => $rate['rate'],
            ],
            'الوعاء المسجَّل بنسبة '.$rate['rate'].'% حسب القاعدة المعتمدة لهذه الولاية القضائية.',
        );
    }

    /**
     * What the estimate says should have been collected, less what was.
     *
     * A difference between two figures exists only when both do — never the one side on its own,
     * which would report the whole of the recorded tax as a discrepancy, and never nought, which
     * would report an agreement nobody tested.
     */
    private function difference(Metric $estimated, Metric $collected, ?string $currency): Metric
    {
        if (! $estimated->isAvailable() || ! self::isRecorded($collected) || $currency === null) {
            return Metric::unavailable(
                Unavailable::NOTHING_TO_COMPARE,
                'The difference is the estimate less the tax recorded, and one of the two is not available.',
                [],
                'الفرق هو التقدير ناقص الضريبة المسجَّلة، وأحدهما غير متاح.',
            );
        }

        // An estimate less a fact is an estimate: the result can be no more certain than the
        // least certain of its parts, and labelling it `ok` would launder one into the other.
        return Metric::estimated(
            BigDecimal::of($estimated->decimal())->minus(BigDecimal::of($collected->decimal())),
            'An estimate less the tax actually recorded. No more certain than the estimate it is derived from.',
            ['currency' => $currency],
            'تقدير ناقص الضريبة المسجَّلة فعلاً. وليس أوثق من التقدير المشتق منه.',
        );
    }
}
