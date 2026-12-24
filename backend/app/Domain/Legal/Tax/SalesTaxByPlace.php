<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Rules\RuleName;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Money\MoneySum;
use App\Domain\Support\PeriodName;
use App\Models\Company;
use App\Models\CountryPack;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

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
 *
 * For a place abroad where the entity is registered, that place alone is worked out: a business
 * registered in one state of a country has not said that it owes anything in the others.
 */
final class SalesTaxByPlace
{
    public const KIND = 'sales_tax';

    public const TOTAL = 'sales_tax_due';

    public const FIGURES = [self::TOTAL];

    /** Which part of an address names a place of each level. Anything else is the whole country. */
    private const READ_FROM = [
        'state' => SoldTo::STATE, 'province' => SoldTo::STATE, 'emirate' => SoldTo::STATE,
        'governorate' => SoldTo::STATE, 'region' => SoldTo::STATE,
        'municipality' => SoldTo::CITY, 'local' => SoldTo::CITY, 'free_zone' => SoldTo::CITY,
    ];

    public function __construct(
        private readonly RulesInForce $rules = new RulesInForce,
        private readonly RateDecision $decision = new RateDecision,
    ) {}

    /**
     * @param  bool  $naming  whether each working names the lines it read, for one that is to be kept
     * @param  ?DocumentsThere  $there  for a place abroad: its documents, beside the entity as
     *                                  {@see RegisteredPlace::seen()} gives it
     */
    public function of(Company $book, LegalEntity $entity, string $from, string $to, bool $naming = false, ?DocumentsThere $there = null): TaxComputation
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
        $places = $this->chargingPlaces($country, $from, $to, $there);

        if ($places === []) {
            return $there === null ? $this->noRegime($entity, $from, $to, $currency) : TaxComputation::refused(
                self::KIND, $from, $to, $currency, 'no_approved_rate', ...self::noneChargedBy($home),
            );
        }

        $in = self::taxedIn($places, $there?->place->currency ?? $currency, $to);

        if ($in instanceof Metric) {
            return TaxComputation::refused(self::KIND, $from, $to, $currency, 'currency_not_settled', (string) $in->detail, (string) $in->detailAr, (string) $in->reason);
        }

        $lines = [];

        foreach ($places as $place) {
            $lines = [...$lines, ...$this->linesOf($place, $book, $entity, $country, $in, $naming, $there?->sales)];
        }

        $lines = [...$lines, ...($there === null
            ? $this->elsewhere($places, $book, $country, $from, $to, $in)
            : $this->notPlaced($there, $places[0]['place'], $book, $from, $to, $in))];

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
     * The tax the books recorded on the sales of these days, in the currency the places above charge theirs
     * in, or why that cannot be said.
     *
     * It stands beside the total of the working and in none of its figures: the one was posted by Odoo and
     * the other is worked out here.
     */
    public function recorded(Company $book, LegalEntity $entity, string $from, string $to, ?DocumentsThere $there = null): Metric
    {
        $books = [(int) $book->id];
        $country = strtoupper((string) $entity->loadMissing('jurisdiction')->jurisdiction?->country_code);
        $in = self::taxedIn($this->chargingPlaces($country, $from, $to, $there), $there?->place->currency ?? strtoupper((string) $book->currency_code), $to);
        $refused = PostedTax::whyIncomplete($books, $from, $to, onSales: true, documents: $there?->sales) ?? ($in instanceof Metric ? $in : null);

        return $refused ?? self::added(PostedTax::rows($books, $from, $to, onSales: true, documents: $there?->sales), 'tax', $in);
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
            : Metric::unavailable(Unavailable::NO_RATE_RULE_IN_FORCE, self::noneChargedBy($place)[0], [], self::noneChargedBy($place)[1]);
    }

    /** @return array{0: string, 1: string} */
    private static function noneChargedBy(Jurisdiction $place): array
    {
        return [
            'No approved rule states a sales tax charged by '.$place->name.' in this period.',
            'لا توجد قاعدة معتمدة تنصّ على ضريبة مبيعات تفرضها '.($place->name_ar ?? $place->name).' في هذه الفترة.',
        ];
    }

