<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Commerce;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Economics\Contribution;
use App\Domain\Intelligence\Economics\Part;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\Told\ToldSources;
use App\Domain\Intelligence\Told\WhatAnOrderLeaves as Kind;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * What each order left. It reads the same rows as the figures of all orders together, so a page of orders comes to what
 * the page above it says.
 *
 * Advertising is put to an order only where the order itself names one campaign of the company, and then as an equal part
 * of what that campaign spent in the month. That is an assumption with its evidence and no share anybody approved.
 */
final readonly class LeftOfOrders
{
    public const string NEWEST = 'newest';

    /** Those that left least of what was ordered come first. What an order without a known cost left is not known, and it comes last. */
    public const string LEAST_LEFT = 'least_left';

    public const string MOST_LEFT = 'most_left';

    public function __construct(private CurrencyConverter $rates) {}

    /**
     * @param  array{source?: list<int>, country?: string, state?: string, search?: string, orders?: list<int>, losing?: bool}  $only
     * @return array{orders: list<OrderLeft>, all: int}
     */
    public function page(MetricContext $context, array $only = [], string $sort = self::NEWEST, int $page = 1, int $size = 25): array
    {
        $all = $this->narrowed(FactSource::query(ToldSources::STORE_LEFT, $context), $only);
        $byLeft = $sort !== self::NEWEST || ($only['losing'] ?? false);
        [$all, $rate] = $byLeft ? $this->turnedOver($all) : [$all, '1'];
        $left = "sum(case when f.kind = 'sale' then f.amount else -f.amount * {$rate} end) filter (where f.kind <> 'given_back')";
        // Goods in a currency without a rate have a cost nobody can take off here.
        $known = "bool_and(f.costed) and count(*) filter (where f.kind = 'sale' and f.amount is null or f.kind = 'goods' and {$rate} is null) = 0";
        // Every order has one row of its sale: where nothing is measured there is nothing to add up.
        $grouped = $byLeft ? (clone $all)->groupBy('h.id', 'h.on_day', 'h.total')->when($only['losing'] ?? false, static fn (Builder $some): Builder => $some->havingRaw("{$known} and {$left} < 0")) : (clone $all)->where('f.kind', Kind::SALE);
        $share = "case when {$known} then {$left} / nullif(h.total, 0) end";
        $order = match ($sort) {
            self::LEAST_LEFT => "{$share} asc nulls last, ", self::MOST_LEFT => "{$share} desc nulls last, ", default => '',
        };
        $rows = (clone $grouped)->selectRaw('h.id, count(*) over () as found')->orderByRaw($order.'h.on_day desc, h.id desc')->offset(($page - 1) * $size)->limit($size)->get();
        $ids = $rows->map(static fn (stdClass $one): int => (int) $one->id)->all();

        return ['orders' => $this->told($context, $ids), 'all' => (int) ($rows[0]->found ?? ($page > 1 ? DB::query()->fromSub($grouped->selectRaw('h.id'), 'those')->count() : 0))];
    }

    /**
     * Beside each cost the rate that turns it into the currency of its order on the day of the order, as it is told with the order.
     *
     * @return array{Builder, string} the rows, and the SQL of the rate: empty where none is known
     */
    private function turnedOver(Builder $rows): array
    {
        $pairs = (clone $rows)->whereRaw("f.currency <> h.currency and f.amount is not null and f.kind not in ('sale', 'given_back')")->distinct()
            ->selectRaw('f.legal_entity_id as company, f.currency as cost_currency, h.currency, h.on_day::text as day, '.FactSource::companyColumn(ToldSources::STORE_LEFT).' as book, '.FactSource::connectionColumn(ToldSources::STORE_LEFT).' as connection')->get();
        $rates = [];

        foreach ($pairs as $one) {
            $book = [CarbonImmutable::parse($one->day), $one->book === null ? null : (int) $one->book, $one->connection === null ? null : (int) $one->connection];
            ! $this->rates->canConvert($one->cost_currency, $one->currency, ...$book) || $rates[] = [(int) $one->company, $one->cost_currency, $one->currency, $one->day, (string) $this->rates->rateBetween($one->cost_currency, $one->currency, ...$book)];
        }

        if ($rates === []) {
            return [$rows, 'case when f.currency = h.currency then 1 end'];
        }

        $told = DB::query()->fromRaw('(values '.implode(', ', array_fill(0, count($rates), '(?::bigint, ?::text, ?::text, ?::date, ?::numeric)')).') as v (company, one, other, day, rate)', array_merge(...$rates));

        return [$rows->leftJoinSub($told, 'turn', static fn ($on) => $on->on('turn.company', '=', 'f.legal_entity_id')->on('turn.one', '=', 'f.currency')->on('turn.other', '=', 'h.currency')->on('turn.day', '=', 'h.on_day')), 'case when f.currency = h.currency then 1 else turn.rate end'];
    }

    /**
     * Of how many orders each cost is known, and of how many of these it is assumed.
     *
     * @param  array{source?: list<int>, country?: string}  $only
     * @return array<string, array{of: int, known: int, assumed: int}> by the cost
     */
    public function known(MetricContext $context, array $only = []): array
    {
        $rows = $this->narrowed(FactSource::query(ToldSources::STORE_LEFT, $context), $only)->whereIn('f.kind', Kind::COSTS)->groupBy('f.kind')
            ->selectRaw('f.kind, count(distinct f.parent_id) as of, count(distinct f.parent_id) filter (where f.amount is not null) as known, count(distinct f.parent_id) filter (where f.assumed) as assumed')->get();

        return $rows->mapWithKeys(static fn (stdClass $one): array => [$one->kind => ['of' => (int) $one->of, 'known' => (int) $one->known, 'assumed' => (int) $one->assumed]])->all();
    }

    /** @param  array<string, mixed>  $only */
    private function narrowed(Builder $rows, array $only): Builder
    {
        return $rows->when($only['source'] ?? null, static fn (Builder $some, array $these): Builder => $some->whereIn('h.connect_source_id', $these))
            ->when($only['orders'] ?? null, static fn (Builder $some, array $these): Builder => $some->whereIn('h.id', $these))
            ->when($only['country'] ?? null, static fn (Builder $some, string $it): Builder => $some->where('h.country', $it))
            ->when($only['state'] ?? null, static fn (Builder $some, string $it): Builder => $some->where('h.state', $it))
            ->when($only['search'] ?? null, static fn (Builder $some, string $it): Builder => $some->where(static fn (Builder $any): Builder => $any->where('h.number', ltrim($it, '# '))->orWhere('h.number', $it)->orWhere('h.key', $it)));
    }

    /**
     * @param  list<int>  $ids
     * @return list<OrderLeft> in the order of the numbers
     */
    private function told(MetricContext $context, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $rows = FactSource::query(ToldSources::STORE_LEFT, $context)->whereIn('h.id', $ids)->join('connect_sources as its', 'its.id', '=', 'h.connect_source_id')
            ->selectRaw('h.id, h.legal_entity_id, h.connect_source_id, its.name as source_name, h.key, h.number, h.on_day::text as day, h.state, h.country, h.currency, h.total, h.came_campaign, f.kind, f.currency as cost_currency, f.amount, f.assumed, f.untaxed, f.costed, '
                .FactSource::companyColumn(ToldSources::STORE_LEFT).' as book, '.FactSource::connectionColumn(ToldSources::STORE_LEFT).' as connection')->get()->groupBy('id');
        $advertised = $this->advertised($context, $rows->map(static fn ($its): stdClass => $its[0])->values()->all());
        $told = [];

        foreach ($ids as $id) {
            if ($rows->has($id)) {
                $told[] = $this->one($rows[$id]->all(), $advertised[$id] ?? null);
            }
        }

        return $told;
    }

    /** @param  non-empty-list<stdClass>  $rows */
    private function one(array $rows, ?Part $advertising): OrderLeft
    {
        $one = $rows[0];
        $sale = Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE);
        $costs = [];

        foreach (Kind::COSTS as $cost) {
            $its = array_values(array_filter($rows, static fn (stdClass $row): bool => $row->kind === $cost));

            if ($its !== []) {
                $costs[] = CostsOfASale::part($cost, $this->sum($one, $its, $cost));
            }
        }

        foreach ($rows as $row) {
            if ($row->kind === Kind::SALE && $row->amount !== null) {
                $sale = Metric::ok(Money::of($row->amount, $one->currency));
                $sale = $row->untaxed ? $sale->doubted((string) __('enterprise_commerce.left.untaxed', [], 'en'), (string) __('enterprise_commerce.left.untaxed', [], 'ar')) : $sale;
                $sale = $row->assumed ? $sale->doubted((string) __('enterprise_commerce.left.return_untold', [], 'en'), (string) __('enterprise_commerce.left.return_untold', [], 'ar')) : $sale;
            }
        }

        return new OrderLeft(
            (int) $one->id, (int) $one->legal_entity_id, (int) $one->connect_source_id, $one->source_name, $one->key, $one->number, $one->day, $one->state, $one->country, $one->currency,
            $one->total === null ? Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE) : Metric::ok(Money::of($one->total, $one->currency)), Contribution::of($sale, $advertising === null ? $costs : [...$costs, $advertising]), (bool) $one->costed,
        );
    }

    /**
     * One cost in the currency of the order, turned over at the rate of its day.
     *
     * @param  non-empty-list<stdClass>  $rows
     */
    private function sum(stdClass $order, array $rows, string $cost): Metric
    {
        $sum = Money::zero($order->currency);
        $isAssumed = false;

        foreach ($rows as $row) {
            if ($row->amount === null) {
                return Metric::unavailable($cost === Kind::GOODS ? Unavailable::NO_COST_BASIS : Unavailable::NOBODY_RECORDED_IT);
            }

            $amount = $this->turned(Money::of($row->amount, $row->cost_currency), $order);

            if ($amount === null) {
                return Metric::unavailable(Unavailable::MISSING_EXCHANGE_RATE);
            }

            $sum = $sum->plus($amount);
            $isAssumed = $isAssumed || $row->assumed;
        }

        return $isAssumed ? Metric::estimated($sum, (string) __('enterprise_commerce.left.cost_of_today', [], 'en'), basisAr: (string) __('enterprise_commerce.left.cost_of_today', [], 'ar')) : Metric::ok($sum);
    }

    private function turned(Money $amount, stdClass $order): ?Money
    {
        if ($amount->currency === $order->currency) {
            return $amount;
        }

        $on = CarbonImmutable::parse($order->day);
        [$book, $connection] = [$order->book === null ? null : (int) $order->book, $order->connection === null ? null : (int) $order->connection];

        return $this->rates->canConvert($amount->currency, $order->currency, $on, $book, $connection) ? $this->rates->convert($amount, $order->currency, $on, $book, connectionId: $connection) : null;
    }

    /**
     * @param  list<stdClass>  $orders
     * @return array<int, Part> by the number of the order. Nothing where the company has nobody who tells of advertising
     */
    private function advertised(MetricContext $context, array $orders): array
    {
        $companies = array_values(array_unique(array_map(static fn (stdClass $one): int => (int) $one->legal_entity_id, $orders)));
        $advertise = DB::table('connect_sources')->whereIn('legal_entity_id', $companies)->where('kind', 'ad_account')->distinct()->pluck('legal_entity_id')->map(intval(...))->all();
        $spent = $this->spent($context, array_values(array_filter($orders, static fn (stdClass $one): bool => $one->came_campaign !== null && in_array((int) $one->legal_entity_id, $advertise, true))));
        ['en' => $en, 'ar' => $ar] = CostsOfASale::called(CostsOfASale::ADVERTISING);
        $found = [];

        foreach ($orders as $one) {
            if (! in_array((int) $one->legal_entity_id, $advertise, true)) {
                continue;
            }

            $its = $spent["{$one->legal_entity_id}|{$one->came_campaign}|".substr($one->day, 0, 7)] ?? null;
            $share = $its === null ? null : $this->turned(Money::of(BigDecimal::of($its->spend)->dividedBy($its->orders, 6, RoundingMode::HalfUp), $its->currency), $one);
            $with = $its === null ? [] : ['campaign' => (string) $one->came_campaign, 'n' => (int) $its->orders, 'month' => substr($one->day, 0, 7)];
            $found[(int) $one->id] = $share === null ? Part::missing(CostsOfASale::ADVERTISING, $en, $ar, Metric::missing(Unavailable::NOBODY_RECORDED_IT, (string) __('enterprise_commerce.left.no_campaign', [], 'en'), (string) __('enterprise_commerce.left.no_campaign', [], 'ar')))
                : Part::from(CostsOfASale::ADVERTISING, $en, $ar, Metric::estimated($share, (string) __('enterprise_commerce.left.of_campaign', $with, 'en'), basisAr: (string) __('enterprise_commerce.left.of_campaign', $with, 'ar')));
        }

        return $found;
    }

    /**
     * What the campaigns these orders name spent in the month of the order, and how many orders of it name them: by their name
     * or by their key alike, and a sale that two sources tell of once.
     *
     * @param  list<stdClass>  $orders
     * @return array<string, stdClass> by company, campaign and month
     */
    private function spent(MetricContext $context, array $orders): array
    {
        $asked = [];

        foreach ($orders as $one) {
            $asked["{$one->legal_entity_id}|{$one->came_campaign}|".substr($one->day, 0, 7)] = [(int) $one->legal_entity_id, (string) $one->came_campaign, substr($one->day, 0, 7).'-01'];
        }

        if ($asked === []) {
            return [];
        }

        $rows = DB::select('with asked (company, campaign, month) as (values '.implode(', ', array_fill(0, count($asked), '(?::bigint, ?::text, ?::date)')).<<<'SQL'
            ), its as (
                select a.*, min(c.connect_source_id) as source, min(c.key) as key, min(c.name) as name from asked a
                join fabric_campaigns c on c.legal_entity_id = a.company and c.level = 'campaign' and c.gone_at is null and (c.key = a.campaign or c.name = a.campaign)
                group by 1, 2, 3 having count(*) = 1
            )
            select its.company, its.campaign, its.month::text as month, min(d.currency) as currency, sum(d.spend) as spend, (
                select json_agg(distinct word) from unnest(array[its.key, its.name]) as word where (select count(*) from fabric_campaigns c where c.legal_entity_id = its.company and c.level = 'campaign' and c.gone_at is null and (c.key = word or c.name = word)) = 1
            ) as words
            from its join fabric_ad_days d on d.legal_entity_id = its.company and d.connect_source_id = its.source and d.campaign_key = its.key and d.on_day >= its.month and d.on_day < its.month + interval '1 month' and d.gone_at is null
            group by its.company, its.campaign, its.month, its.key, its.name having count(distinct d.currency) = 1 and count(*) filter (where d.spend is null) = 0
            SQL, array_merge(...array_values($asked)));

        if ($rows === []) {
            return [];
        }

        $words = array_values(array_unique(array_merge(...array_map(static fn (stdClass $one): array => json_decode((string) $one->words, true), $rows))));
        $months = array_map(static fn (stdClass $one): string => $one->month, $rows);
        $whole = $context->withRange(DateRange::of(min($months), CarbonImmutable::parse(max($months))->endOfMonth()->toDateString(), 'custom'));
        $named = FactSource::query(ToldSources::STORE_ORDERS, $whole)->whereRaw('f.state not in '.ToldSources::SOLD)->whereIn('f.came_campaign', $words)->groupByRaw('1')
            ->selectRaw("f.legal_entity_id || '|' || f.came_campaign || '|' || to_char(f.on_day, 'YYYY-MM') as at, count(*) as number")->pluck('number', 'at');
        $told = [];

        foreach ($rows as $one) {
            $month = substr($one->month, 0, 7);
            $one->orders = array_sum(array_map(static fn (string $word): int => (int) ($named["{$one->company}|{$word}|{$month}"] ?? 0), json_decode((string) $one->words, true)));
            $one->orders > 0 && $told["{$one->company}|{$one->campaign}|{$month}"] = $one;
        }

        return $told;
    }
}
