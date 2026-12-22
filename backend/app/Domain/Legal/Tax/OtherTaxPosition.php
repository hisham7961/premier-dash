<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Obligations\EntityVerdict;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Rules\RuleVerdict;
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
 * The taxes that are not the sales tax — V4 §10's *"other tax types"*.
 *
 * {@see TaxPosition} answers the sales tax. This answers withholding, digital services, payroll,
 * customs and corporate income, and most of what it does is decline to answer them — which is the
 * requirement, not a shortfall.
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
 * ## Which rate, and on what
 *
 * Each document is taken at the rate that governed its own date ({@see RatesInForce}), in the
 * currency of the books it is posted in, with a supplier's credit note taking away what it
 * credited. A rule says for itself whom it covers, and that condition is asked of the entity: a
 * rule that says no puts no rate on anything, and one that cannot be answered leaves the rate open
 * unless it states the same one.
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

        $taxes = [];

        foreach (TaxType::ALL as $tax) {
            if (in_array($tax, TaxType::ON_SALES, true)) {
                // Answered by `TaxPosition` and `SalesTaxByPlace`, which have a sale base and a rate
                // decision per kind of sale. Naming the first here and pointing at that endpoint is
                // better than a second, thinner answer to the same question.
                continue;
            }

            $taxes[$tax] = $this->one($tax, $entity, $companies, $from, $to, $currency, $disclosure);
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
     * @return array<string, mixed>
     */
    private function one(
        string $tax,
        LegalEntity $entity,
        array $companies,
        string $from,
        string $to,
        ?string $currency,
        TaxDisclosure $disclosure,
    ): array {
        if ($tax === TaxType::DIGITAL_SERVICES) {
            return $this->onDigitalServices($entity, $companies, $from, $to, $currency, $disclosure);
        }

        $rates = RatesInForce::over($this->rules, $entity, $tax, $from, $to);
        $said = self::whomEachCovers($entity, $rates);

        // The rules are reported whether or not the base can be measured. "No rule is in force"
        // and "a rule is in force and its base is not mirrored" are different answers, and the
        // reader deciding whether to call an accountant needs the right one.
        $rules = [
            'rules_in_force' => array_map(static fn (array $rate): array => [
                'key' => $rate['rule_key'],
                'title' => $rate['title'],
                'title_ar' => $rate['title_ar'],
                'rule_version_id' => $rate['rule_version_id'],
                'pack_version' => $rate['pack_version'],
                'rate' => $rate['rate'],
                'from' => $rate['from'],
                'to' => $rate['to'],
                'applies' => $said[$rate['rule_version_id']]->answer,
            ], $rates->listed()),
            'rules_ambiguous' => $rates->ambiguous(),
            'rate_changed_on' => $rates->changedOn(),
        ];

        $notEstimable = TaxType::whyNotEstimable($tax);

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
                ...$rules,
                'excluded_for_unknown_residence' => null,
            ];
        }

        [$base, $payable, $excluded] = $this->withholdingBase($entity, $companies, $from, $to, $currency);
        $estimated = $this->estimate($tax, $rates, $said, $base, $payable, $currency);

        // Before anything is withheld: what a reader may see of the credits is settled there.
        $credits = $this->credits->against($entity, $tax, $from, $to, $estimated, $currency, $disclosure);

        if (! $disclosure->recorded) {
            // Whoever may not see what was bought may not see it through the estimate's own working
            // either, nor through the part that was left out of it.
            $base = TaxDisclosure::withheld('finance.view_tax');
            $estimated = isset($estimated->meta['parts'])
                ? $estimated->withMeta(['parts' => array_map(
                    static fn (array $part): array => array_diff_key($part, ['base' => true]),
                    $estimated->meta['parts'],
                )])
                : $estimated;
            $excluded = $excluded === null ? null : [...$excluded, 'amount' => TaxDisclosure::withheld('finance.view_tax')];
        }

        if (! $disclosure->modelled) {
            $estimated = TaxDisclosure::withheld('legal.view_financial_exposure');
        }

        return [
            'tax' => $tax,
            'base' => $base,
            'estimated' => $estimated,
            'credits' => $credits,
            ...$rules,
            'excluded_for_unknown_residence' => $excluded,
        ];
    }

    /**
     * The one of these taxes that is charged where the customers are, so it is read place by place.
     *
     * @param  list<int>  $companies
     * @return array<string, mixed>
     */
    private function onDigitalServices(LegalEntity $entity, array $companies, string $from, string $to, ?string $currency, TaxDisclosure $disclosure): array
    {
        $read = (new DigitalServices($this->rules))->of($entity, $companies, $from, $to, $currency);
        [$base, $estimated, $places] = [$read['base'], $read['estimated'], $read['places']];
        $credits = $this->credits->against($entity, TaxType::DIGITAL_SERVICES, $from, $to, $estimated, $currency, $disclosure);
        [$sales, $modelled] = [TaxDisclosure::withheld('finance.view_tax'), TaxDisclosure::withheld('legal.view_financial_exposure')];

        foreach ($places as $at => $place) {
            $places[$at]['base'] = $disclosure->recorded ? $place['base'] : $sales;
            $places[$at]['parts'] = array_map(static fn (array $part): array => [
                ...$part,
                'base' => $disclosure->recorded ? $part['base'] : $sales,
                'estimated' => $disclosure->modelled ? $part['estimated'] : $modelled,
                // The steps hold both the sale and the tax on it.
                'working' => $disclosure->recorded && $disclosure->modelled ? $part['working'] : null,
            ], $place['parts']);
        }

        return [
            'tax' => TaxType::DIGITAL_SERVICES,
            'base' => $disclosure->recorded ? $base : $sales,
            'estimated' => $disclosure->modelled ? $estimated : $modelled,
            'credits' => $credits,
            'rules_in_force' => $read['rules'],
            'rules_ambiguous' => $read['ambiguous'],
            'rate_changed_on' => array_values(array_unique(array_filter(
                array_column($read['rules'], 'from'), static fn (string $day): bool => $day > $from,
            ))),
            'excluded_for_unknown_residence' => null,
            'places' => $places,
            'waiting_for' => $read['waiting_for'],
        ];
    }

    /**
     * What each rate's own rule says about this entity, by what was on record on the last day of the
     * period it governed.
     *
     * @return array<int, RuleVerdict>
     */
    private static function whomEachCovers(LegalEntity $entity, RatesInForce $rates): array
    {
        $until = array_column($rates->listed(), 'to', 'rule_version_id');
        $said = [];

        foreach ($rates->stretches as $stretch) {
            foreach ($stretch['governing'] as [, $version]) {
                $id = (int) $version->id;

                if (isset($until[$id])) {
                    $said[$id] ??= EntityVerdict::of($entity, $version, $until[$id]);
                }
            }
        }

        return $said;
    }

    /**
     * Amounts payable to suppliers whose recorded country is not this entity's.
     *
     * Odoo signs a bill negative and a supplier's credit note positive, both in the currency of the
     * company's own books, so what was payable is that column with its sign turned round. The
     * unsigned amount beside it is in the document's currency and adds a credit note to the bill it
     * reduces.
     *
     * Answers the base, the amounts by day behind it, and what was left out of it.
     *
     * @param  list<int>  $companies
     * @return array{0: Metric, 1: list<array{date: string, code: string, amount: string, company: int}>, 2: ?array<string, mixed>}
     */
    private function withholdingBase(
        LegalEntity $entity,
        array $companies,
        string $from,
        string $to,
        ?string $currency,
    ): array {
        $refused = EntityBooks::whyNothingCanBeAdded($companies, $currency, $from);

        if ($refused !== null) {
            return [$refused, [], null];
        }

        $home = strtoupper(trim((string) $entity->country_code));

        if ($home === '') {
            return [
                Metric::unavailable(
                    Unavailable::DATA_NOT_AVAILABLE,
                    'This legal entity records no country, so there is nothing to measure a supplier against.',
                    [],
                    'لا يسجّل هذا الكيان القانوني دولة، فلا يوجد ما يُقاس المورّد عليه.',
                ),
                [],
                null,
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
                'upper(coalesce(p.country_code, \'\')) as country, i.company_id as company, i.company_currency_code as code, '
                .'i.invoice_date, sum(-i.amount_untaxed_signed) as amount, count(*) as documents'
            )
            ->groupBy('country', 'i.company_id', 'code', 'i.invoice_date')
            ->orderBy('i.invoice_date')
            ->get();

        $payable = [];
        $unplaced = [];
        $documentsUnplaced = 0;

        foreach ($rows as $row) {
            $amount = [
                'date' => CarbonImmutable::parse((string) $row->invoice_date)->toDateString(),
                'code' => (string) $row->code,
                'amount' => (string) $row->amount,
                'company' => (int) $row->company,
            ];

            if ((string) $row->country === '') {
                // Excluded AND counted. Assuming resident understates the base; assuming
                // non-resident overstates it; and a figure that silently drops them is a figure
                // the owner will read as covering every supplier.
                $documentsUnplaced += (int) $row->documents;
                $unplaced[] = $amount;
            } elseif ((string) $row->country !== $home) {
                $payable[] = $amount;
            }
        }

        $sum = self::added($payable, (string) $currency);
        $excluded = $documentsUnplaced === 0 ? null : [
            'documents' => $documentsUnplaced,
            'amount' => Metric::summed(self::added($unplaced, (string) $currency)),
            'reason' => 'These supplier documents name a partner whose country is not recorded, so '
                .'this platform cannot say whether they are resident. They are excluded from the '
                .'base rather than assumed either way.',
            'reason_ar' => 'هذه مستندات موردين لا تسجَّل دولة شركائها، فلا تستطيع المنصة القول إن '
                .'كانوا مقيمين. وهي مستبعَدة من الوعاء لا مفترَضة في أحد الاتجاهين.',
        ];

        if (! $sum->isComplete()) {
            return [Metric::summed($sum), [], $excluded];
        }

        /*
         * `estimated`, never `ok`. Country is a proxy for residence and not the legal test: a
         * supplier incorporated abroad with a permanent establishment here is a resident for
         * withholding and a foreign country code in this table, and the reverse happens too. The
         * basis says which proxy was used, so the figure cannot be read as a determination.
         */
        return [
            Metric::estimated(
                $sum->total(),
                'Suppliers whose recorded country differs from this entity\'s. Country is a proxy for '
                    .'tax residence, not the legal test: a permanent establishment is not visible here.',
                ['contributions' => $sum->contributions(), 'home_country' => $home],
                'المورّدون الذين تختلف دولتهم المسجَّلة عن دولة هذا الكيان. والدولة مؤشِّر على '
                    .'الإقامة الضريبية لا الاختبار القانوني: فالمنشأة الدائمة لا تظهر هنا.',
            ),
            $payable,
            $excluded,
        ];
    }

    /** @param  list<array{date: string, code: string, amount: string, company: int}>  $rows */
    private static function added(array $rows, string $currency): MoneySum
    {
        $sum = new MoneySum($currency, CurrencyConverter::make());

        foreach ($rows as $row) {
            $sum->add($row['amount'], $row['code'], CarbonImmutable::parse($row['date']), $row['company']);
        }

        return $sum;
    }

    /**
     * Each part of the period's base at the one rate approved for it, added up.
     *
     * All of the base or none of it. This tax publishes no split between what a rate covered and
     * what it did not, so an estimate over part of the base would be read as an estimate over the
     * figure printed above it.
     *
     * @param  array<int, RuleVerdict>  $said
     * @param  list<array{date: string, code: string, amount: string, company: int}>  $payable
     */
    private function estimate(string $tax, RatesInForce $rates, array $said, Metric $base, array $payable, ?string $currency): Metric
    {
        if ($rates->listed() === [] && $rates->ambiguous() === []) {
            return Metric::unavailable(
                Unavailable::NO_RATE_RULE_IN_FORCE,
                'No approved rule states a rate for this tax in this jurisdiction over this period.',
                [],
                'لا توجد قاعدة معتمدة تنصّ على نسبة لهذه الضريبة في هذه الولاية القضائية في هذه الفترة.',
            );
        }

        if (! $base->isAvailable()) {
            // The base's own reason, carried through. Replacing it with "cannot estimate" would
            // lose the one sentence that says what to fix.
            return $base;
        }

        $parts = [];

        foreach ($rates->stretches as $stretch) {
            $within = array_values(array_filter(
                $payable,
                static fn (array $row): bool => $row['date'] >= $stretch['from'] && $row['date'] <= $stretch['to'],
            ));

            $parts[] = ['stretch' => $stretch, 'payable' => $within, ...self::rateOver($tax, $stretch, $said)];
        }

        // A stretch in which nothing was payable needs no rate. Where nothing was payable at all,
        // any stretch whose rate is settled answers nought.
        $asked = array_filter($parts, static fn (array $part): bool => $part['payable'] !== [])
            ?: array_filter($parts, static fn (array $part): bool => $part['rate'] !== null)
            ?: $parts;

        foreach ($asked as $part) {
            if ($part['rate'] === null) {
                [$why, $whyAr] = $part['why'];
                [$from, $to] = [$part['stretch']['from'], $part['stretch']['to']];

                return Metric::unavailable(
                    Unavailable::RATE_NOT_SETTLED,
                    count($parts) > 1 ? 'From '.$from.' to '.$to.': '.$why : $why,
                    $part['meta'],
                    count($parts) > 1 ? 'من '.$from.' إلى '.$to.': '.$whyAr : $whyAr,
                );
            }
        }

        $amount = BigDecimal::zero();
        $worked = [];

        foreach ($asked as $part) {
            $on = self::added($part['payable'], (string) $currency)->total()->toResponseString();

            // Multiply first, divide once, exactly as `TaxPosition::estimate()` does. Dividing the
            // rate by 100 first and then multiplying rounds twice, and two engines rounding
            // differently is how the same rate on the same base prints two figures.
            $amount = $amount->plus(
                BigDecimal::of($on)
                    ->multipliedBy(BigDecimal::of($part['rate']['rate']))
                    ->dividedBy(100, 6, RoundingMode::HalfUp),
            );

            $worked[] = [...$part['rate'], 'from' => $part['stretch']['from'], 'to' => $part['stretch']['to'], 'base' => $on];
        }

        $one = count(array_unique(array_column($worked, 'rule_version_id'))) === 1 ? $worked[0] : null;

        return Metric::estimated(
            Money::of($amount, (string) $currency),
            'The approved rate applied to a base derived from recorded supplier documents. The base '
                .'is itself an estimate, so this carries that uncertainty too.'
                .($one === null ? ' The rate changed inside this period, and each document is taken at the rate of its own date.' : ''),
            [
                ...($one === null ? [] : [
                    'rule_version_id' => $one['rule_version_id'],
                    'rule_key' => $one['rule_key'],
                    'rate' => $one['rate'],
                ]),
                'parts' => $worked,
            ],
            'النسبة المعتمدة مطبَّقة على وعاء مشتقّ من مستندات موردين مسجَّلة. والوعاء نفسه تقدير، '
                .'فيحمل هذا الرقم عدم اليقين ذاته.'
                .($one === null ? ' وقد تغيّرت النسبة خلال هذه الفترة، فأُخذ كل مستند بنسبة تاريخه.' : ''),
        );
    }

    /**
     * The one rate that governed a stretch for this entity, or why there is no one rate.
     *
     * The sales tax asks each rule about each shape of sale ({@see RateDecision}). A supplier's
     * document has no product, category or fiscal position to ask about, so the only question a rule
     * can answer here is whether it covers this entity at all, and two rates that both do are left
     * unsettled. Picking one would be guessing a tax liability, which is the single most dangerous
     * number this product could print.
     *
     * @param  array{from: string, to: string, governing: list<array{0: LegalRule, 1: LegalRuleVersion}>, ambiguous: list<array{rule_key: string, rule_id: int, version_ids: list<int>}>}  $stretch
     * @param  array<int, RuleVerdict>  $said
     * @return array{rate: ?array{rule_key: string, rule_version_id: int, pack_version: string, rate: string}, why: array{0: string, 1: string}, meta: array<string, mixed>}
     */
    private static function rateOver(string $tax, array $stretch, array $said): array
    {
        $covering = [];
        $notCovering = [];

        /** @var array<string, array{rates: list<string>, missing: list<string>}> $open the rules that could not answer */
        $open = array_map(
            static fn (array $rates): array => ['rates' => $rates, 'missing' => []],
            RatesInForce::contestedRates($tax, $stretch['ambiguous']),
        );

        foreach ($stretch['governing'] as [$rule, $version]) {
            if (! isset($said[(int) $version->id])) {
                continue;
            }

            $rate = [
                'rule_key' => (string) $rule->key,
                'rule_version_id' => (int) $version->id,
                'pack_version' => (string) $version->packVersion?->version_label,
                'rate' => (string) ((array) $version->outcome)['rate'],
            ];
            $verdict = $said[$rate['rule_version_id']];

            if ($verdict->isYes()) {
                $covering[] = $rate;
            } elseif ($verdict->isUnknown()) {
                $open[$rate['rule_key']] = ['rates' => [$rate['rate']], 'missing' => $verdict->missing];
            } else {
                $notCovering[] = $rate;
            }
        }

        $first = $covering[0] ?? null;
        $another = static fn (array $rates): bool => $first !== null && array_filter(
            $rates,
            static fn (string $rate): bool => ! RatesInForce::isTheSameRate($rate, $first['rate']),
        ) !== [];
        $disagree = $another(array_column($covering, 'rate'));

        // Beside a rate that covers this company, a rule that could not answer matters only where it
        // states a different one.
        $open = $first === null
            ? $open
            : array_filter($open, static fn (array $rule): bool => $another($rule['rates']));

        if ($first !== null && ! $disagree && $open === []) {
            return ['rate' => $first, 'why' => ['', ''], 'meta' => []];
        }

        $named = static fn (array $rates): array => array_map(
            static fn (array $rate): string => $rate['rule_key'].' ('.$rate['rate'].'%)',
            $rates,
        );
        $openNamed = array_map(
            static fn (string $key, array $rule): string => $key.' ('.implode('%, ', $rule['rates']).'%)',
            array_keys($open),
            $open,
        );
        $needs = array_values(array_unique(array_merge(...array_column($open, 'missing'))));

        $why = match (true) {
            $disagree => [
                'Several approved rules state a rate for this tax and nothing in the records decides between them: '.implode(', ', $named($covering)).'.',
                'تنصّ عدة قواعد معتمدة على نسبة لهذه الضريبة، ولا شيء في السجلات يحسم بينها: '.implode('، ', $named($covering)).'.',
            ],
            $first !== null => [
                implode(', ', $named($covering)).' covers this company, and whether another approved rate does as well could not be answered from what is recorded: '.implode(', ', $openNamed).'.',
                'تشمل '.implode('، ', $named($covering)).' هذه الشركة، وتعذّرت من السجلات معرفة هل تشملها أيضاً نسبة معتمدة أخرى: '.implode('، ', $openNamed).'.',
            ],
            $open !== [] => [
                'Whether an approved rate covers this company could not be answered from what is recorded: '.implode(', ', $openNamed).'.',
                'تعذّرت من السجلات معرفة هل تشمل هذه الشركة نسبة معتمدة: '.implode('، ', $openNamed).'.',
            ],
            $notCovering !== [] => [
                'The approved rules that state a rate for this tax say they do not cover this company: '.implode(', ', $named($notCovering)).'.',
                'القواعد المعتمدة التي تنصّ على نسبة لهذه الضريبة تقول إنها لا تشمل هذه الشركة: '.implode('، ', $named($notCovering)).'.',
            ],
            default => [
                'No approved rule states a rate for this tax on these dates.',
                'لا توجد قاعدة معتمدة تنصّ على نسبة لهذه الضريبة في هذه التواريخ.',
            ],
        };

        if ($needs !== [] && ! $disagree) {
            $why = [
                $why[0].' Not on record: '.implode(', ', $needs).'.',
                $why[1].' غير مسجَّل: '.implode('، ', $needs).'.',
            ];
        }

        return ['rate' => null, 'why' => $why, 'meta' => [
            'rates' => count($covering),
            'rule_version_ids' => array_column($covering, 'rule_version_id'),
            'not_on_record' => $needs,
        ]];
    }
}
