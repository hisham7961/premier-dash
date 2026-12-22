<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\Money;
use App\Domain\Money\MoneySum;
use App\Models\Invoice;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The taxes that are not the sales tax — V4 §10's *"other tax types"*.
 *
 * {@see TaxPosition} answers the sales tax. This answers withholding, payroll, customs and corporate
 * income, and most of what it does is decline to answer them — which is the requirement, not a
 * shortfall.
 *
 * ## The question this class exists to answer honestly
 *
 * §10 asks for the other tax types. The obvious implementation computes all four from whatever
 * the mirror happens to hold, and it would be wrong about three of them:
 *
 * - **Payroll** is measured on wages. This platform mirrors no employees and no payroll runs. The
 *   nearest thing available is a wage expense account in the ledger, and reading that as a
 *   payroll base is reading an accounting entry as a commercial fact — which §35 forbids and
 *   which the owner forbade again in his own words about `account.move.line`.
 * - **Customs** is measured on the customs value of imported goods, by tariff code. The mirror
 *   holds neither. `inventory_movements` records quantity, and the owner's instruction is
 *   explicit that a movement is not a sale and quantities from different sources are not added.
 *   A customs estimate from quantity alone would be a figure invented and then presented as tax.
 * - **Corporate income** is charged on taxable profit. The books hold accounting profit, which is
 *   where taxable profit starts and not what it is: the law's own adjustments come between the two,
 *   and no approved rule here states them.
 *
 * So all three answer `Unavailable::BASE_NOT_MIRRORED`, by name, with a sentence saying what is
 * missing and what would be needed. The rate rules for them are still READ, reported and counted
 * — the owner can see that his pack states a payroll rate and that this platform cannot apply it
 * — because "we hold no rule" and "we hold a rule and cannot measure its base" are different
 * answers and a reader deciding whether to chase an accountant needs the right one.
 *
 * ## Withholding, which can be answered, partly
 *
 * Withholding is deducted from amounts payable to somebody else, and in most jurisdictions that
 * means payments to **non-residents**. The mirror can see this: supplier invoices carry an
 * untaxed amount, and `partners.country_code` says where the supplier is.
 *
 * Two honest limits travel with the figure.
 *
 * **A supplier whose country is not recorded is excluded and counted.** Not assumed resident,
 * which would understate the base, and not assumed non-resident, which would overstate it. The
 * count is published, because a base over nine of fourteen suppliers that does not say so is a
 * base that will be read as covering all fourteen.
 *
 * **Residence is approximated by country, which is not the legal test.** A supplier incorporated
 * abroad with a permanent establishment in the jurisdiction is a resident for withholding and a
 * foreign country code here; the reverse happens too. So the base is reported as
 * `Metric::estimated`, never `ok`, and its basis says so in words. This is the one place where
 * the platform knowingly uses a proxy, and it says which proxy rather than letting the figure
 * imply a determination.
 *
 * ## What is never done
 *
 * No rate is guessed. Where a jurisdiction's approved rules state no rate for a tax, or state
 * several that disagree about the same payment, the estimate is unavailable for that tax and
 * says which of the two it was. A standard regional rate is never substituted, and neither is
 * the rate the business happens to have been deducting.
 *
 * Nothing is stored, for {@see TaxPosition}'s reason: a figure about a mirror that has moved is
 * two numbers with no way to tell which is the business.
 */
final class OtherTaxPosition
{
    /** @var list<string> */
    private const RATE_KINDS = [RuleOutcome::RATE];

    public function __construct(
        private readonly RulesInForce $rules = new RulesInForce,
        private readonly CreditsApplied $credits = new CreditsApplied,
    ) {}

