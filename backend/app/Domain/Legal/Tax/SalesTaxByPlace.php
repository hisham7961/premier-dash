<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Rules\RuleName;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MoneySum;
use App\Domain\Support\PeriodName;
use App\Models\Company;
use App\Models\CountryPack;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Sales tax for one set of books, by the place that charges it.
 *
 * Some countries charge tax on a sale by the state or the town it was made to, and several of them
 * may charge the same one. Which places a sale was made to is read from the customer's address as
 * Odoo has it, by the exact name of a place in this platform's own register. A customer with no
 * state recorded, or in a place no approved rule covers, is a line with no amount: the tax on it is
 * not known, which is not the same as none.
 *
 * A country whose approved rules tax sales through value added tax has no such regime, and the
 * answer there is that this does not apply.
 */
final class SalesTaxByPlace
{
    public const KIND = 'sales_tax';

    public const TOTAL = 'sales_tax_due';

    public const FIGURES = [self::TOTAL];

    /** Which part of an address names a place of each level. Anything else is the whole country. */
    private const READ_FROM = [
        'state' => 'state_name', 'province' => 'state_name', 'emirate' => 'state_name',
        'governorate' => 'state_name', 'region' => 'state_name',
        'municipality' => 'city', 'local' => 'city', 'free_zone' => 'city',
    ];

    public function __construct(
        private readonly RulesInForce $rules = new RulesInForce,
        private readonly RateDecision $decision = new RateDecision,
    ) {}

    /** @param  bool  $naming  whether each working names the lines it read, for one that is to be kept */
    public function of(Company $book, LegalEntity $entity, string $from, string $to, bool $naming = false): TaxComputation
    {
        $currency = strtoupper((string) $book->currency_code);
        $home = $entity->jurisdiction_id === null ? null : Jurisdiction::query()->find($entity->jurisdiction_id);

        if (! $home instanceof Jurisdiction) {
            return TaxComputation::refused(
                self::KIND, $from, $to, $currency, 'no_jurisdiction',
                'This legal entity names no country or place, so no rule applies to it.',
                'لا يحدّد هذا الكيان القانوني دولةً أو مكاناً، فلا تنطبق عليه قاعدة.',
            );
        }

        $country = strtoupper((string) $home->country_code);
        $places = $this->chargingPlaces($country, $from, $to);

        if ($places === []) {
            return $this->noRegime($entity, $from, $to, $currency);
        }

        // The places are one country's, so its rules between them say what currency it taxes in.
        $in = TaxCurrency::statedBy(array_merge(...array_map(
            static fn (array $charging): array => $charging['rates']->governing(), $places,
        )), $currency, $to);

        if ($in instanceof Metric) {
            return TaxComputation::refused(self::KIND, $from, $to, $currency, 'currency_not_settled', (string) $in->detail, (string) $in->detailAr, (string) $in->reason);
        }

        $lines = [];

        foreach ($places as $place) {
            $lines = [...$lines, ...$this->linesOf($place, $book, $entity, $country, $in, $naming)];
        }

        $lines = [...$lines, ...$this->elsewhere($places, $book, $country, $from, $to, $in)];

        return new TaxComputation(self::KIND, $from, $to, $in->code, [
            ...$lines,
            new TaxComputationLine(self::TOTAL, TaxComputationLine::TOTAL, 'Sales tax', 'ضريبة المبيعات', TaxComputation::total(
                $lines, $in->code,
                'Each place\'s rate on what was sold to customers there.',
                'نسبة كل مكان على ما بيع لعملائه.',
            ), madeOf: TaxComputation::adding($lines)),
        ]);
    }