    /** @return list<Jurisdiction> the places in the same country that charge one in these days */
    public function placesCharging(Jurisdiction $home, string $from, string $to): array
    {
        return array_column($this->chargingPlaces(strtoupper((string) $home->country_code), $from, $to), 'place');
    }

    /**
     * The currency they charge it in. The places are one country's, so its rules between them say which.
     *
     * @param  list<array{place: Jurisdiction, rates: RatesInForce}>  $places
     */
    private static function taxedIn(array $places, string $otherwise, string $to): TaxCurrency|Metric
    {
        return TaxCurrency::statedBy(array_merge(...array_map(static fn (array $charging): array => $charging['rates']->governing(), $places)), $otherwise, $to);
    }

    /**
     * The places in a country with an approved sales tax rate, and what each one's law said when.
     *
     * @param  ?DocumentsThere  $there  where the entity is registered in one of them alone
     * @return list<array{place: Jurisdiction, rates: RatesInForce}>
     */
    private function chargingPlaces(string $country, string $from, string $to, ?DocumentsThere $there = null): array
    {
        $covered = Jurisdiction::query()
            ->where('country_code', $country)
            ->when($there !== null, static fn (Builder $places): Builder => $places->whereKey($there?->place->id()))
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
     * @param  list<int>|null  $documents  the documents that are meant and no other, or null for all of them
     * @return list<TaxComputationLine>
     */
    private function linesOf(array $charging, Company $book, LegalEntity $entity, string $country, TaxCurrency $in, bool $naming, ?array $documents): array
    {
        $place = $charging['place'];
        $sold = $this->madeTo($place, $country);
        $sold = $documents === null ? $sold : $sold->among($documents);
        $stretches = $charging['rates']->stretches;
        $names = [(string) $place->name, (string) ($place->name_ar ?? $place->name)];
        $lines = [];

        foreach ($stretches as $stretch) {
            [$during, $duringAr] = count($stretches) > 1
                ? [', '.PeriodName::between($stretch['from'], $stretch['to'], 'en', within: true), '، '.PeriodName::between($stretch['from'], $stretch['to'], 'ar')] : ['', ''];

            $decision = $this->decision->over(
                [(int) $book->id], $stretch['from'], $stretch['to'], $stretch['governing'], $in,
                RatesInForce::contestedRates(TaxType::SALES, $stretch['ambiguous']),
                $sold,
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
            $part = self::READ_FROM[(string) $charging['place']->level] ?? null;

            if ($part !== null) {
                $names[$part] = [...($names[$part] ?? []), ...self::namesOf($charging['place'])];
            }
        }

        $trade = app(TradeLines::class);
        $lines = [];

        foreach ($names as $part => $known) {
            foreach ($trade->outside(new SoldTo($country, $part, $known), [(int) $book->id], $from, $to)->groupBy('named') as $named => $sales) {
                $named = (string) $named;
                $base = self::base($sales, $in);

                $lines[] = $named === ''
                    ? self::toNoPart($part, $base)
                    : new TaxComputationLine(
                        'uncovered:'.$part.':'.$named, TaxComputationLine::LINE, 'Sales', 'المبيعات',
                        Metric::unavailable(
                            Unavailable::NO_RATE_RULE_IN_FORCE,
                            'No approved rule says whether '.$named.' charges a sales tax.', [],
                            'لا توجد قاعدة معتمدة تبيّن هل تفرض '.$named.' ضريبة مبيعات.',
                        ), $base, place: $named, placeAr: $named,
                    );
            }
        }

        [$inOthers, $inNone] = $trade->abroad($country, [(int) $book->id], $from, $to)->partition('has_a_country', true);

        if ($inNone->isNotEmpty()) {
            $lines[] = new TaxComputationLine('no_country', TaxComputationLine::LINE, 'Customers with no country recorded', 'عملاء لم تُسجَّل لهم دولة', Metric::unavailable(
                Unavailable::DATA_NOT_AVAILABLE,
                'Which place charges these sales depends on where the customer is, and Odoo holds no country for them.', [],
                'يتوقف المكان الذي يفرض الضريبة على هذه المبيعات على مكان العميل، ولا يحمل أودو لهم دولة.',
            ), self::base($inNone, $in));
        }

        if ($inOthers->isNotEmpty()) {
            $lines[] = new TaxComputationLine('abroad', TaxComputationLine::MEMO, 'Customers in other countries', 'عملاء في دول أخرى', null, self::base($inOthers, $in),
                how: 'Made outside this country, so none of its places charges them.', howAr: 'أُبرمت خارج هذه الدولة، فلا يفرض عليها أيٌّ من أماكنها ضريبة.');
        }

        return $lines;
    }

    /** Sales to addresses that leave out the part of the country the tax is charged by. */
    private static function toNoPart(string $part, Metric $base): TaxComputationLine
    {
        $what = $part === SoldTo::CITY ? ['town', 'مدينة'] : ['state', 'ولاية أو محافظة'];

        return new TaxComputationLine(
            'unplaced:'.$part, TaxComputationLine::LINE,
            'Customers with no '.$what[0].' recorded', 'عملاء لم تُسجَّل لهم '.$what[1],
            Metric::unavailable(
                Unavailable::DATA_NOT_AVAILABLE,
                'Which place charges these sales depends on the customer\'s '.$what[0].', and Odoo holds none for them.', [],
                'يتوقف المكان الذي يفرض الضريبة على هذه المبيعات على '.$what[1].' العميل، ولا يحمل أودو لهم شيئاً منها.',
            ), $base,
        );
    }

    /**
     * Sales that may be this place's and that nothing on record gives it: made in its country to an address
     * with no such part, and those whose country nobody knows. What was sold to another part is not its own.
     *
     * @return list<TaxComputationLine>
     */
    private function notPlaced(DocumentsThere $there, Jurisdiction $place, Company $book, string $from, string $to, TaxCurrency $in): array
    {
        $books = [(int) $book->id];
        $trade = app(TradeLines::class);
        $sold = $this->madeTo($place, $there->place->country())->among($there->sales);
        $unnamed = $sold->part === null ? collect() : $trade->outside($sold, $books, $from, $to)->filter(static fn (\stdClass $row): bool => (string) $row->named === '')->values();
        $lines = $unnamed->isEmpty() ? [] : [self::toNoPart((string) $sold->part, self::base($unnamed, $in))];
        $why = $there->whyOpen();

        if ($why !== null) {
            [$name, $nameAr] = $there->place->names();
            $lines[] = new TaxComputationLine(
                'sales:open', TaxComputationLine::LINE, 'Sales not settled to fall under '.$name, 'مبيعات لم يُحسم خضوعها للضريبة في '.$nameAr,
                Metric::missing(Unavailable::RULES_DO_NOT_SETTLE_IT, $why[0], $why[1], ['documents' => count($there->openSales)]),
                self::base($trade->by([], $books, $from, $to, SoldTo::on($there->openSales, $there->place->country())), $in),
            );
        }

        return $lines;
    }

    /** Whose sales one place charges, by the address on the customer. */
    public function madeTo(Jurisdiction $place, string $country): SoldTo
    {
        $part = self::READ_FROM[(string) $place->level] ?? null;

        return new SoldTo($country, $part, $part === null ? [] : self::namesOf($place));
    }

    /** @return list<string> the levels of the places that this part of an address names */
    public static function levelsNamedBy(string $part): array
    {
        return array_keys(self::READ_FROM, $part, true);
    }

    /**
     * The names an address may give a place, compared whole. One that is nearly the same is another place.
     *
     * @return list<string>
     */
    private static function namesOf(Jurisdiction $place): array
    {
        return array_values(array_unique(array_filter([
            SoldTo::written((string) $place->name),
            SoldTo::written((string) $place->name_ar),
        ])));
    }

    /** @param  Collection<int, \stdClass>  $sales */
    private static function base(Collection $sales, TaxCurrency $in): Metric
    {
        return self::added($sales, 'base', $in);
    }

    /**
     * @param  Collection<int, \stdClass>  $rows
     * @param  string  $side  `tax`, or the `base` it is charged on
     */
    private static function added(Collection $rows, string $side, TaxCurrency $in): Metric
    {
        $sum = new MoneySum($in->code, $in->rates());

        foreach ($rows as $row) {
            $sum->add((string) $row->{$side}, (string) $row->code, $in->dayFor((string) $row->date), (int) $row->company_id);
        }

        return $in->refusal($rows->pluck('code')->all()) ?? Metric::summed($sum);
    }
}