    /**
     * Every tax but the sales tax, over one period.
     *
     * @return array<string, mixed>
     */
    public function for(LegalEntity $entity, string $from, string $to, TaxDisclosure $disclosure): array
    {
        $companies = EntityBooks::verifiedCompanies($entity);
        $currency = EntityBooks::currencyFor($entity, $companies);

        $rates = $this->ratesByTax($entity, $to);

        $taxes = [];

        foreach (TaxType::ALL as $tax) {
            if (in_array($tax, TaxType::ON_SALES, true)) {
                // Answered by `TaxPosition` and `SalesTaxByPlace`, which have a sale base and a rate
                // decision per kind of sale. Naming the first here and pointing at that endpoint is
                // better than a second, thinner answer to the same question.
                continue;
            }

            $taxes[$tax] = $this->one($tax, $entity, $companies, $from, $to, $currency, $rates[$tax] ?? [], $disclosure);
        }

        return [
            'entity' => [
                'id' => (int) $entity->id,
                'name' => (string) $entity->name,
                'country_code' => (string) $entity->country_code,
            ],
            'period' => ['from' => $from, 'to' => $to],
            'currency' => $currency,
            'taxes' => $taxes,

            // Said once, at the top: the sales tax is a different endpoint rather than a tax this
            // payload forgot.
            'sales_tax_is_elsewhere' => [
                'tax' => TaxType::VAT,
                'note' => 'The sales tax has its own position, with a recorded figure to compare the estimate against.',
                'note_ar' => 'لضريبة المبيعات موقفها الخاص، ومعه رقم مسجَّل يُقارن به التقدير.',
            ],
        ];
    }

    /**
     * One tax.
     *
     * @param  list<int>  $companies
     * @param  list<array{key: string, version_id: int, rate: string}>  $rates
     * @return array<string, mixed>
     */
    private function one(
        string $tax,
        LegalEntity $entity,
        array $companies,
        string $from,
        string $to,
        ?string $currency,
        array $rates,
        TaxDisclosure $disclosure,
    ): array {
        $notEstimable = TaxType::whyNotEstimable($tax);

        // The rules are reported whether or not the base can be measured. "No rule is in force"
        // and "a rule is in force and its base is not mirrored" are different answers, and the
        // reader deciding whether to call an accountant needs the right one.
        $rulesSeen = array_map(static fn (array $rate): array => [
            'key' => $rate['key'],
            'rule_version_id' => $rate['version_id'],
            'rate' => $rate['rate'],
        ], $rates);

        if ($notEstimable !== null) {
            $unmeasured = Metric::unavailable(
                Unavailable::BASE_NOT_MIRRORED,
                $notEstimable['reason'],
                ['tax' => $tax],
                $notEstimable['reason_ar'],
            );

            return [
                'tax' => $tax,
                'base' => $unmeasured,
                'estimated' => $unmeasured,

                // Still asked. A credit recorded against a tax this platform cannot estimate has
                // nothing to be taken from, and is listed rather than lost.
                'credits' => $this->credits->against($entity, $tax, $from, $to, $unmeasured, $currency, $disclosure),
                'rules_in_force' => $rulesSeen,
                'excluded_for_unknown_residence' => null,
            ];
        }

        $base = $this->withholdingBase($entity, $companies, $from, $to, $currency);

        $estimated = $this->estimate($base['base'], $rates, $currency);

        // Before anything is withheld: what a reader may see of the credits is settled there.
        $credits = $this->credits->against($entity, $tax, $from, $to, $estimated, $currency, $disclosure);

        if (! $disclosure->recorded) {
            $base['base'] = TaxDisclosure::withheld('finance.view_tax');
        }

        if (! $disclosure->modelled) {
            $estimated = TaxDisclosure::withheld('legal.view_financial_exposure');
        }

        return [
            'tax' => $tax,
            'base' => $base['base'],
            'estimated' => $estimated,
            'credits' => $credits,
            'rules_in_force' => $rulesSeen,
            'excluded_for_unknown_residence' => $base['excluded'],
        ];
    }