    /**
     * One place's own tax out of the whole, which is what a return handed to that place states.
     */
    public static function chargedBy(TaxComputation $whole, Jurisdiction $place): Metric
    {
        if ($whole->refused !== null || $whole->notApplicable !== null) {
            return $whole->figure(self::TOTAL);
        }

        $own = array_values(array_filter(
            $whole->lines,
            static fn (TaxComputationLine $line): bool => str_starts_with($line->key, $place->code.':'),
        ));

        return $own !== []
            ? TaxComputation::total($own, $whole->currency, 'Its rate on what was sold to customers there.', 'نسبتها على ما بيع لعملائها.')
            : Metric::unavailable(
                Unavailable::NO_RATE_RULE_IN_FORCE,
                'No approved rule states a sales tax charged by '.$place->name.' in this period.', [],
                'لا توجد قاعدة معتمدة تنصّ على ضريبة مبيعات تفرضها '.($place->name_ar ?? $place->name).' في هذه الفترة.',
            );
    }

    /** @return list<Jurisdiction> the places in the same country that charge one in these days */
    public function placesCharging(Jurisdiction $home, string $from, string $to): array
    {
        return array_column($this->chargingPlaces(strtoupper((string) $home->country_code), $from, $to), 'place');
    }

    /**
     * The places in a country with an approved sales tax rate, and what each one's law said when.
     *
     * @return list<array{place: Jurisdiction, rates: RatesInForce}>
     */
    private function chargingPlaces(string $country, string $from, string $to): array
    {
        $covered = Jurisdiction::query()
            ->where('country_code', $country)
            ->whereIn('id', CountryPack::query()->real()->select('jurisdiction_id'))
            ->orderBy('code')->get();
        $places = [];

        foreach ($covered as $place) {
            $rates = RatesInForce::in($this->rules, (int) $place->id, TaxType::SALES, $from, $to);

            if ($rates->listed() !== [] || RatesInForce::contestedRates(TaxType::SALES, $rates->ambiguous()) !== []) {
                $places[] = ['place' => $place, 'rates' => $rates];
            }
        }

        return $places;
    }

    /** No approved sales tax here: because the country taxes sales another way, or because nobody has said. */
    private function noRegime(LegalEntity $entity, string $from, string $to, string $currency): TaxComputation
    {
        $vat = RatesInForce::onValueAdded($this->rules, $entity, $from, $to)[1]->listed()[0] ?? null;
        [$named, $namedAr] = $vat === null ? [null, null] : RuleName::of($vat, $vat['rule_version_id']);

        return $vat === null
            ? TaxComputation::refused(
                self::KIND, $from, $to, $currency, 'no_approved_rate',
                'No approved rule says whether a sales tax is charged here in this period.',
                'لا توجد قاعدة معتمدة تبيّن هل تُفرض هنا ضريبة مبيعات في هذه الفترة.',
            )
            : new TaxComputation(self::KIND, $from, $to, $currency, notApplicable: [
                'en' => 'The approved rules here tax sales through value added tax, by '.$named.', and state no sales tax.',
                'ar' => 'تفرض القواعد المعتمدة هنا الضريبة على المبيعات عبر ضريبة القيمة المضافة وفق '.$namedAr.'، ولا تنصّ على ضريبة مبيعات.',
            ]);
    }

