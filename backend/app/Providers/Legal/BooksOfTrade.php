<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Business\Subscriptions\SubscriptionAvailability;
use App\Domain\Business\Subscriptions\SubscriptionState;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\CustomerKind;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\MetricDefinition;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\StatisticsPanel;
use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\Derived\DealingsInTheBooks;
use App\Domain\Legal\Derived\PartOfTrade;
use App\Domain\Legal\Derived\Traded;
use App\Domain\Legal\Derived\TradeInTheBooks;
use App\Domain\Legal\EntityBooks;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\ExchangeRates;
use App\Domain\Money\MoneySum;
use App\Models\LegalEntity;
use App\Models\OdooConnection;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * What an entity traded in, out of the mirrored books: the lines {@see LinesOfTrade} adds up to turnover
 * and purchases, each with what it was, so that the parts of either never come to more than the whole.
 *
 * Expenses and orders are the registered figures, asked of the engine that owns them.
 */
final readonly class BooksOfTrade implements TradeInTheBooks
{
    private const YES = 'yes';

    private const NO = 'no';

    /** A service, of which Odoo says no more and nobody else said anything. */
    private const SOME_SERVICE = 'some_service';

    /**
     * What a line was, or null where nothing says. A payment in advance is entered under a product of its
     * own, a service, whatever it was an advance on.
     */
    private const KIND = 'coalesce(said.supply_kind, case when f.is_downpayment then null else coalesce(class.kind, case'
        ." when product.product_type in ('consu', 'product') then '".CrossBorderVocabulary::GOODS."'"
        ." when product.product_type = 'service' then '".self::SOME_SERVICE."' end) end)";

    /** Whose country it is: that of the business the contact belongs to. */
    private const COUNTRY = "nullif(upper(trim(coalesce(business.country_code, ''))), '')";

    private const SUPPLIER_COUNTRY = 'coalesce('.self::COUNTRY.', said.supplier_country)';

    public function __construct(private QueryEngine $engine, private RecordSets $books) {}

    public function sold(LegalEntity $entity, array $companies, CarbonImmutable $from, CarbonImmutable $to, string $currency, ?PartOfTrade $only, string $by, ?ExchangeRates $at = null): array|Metric
    {
        return self::added(
            $this->lines(FactSource::INVOICE_LINES, $entity, $companies, $from, $to)->selectRaw(self::COUNTRY.' as country'),
            self::partOf($only), $currency,
            $by === DealingsInTheBooks::BY_STATE
                ? ['state' => "nullif(trim(business.state_name), '')"]
                : ['customer' => CustomerKind::sql('business')],
            $at,
        );
    }

    public function bought(LegalEntity $entity, array $companies, CarbonImmutable $from, CarbonImmutable $to, string $currency, ?PartOfTrade $only, ?ExchangeRates $at = null): array|Metric
    {
        return self::added($this->suppliers($entity, $companies, $from, $to), self::partOf($only), $currency, at: $at);
    }

    /**
     * What a line is certainly not is asked first, so that a service, goods from the next street and goods
     * of another category are left out whatever else nobody said of them.
     */
    public function broughtIn(LegalEntity $entity, array $companies, CarbonImmutable $from, CarbonImmutable $to, string $currency, ?PartOfTrade $only, ?ExchangeRates $at = null): array|Metric
    {
        $home = strtoupper(trim((string) $entity->country_code));
        [$isMeant, $bound] = self::partOf($only);
        $kind = self::KIND;
        $no = "'".self::NO."'";

        return self::added($this->suppliers($entity, $companies, $from, $to), [
            "case when {$isMeant} = {$no} or {$kind} <> '".CrossBorderVocabulary::GOODS."' or said.dispatch_country = ? or said.destination_country <> ? then {$no}"
                .' when said.dispatch_country is null and '.self::SUPPLIER_COUNTRY." = ? then {$no}"
                ." when {$kind} is null then '".Traded::KIND_NOT_SAID."'"
                ." when said.dispatch_country is null or said.destination_country is null then '".Traded::ORIGIN_NOT_SAID."'"
                ." else {$isMeant} end",
            [...$bound, $home, $home, $home, ...$bound],
        ], $currency, at: $at);
    }

    /** By the line, and by its document where Odoo did not say which taxes the line carries. */
    public function untaxed(LegalEntity $entity, array $companies, CarbonImmutable $from, CarbonImmutable $to, string $currency, ?ExchangeRates $at = null): array|Metric
    {
        return self::added(
            $this->suppliers($entity, $companies, $from, $to)->where(static fn (Builder $free) => $free
                ->whereRaw("f.tax_odoo_ids::text = '[]'")
                ->orWhere(static fn (Builder $unsaid) => $unsaid->whereNull('f.tax_odoo_ids')->whereNotExists(static fn (Builder $tax) => $tax
                    ->from('invoice_taxes as tax')->whereColumn('tax.invoice_id', 'f.invoice_id')->whereNull('tax.removed_at')))),
            ["'".Traded::ABROAD_WITHOUT_A_TAX."'", []], $currency, at: $at,
        );
    }

    /** One renewed into another is the same subscription, and began when the first of them did. */
    public function subscriptions(array $companies, CarbonImmutable $on): ?int
    {
        $day = $on->toDateString();
        $keeps = OdooConnection::query()->whereKey(EntityBooks::connectionsOf($companies))->get()
            ->contains(static fn (OdooConnection $account): bool => SubscriptionAvailability::of($account)->isDiscovered());

        return ! $keeps ? null : $this->books->rows(FactSource::SUBSCRIPTIONS, $companies, $day, $day)
            ->whereIn('f.subscription_state', SubscriptionState::LIVE)
            ->whereRaw('coalesce(f.first_contract_date, f.subscription_start_date, '.BusinessTime::localDate('f.date_order').') <= ?', [$day])
            ->count();
    }

    public function published(string $name, array $companies, CarbonImmutable $from, CarbonImmutable $to, string $currency, ?ExchangeRates $at = null): Metric
    {
        $figure = MetricRegistry::get($name);

        if ($at !== null) {
            return $this->atOtherRates($figure, $companies, $from, $to, $currency, $at);
        }

        $panel = new StatisticsPanel(
            id: 'legal_'.$name, section: 'legal', label: $figure->label, labelAr: $figure->labelAr,
            description: $figure->description, descriptionAr: $figure->descriptionAr, metrics: [$name],
        );

        return $this->books->ask(
            $companies, $from, $to,
            fn (MetricContext $over): Metric => $this->engine->run(AnalyticsQuery::forTheBooks($panel, $over)->overWholeSet(), $over)->totals[$name],
            $currency,
        );
    }

    /**
     * A registered figure at rates that are not those of the books, which are the only ones the engine
     * knows: the same rows, added up as the figure says, each amount at the rate of its own day.
     *
     * @param  list<int>  $companies
     */
    private function atOtherRates(MetricDefinition $figure, array $companies, CarbonImmutable $from, CarbonImmutable $to, string $currency, ExchangeRates $at): Metric
    {
        [$code, $day] = [FactSource::currencyColumn($figure->source), FactSource::dateExpression($figure->source)];
        $sum = new MoneySum($currency, $at);
        $rows = $this->books->rows($figure->source, $companies, $from->toDateString(), $to->toDateString())
            ->selectRaw("{$code} as code, {$day} as day, f.company_id, {$figure->expression} as amount")
            ->groupByRaw("{$code}, {$day}, f.company_id")->orderByRaw("{$day}, {$code}, f.company_id")
            ->get();

        foreach ($rows as $row) {
            $sum->add((string) $row->amount, (string) $row->code, CarbonImmutable::parse((string) $row->day), (int) $row->company_id);
        }

        return Metric::summed($sum);
    }

    /**
     * Whether a line is of the part asked about, as SQL with what is bound in it: yes, no, or why nobody
     * can say.
     *
     * @return array{0: string, 1: list<string>}
     */
    private static function partOf(?PartOfTrade $only): array
    {
        $kind = self::KIND;
        [$yes, $no] = ["'".self::YES."'", "'".self::NO."'"];
        $unsaid = "when {$kind} is null then '".Traded::KIND_NOT_SAID."'";

        return match ($only?->of) {
            null => [$yes, []],
            PartOfTrade::GOODS => ["case {$unsaid} when {$kind} = '".CrossBorderVocabulary::GOODS."' then {$yes} else {$no} end", []],
            PartOfTrade::SERVICES => ["case {$unsaid} when {$kind} = '".CrossBorderVocabulary::GOODS."' then {$no} else {$yes} end", []],
            PartOfTrade::ONLINE => ["case {$unsaid} when {$kind} = '".self::SOME_SERVICE."' then '".Traded::ONLINE_NOT_SAID."'"
                ." when {$kind} = '".CrossBorderVocabulary::ELECTRONICALLY_SUPPLIED."' then {$yes} else {$no} end", []],
            // The whole path as Odoo writes it, or the beginning of one that goes further down.
            PartOfTrade::CATEGORY => ["case when coalesce(trim(category.complete_name), '') = '' then '".Traded::CATEGORY_NOT_SAID."'"
                ." when lower(trim(category.complete_name)) = lower(?) or starts_with(lower(category.complete_name), lower(?)) then {$yes} else {$no} end",
                [(string) $only->category, $only->category.' /']],
        };
    }

    /** @param  list<int>  $companies */
    private function suppliers(LegalEntity $entity, array $companies, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return $this->lines(null, $entity, $companies, $from, $to)->selectRaw(self::SUPPLIER_COUNTRY.' as country');
    }

    /**
     * Every line of one side of trade, with what is on record of it.
     *
     * @param  string|null  $source  the registered record set of sales, or null for purchases, which have none
     * @param  list<int>  $companies
     */
    private function lines(?string $source, LegalEntity $entity, array $companies, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        [$first, $last] = [$from->toDateString(), $to->toDateString()];

        return ($source === null ? LinesOfTrade::purchases($companies, $first, $last) : $this->books->rows($source, $companies, $first, $last))
            ->leftJoin('partners as business', static fn (JoinClause $join) => $join
                ->whereRaw('business.odoo_id = coalesce(h.commercial_partner_odoo_id, h.partner_odoo_id)')
                ->on('business.odoo_connection_id', '=', 'h.odoo_connection_id')->whereNull('business.removed_at'))
            ->leftJoin('products as product', LinesOfTrade::product(...))
            ->leftJoin('product_categories as category', LinesOfTrade::category(...))
            ->leftJoin('cross_border_facts as said', LinesOfTrade::said($entity))
            ->leftJoin('supply_classifications as class', LinesOfTrade::classified($entity))
            ->select('f.*');
    }

    /**
     * The lines in one currency, each amount at the rate of its own day. What takes away stands apart from
     * what adds, because a line nobody can place moves the figure one way or the other: a credit note
     * takes away, and so does a line that sets off an advance or a discount on an ordinary invoice.
     *
     * @param  array{0: string, 1: list<string>}  $counts  as {@see self::partOf()} answers
     * @param  array<string, string>  $by  what else sets the rows apart: its name, and the expression it is read from
     * @return list<array<string, mixed>>|Metric
     */
    private static function added(Builder $lines, array $counts, string $currency, array $by = [], ?ExchangeRates $at = null): array|Metric
    {
        $lines->selectRaw('('.$counts[0].') as counts', $counts[1])->selectRaw('(f.price_subtotal * f.sign < 0) as takes_away');

        foreach ($by as $name => $expression) {
            $lines->selectRaw($expression.' as '.$name);
        }

        $about = ['country', ...array_keys($by), 'counts'];
        $apart = [...$about, 'takes_away', 'currency_code', 'invoice_date', 'company_id'];

        // Under the alias the registered figures are written against.
        $groups = DB::query()->fromSub($lines, 'f')->where('counts', '<>', self::NO)
            ->select($apart)->selectRaw(LinesOfTrade::value().' as amount')
            ->groupBy($apart)->orderBy('invoice_date')->orderBy('currency_code')->orderBy('company_id')
            ->get();

        $rows = [];
        $rates = $at ?? CurrencyConverter::make();

        foreach ($groups as $group) {
            $of = array_intersect_key((array) $group, array_flip($about));
            $key = json_encode($of, JSON_THROW_ON_ERROR);
            $rows[$key] ??= [...$of, 'counts' => $group->counts === self::YES ? true : $group->counts, 'invoiced' => new MoneySum($currency, $rates), 'credited' => new MoneySum($currency, $rates)];
            $rows[$key][$group->takes_away ? 'credited' : 'invoiced']
                ->add((string) $group->amount, (string) $group->currency_code, CarbonImmutable::parse((string) $group->invoice_date), (int) $group->company_id);
        }

        return array_map(static fn (array $row): array => [
            ...$row, 'invoiced' => Metric::summed($row['invoiced']), 'credited' => Metric::summed($row['credited']),
        ], array_values($rows));
    }
}