    /**
     * Amounts payable to suppliers whose recorded country is not this entity's.
     *
     * @param  list<int>  $companies
     * @return array{base: Metric, excluded: array<string, mixed>|null}
     */
    private function withholdingBase(
        LegalEntity $entity,
        array $companies,
        string $from,
        string $to,
        ?string $currency,
    ): array {
        if ($companies === []) {
            return [
                'base' => Metric::unavailable(
                    Unavailable::NO_COMPANY_IN_SCOPE,
                    'No company is linked to this legal entity with a verified link.',
                    [],
                    'لا شركة مرتبطة بهذا الكيان القانوني برابط موثَّق.',
                ),
                'excluded' => null,
            ];
        }

        if ($currency === null) {
            return [
                'base' => Metric::unavailable(
                    Unavailable::MISSING_EXCHANGE_RATE,
                    'This entity states no functional currency and its companies do not agree on one, so these figures cannot be added together.',
                    [],
                    'لا يحدّد هذا الكيان عملة تشغيلية ولا تتفق شركاته على واحدة، فلا يمكن جمع هذه الأرقام.',
                ),
                'excluded' => null,
            ];
        }

        $home = strtoupper(trim((string) $entity->country_code));

        if ($home === '') {
            return [
                'base' => Metric::unavailable(
                    Unavailable::DATA_NOT_AVAILABLE,
                    'This legal entity records no country, so there is nothing to measure a supplier against.',
                    [],
                    'لا يسجّل هذا الكيان القانوني دولة، فلا يوجد ما يُقاس المورّد عليه.',
                ),
                'excluded' => null,
            ];
        }

        $rows = DB::table('invoices as i')
            ->leftJoin('partners as p', function ($join): void {
                /*
                 * `partners.odoo_id` to `invoices.partner_odoo_id`, and on the CONNECTION as
                 * well — the same two columns `RateDecision` joins on, for the same reason: an
                 * Odoo id is unique only inside its own database, so a one-column join reads
                 * another account's partner and attributes its country to this supplier. With
                 * several Odoo connections in one installation that is not a remote possibility,
                 * it is the normal case.
                 */
                $join->on('p.odoo_id', '=', 'i.partner_odoo_id')
                    ->on('p.odoo_connection_id', '=', 'i.odoo_connection_id');
            })
            ->whereIn('i.company_id', $companies)
            ->whereNull('i.removed_at')
            ->whereIn('i.move_type', Invoice::SUPPLIER_TYPES)
            ->where('i.state', 'posted')
            ->whereNotNull('i.invoice_date')
            ->whereBetween('i.invoice_date', [$from, $to])
            ->selectRaw(
                'upper(coalesce(p.country_code, \'\')) as country, '
                .'coalesce(i.company_currency_code, i.currency_code) as code, '
                .'i.invoice_date, sum(i.amount_untaxed) as amount'
            )
            ->groupBy('country', 'code', 'i.invoice_date')
            ->get();

        $sum = new MoneySum($currency, CurrencyConverter::make());
        $unknown = new MoneySum($currency, CurrencyConverter::make());
        $unknownRows = 0;

        foreach ($rows as $row) {
            $country = (string) $row->country;
            $date = CarbonImmutable::parse((string) $row->invoice_date);

            if ($country === '') {
                // Excluded AND counted. Assuming resident understates the base; assuming
                // non-resident overstates it; and a figure that silently drops them is a figure
                // the owner will read as covering every supplier.
                $unknownRows++;
                $unknown->add((string) $row->amount, (string) $row->code, $date);

                continue;
            }

            if ($country === $home) {
                continue;
            }

            $sum->add((string) $row->amount, (string) $row->code, $date);
        }

        if (! $sum->isComplete()) {
            return [
                'base' => Metric::unavailable(
                    Unavailable::MISSING_EXCHANGE_RATE,
                    $sum->failureSummary(),
                    [],
                    null,
                ),
                'excluded' => null,
            ];
        }

        /*
         * `estimated`, never `ok`. Country is a proxy for residence and not the legal test: a
         * supplier incorporated abroad with a permanent establishment here is a resident for
         * withholding and a foreign country code in this table, and the reverse happens too. The
         * basis says which proxy was used, so the figure cannot be read as a determination.
         */
        return [
            'base' => Metric::estimated(
                $sum->total(),
                'Suppliers whose recorded country differs from this entity\'s. Country is a proxy for '
                    .'tax residence, not the legal test: a permanent establishment is not visible here.',
                ['contributions' => $sum->contributions(), 'home_country' => $home],
                'المورّدون الذين تختلف دولتهم المسجَّلة عن دولة هذا الكيان. والدولة مؤشِّر على '
                    .'الإقامة الضريبية لا الاختبار القانوني: فالمنشأة الدائمة لا تظهر هنا.',
            ),
            'excluded' => $unknownRows === 0 ? null : [
                'supplier_document_groups' => $unknownRows,
                'amount' => $unknown->isComplete() ? $unknown->total()->toResponseString() : null,
                'reason' => 'These supplier documents name a partner whose country is not recorded, so '
                    .'this platform cannot say whether they are resident. They are excluded from the '
                    .'base rather than assumed either way.',
                'reason_ar' => 'هذه مستندات موردين لا تسجَّل دولة شركائها، فلا تستطيع المنصة القول إن '
                    .'كانوا مقيمين. وهي مستبعَدة من الوعاء لا مفترَضة في أحد الاتجاهين.',
            ],
        ];
    }