    /**
     * @param  array{place: Jurisdiction, rates: RatesInForce}  $charging
     * @return list<TaxComputationLine>
     */
    private function linesOf(array $charging, Company $book, LegalEntity $entity, string $country, TaxCurrency $in, bool $naming): array
    {
        $place = $charging['place'];
        $stretches = $charging['rates']->stretches;
        $names = [(string) $place->name, (string) ($place->name_ar ?? $place->name)];
        $lines = [];

        foreach ($stretches as $stretch) {
            [$during, $duringAr] = count($stretches) > 1
                ? [', '.PeriodName::between($stretch['from'], $stretch['to'], 'en', within: true), '، '.PeriodName::between($stretch['from'], $stretch['to'], 'ar')] : ['', ''];

            $decision = $this->decision->over(
                [(int) $book->id], $stretch['from'], $stretch['to'], $stretch['governing'], $in,
                RatesInForce::contestedRates(TaxType::SALES, $stretch['ambiguous']),
                fn (Builder $sales): Builder => $this->madeTo($sales, $place, $country),
                RatesInForce::contestedReliefs($stretch['ambiguous']),
                $entity,
                $naming,
            );

            if ($decision['groups'] === [] && $decision['signatures'] > 0) {
                $lines[] = new TaxComputationLine(
                    $place->code.':'.$stretch['from'].':too_many', TaxComputationLine::LINE, 'Sales'.$during, 'المبيعات'.$duringAr,
                    Metric::unavailable(Unavailable::RATE_NOT_SETTLED, $decision['problem'], [], $decision['problem_ar']),
                    $decision['sales'], place: $names[0], placeAr: $names[1],
                );
            }

            foreach ($decision['groups'] as $at => $group) {
                $lines[] = TaxComputationLine::ofSales($place->code.':'.$stretch['from'].':'.$at, $group, $during, $duringAr, ...$names);
            }
        }

        return $lines;
    }

    /**
     * Sales no place above charged: abroad, to an address that names no place, or to a place no
     * approved rule covers.
     *
     * @param  list<array{place: Jurisdiction, rates: RatesInForce}>  $places
     * @return list<TaxComputationLine>
     */
    private function elsewhere(array $places, Company $book, string $country, string $from, string $to, TaxCurrency $in): array
    {
        $names = [];

        foreach ($places as $charging) {
            $column = self::READ_FROM[(string) $charging['place']->level] ?? null;

            if ($column !== null) {
                $names[$column] = [...($names[$column] ?? []), ...self::namesOf($charging['place'])];
            }
        }

        $lines = [];

        foreach ($names as $column => $known) {
            $what = $column === 'city' ? ['town', 'مدينة'] : ['state', 'ولاية أو محافظة'];

            foreach ($this->sales($book, $from, $to)
                ->whereRaw('upper(pa.country_code) = ?', [$country])
                ->whereRaw("(coalesce(trim(pa.{$column}), '') = '' or lower(trim(pa.{$column})) not in (".implode(',', array_fill(0, count($known), '?')).'))', $known)
                ->groupByRaw("coalesce(trim(pa.{$column}), '')")
                ->selectRaw("coalesce(trim(pa.{$column}), '') as named")
                ->orderBy('named')->get() as $row) {
                $named = (string) $row->named;
                $base = $this->base($this->sales($book, $from, $to)
                    ->whereRaw('upper(pa.country_code) = ?', [$country])
                    ->whereRaw("coalesce(trim(pa.{$column}), '') = ?", [$named]), $in);

                $lines[] = $named === ''
                    ? new TaxComputationLine(
                        'unplaced:'.$column, TaxComputationLine::LINE,
                        'Customers with no '.$what[0].' recorded', 'عملاء لم تُسجَّل لهم '.$what[1],
                        Metric::unavailable(
                            Unavailable::DATA_NOT_AVAILABLE,
                            'Which place charges these sales depends on the customer\'s '.$what[0].', and Odoo holds none for them.', [],
                            'يتوقف المكان الذي يفرض الضريبة على هذه المبيعات على '.$what[1].' العميل، ولا يحمل أودو لهم شيئاً منها.',
                        ), $base,
                    )
                    : new TaxComputationLine(
                        'uncovered:'.$column.':'.$named, TaxComputationLine::LINE, 'Sales', 'المبيعات',
                        Metric::unavailable(
                            Unavailable::NO_RATE_RULE_IN_FORCE,
                            'No approved rule says whether '.$named.' charges a sales tax.', [],
                            'لا توجد قاعدة معتمدة تبيّن هل تفرض '.$named.' ضريبة مبيعات.',
                        ), $base, place: $named, placeAr: $named,
                    );
            }
        }

        foreach ([
            ['no_country', "coalesce(trim(pa.country_code), '') = ''", [], 'Customers with no country recorded', 'عملاء لم تُسجَّل لهم دولة'],
            ['abroad', "coalesce(trim(pa.country_code), '') <> '' and upper(pa.country_code) <> ?", [$country], 'Customers in other countries', 'عملاء في دول أخرى'],
        ] as [$key, $where, $with, $label, $labelAr]) {
            $sales = fn (): Builder => $this->sales($book, $from, $to)->whereRaw('('.$where.')', $with);

            if (! $sales()->exists()) {
                continue;
            }

            $lines[] = $key === 'abroad'
                ? new TaxComputationLine($key, TaxComputationLine::MEMO, $label, $labelAr, null, $this->base($sales(), $in),
                    how: 'Made outside this country, so none of its places charges them.', howAr: 'أُبرمت خارج هذه الدولة، فلا يفرض عليها أيٌّ من أماكنها ضريبة.')
                : new TaxComputationLine($key, TaxComputationLine::LINE, $label, $labelAr, Metric::unavailable(
                    Unavailable::DATA_NOT_AVAILABLE,
                    'Which place charges these sales depends on where the customer is, and Odoo holds no country for them.', [],
                    'يتوقف المكان الذي يفرض الضريبة على هذه المبيعات على مكان العميل، ولا يحمل أودو لهم دولة.',
                ), $this->base($sales(), $in));
        }

        return $lines;
    }

    /** Only the sales one place charges, by the address on the customer. `pa` is that customer. */
    public function madeTo(Builder $sales, Jurisdiction $place, string $country): Builder
    {
        $column = self::READ_FROM[(string) $place->level] ?? null;
        $sales->whereRaw('upper(pa.country_code) = ?', [$country]);

        if ($column !== null) {
            $names = self::namesOf($place);
            $sales->whereRaw("lower(trim(pa.{$column})) in (".implode(',', array_fill(0, count($names), '?')).')', $names);
        }

        return $sales;
    }

    /**
     * The names an address may give a place, compared whole. One that is nearly the same is another place.
     *
     * @return list<string>
     */
    private static function namesOf(Jurisdiction $place): array
    {
        return array_values(array_unique(array_filter([
            mb_strtolower(trim((string) $place->name)),
            mb_strtolower(trim((string) $place->name_ar)),
        ])));
    }

    /** Posted sales lines of the period with the customer beside them. */
    private function sales(Company $book, string $from, string $to): Builder
    {
        return InvoiceItem::commercialLineCondition(DB::table('invoice_items as li')
            ->leftJoin('invoices as inv', static fn ($join) => $join
                ->on('inv.odoo_id', '=', 'li.move_odoo_id')->on('inv.odoo_connection_id', '=', 'li.odoo_connection_id'))
            ->leftJoin('partners as pa', static fn ($join) => $join
                ->on('pa.odoo_id', '=', 'inv.partner_odoo_id')->on('pa.odoo_connection_id', '=', 'inv.odoo_connection_id'))
            ->where('li.company_id', $book->id)
            ->whereNull('li.removed_at')
            ->whereIn('li.move_type', Invoice::CUSTOMER_TYPES)
            ->where('li.move_state', 'posted')
            ->whereNotNull('li.invoice_date')
            ->whereBetween('li.invoice_date', [$from, $to]), 'li.display_type');
    }

    private function base(Builder $sales, TaxCurrency $in): Metric
    {
        $rows = $sales->groupBy('li.currency_code', 'li.invoice_date', 'li.company_id')
            ->selectRaw('li.currency_code as code, li.invoice_date as day, li.company_id, sum(li.price_subtotal * li.sign) as amount')->get();
        $sum = new MoneySum($in->code, CurrencyConverter::make());

        foreach ($rows as $row) {
            $sum->add((string) $row->amount, (string) $row->code, $in->dayFor((string) $row->day), (int) $row->company_id);
        }

        return $in->refusal($rows->pluck('code')->all()) ?? Metric::summed($sum);
    }
}