    /**
     * The rate applied to the base, where exactly one rate is in force.
     *
     * @param  list<array{key: string, version_id: int, rate: string}>  $rates
     */
    private function estimate(Metric $base, array $rates, ?string $currency): Metric
    {
        if ($rates === []) {
            return Metric::unavailable(
                Unavailable::NO_RATE_RULE_IN_FORCE,
                'No approved rule states a rate for this tax in this jurisdiction over this period.',
                [],
                'لا توجد قاعدة معتمدة تنصّ على نسبة لهذه الضريبة في هذه الولاية القضائية في هذه الفترة.',
            );
        }

        if (count($rates) > 1) {
            /*
             * Several rates and nothing to tell them apart. The sales tax solves this with
             * `RateDecision`, which evaluates each rule's own applicability against the shape of
             * each sale — and there is no equivalent shape here: a supplier payment carries no
             * product, no category and no fiscal position to decide on. Picking one would be
             * guessing a tax liability, which is the single most dangerous number this product
             * could print.
             */
            return Metric::unavailable(
                Unavailable::RATE_NOT_SETTLED,
                'Several approved rules state a rate for this tax and nothing in the records decides '
                    .'between them. '.count($rates).' rates are in force.',
                ['rates' => count($rates), 'rule_version_ids' => array_column($rates, 'version_id')],
                'عدة قواعد معتمدة تنصّ على نسبة لهذه الضريبة، ولا شيء في السجلات يحسم بينها.',
            );
        }

        if (! $base->isAvailable() || $currency === null) {
            // The base's own reason, carried through. Replacing it with "cannot estimate" would
            // lose the one sentence that says what to fix.
            return $base;
        }

        $money = $base->money();

        if ($money === null) {
            return $base;
        }

        // Multiply first, divide once, exactly as `TaxPosition::estimate()` does. Dividing the
        // rate by 100 first and then multiplying rounds twice, and two engines rounding
        // differently is how the same rate on the same base prints two figures.
        $amount = BigDecimal::of($money->toResponseString())
            ->multipliedBy(BigDecimal::of($rates[0]['rate']))
            ->dividedBy(100, 6, RoundingMode::HalfUp);

        return Metric::estimated(
            Money::of($amount, $currency),
            'The approved rate applied to a base derived from recorded supplier documents. The base '
                .'is itself an estimate, so this carries that uncertainty too.',
            [
                'rule_version_id' => $rates[0]['version_id'],
                'rule_key' => $rates[0]['key'],
                'rate' => $rates[0]['rate'],
            ],
            'النسبة المعتمدة مطبَّقة على وعاء مشتقّ من مستندات موردين مسجَّلة. والوعاء نفسه تقدير، '
                .'فيحمل هذا الرقم عدم اليقين ذاته.',
        );
    }

    /**
     * The approved rates in force, grouped by which tax each is about.
     *
     * @return array<string, list<array{key: string, version_id: int, rate: string}>>
     */
    private function ratesByTax(LegalEntity $entity, string $on): array
    {
        $jurisdiction = $entity->jurisdiction_id;

        if ($jurisdiction === null) {
            return [];
        }

        $byTax = [];

        foreach ($this->rules->forJurisdiction((int) $jurisdiction, $on, self::RATE_KINDS) as [$rule, $version]) {
            $outcome = (array) ($version->outcome ?? []);

            if (($outcome['unit'] ?? null) !== 'percent' || ! isset($outcome['rate'])) {
                continue;
            }

            $tax = TaxType::of($outcome, (string) $rule->key);

            // An unattributable rate is reported under no tax at all. Filing it under a guess is
            // how a withholding rate ends up in a payroll estimate. A share of something else than
            // the tax's own base is not a rate of the tax either.
            if ($tax === TaxType::UNKNOWN || RateBasis::of($outcome) !== null) {
                continue;
            }

            $byTax[$tax][] = [
                'key' => (string) $rule->key,
                'version_id' => (int) $version->id,
                'rate' => (string) $outcome['rate'],
            ];
        }

        return $byTax;
    }
}
