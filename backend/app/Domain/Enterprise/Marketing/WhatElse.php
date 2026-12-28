<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Marketing;

use App\Domain\Access\Permissions;
use App\Domain\Fabric\Contracts\Span;
use App\Domain\Fabric\History\Changes;
use App\Domain\Intelligence\Seasons\Season;
use App\Domain\Intelligence\Seasons\Seasons;
use App\Domain\Strategy\Said;
use App\Domain\Support\ReadOnce;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * What else happened in the days somebody compares: a season, a promotion, articles that were gone, a shop that told of
 * no order, another campaign whose budget was changed too, and what changed at the campaign itself.
 *
 * Each of them could move the same figures. Finding none is no proof that there was none: what nobody is connected for is
 * told as not looked at.
 */
final class WhatElse
{
    /** Points of a hundred by which the share taken off the price has to differ. */
    private const PROMOTED = 5;

    private const LEAST_ORDERS = 20;

    /**
     * What rests on the orders of the shops or on their stock is told to who may read these, and named as not looked at to
     * who may not.
     *
     * @param  array{0: string, 1: string}  $before
     * @param  array{0: string, 1: string}  $since
     * @param  ?array{0: int, 1: string}  $campaign  source and key; what changed there is told, and it is not among the others
     * @return array{found: list<array{kind: string, said: Said}>, unseen: list<Said>}
     */
    public static function between(AdFigures $figures, array $before, array $since, ?array $campaign = null): array
    {
        $companies = $figures->companies();
        $maySell = $figures->mayRead(Permissions::ENTERPRISE_VIEW_COMMERCE);
        // Out of stock is said of articles that sold before: it is told by both.
        $mayStock = $maySell && $figures->mayRead(Permissions::ENTERPRISE_VIEW_SUPPLY);
        $found = [];
        $unseen = [];

        foreach (self::seasons($companies, $before, $since) as $said) {
            $found[] = ['kind' => 'season', 'said' => $said];
        }

        $orders = $maySell ? self::sold($companies, $before, $since) : null;

        if ($orders === null) {
            $unseen[] = self::say($maySell ? 'unseen.orders' : 'unseen.orders_kept');
        } else {
            array_push($found, ...$orders);
        }

        $gone = $mayStock ? self::gone($companies, $before, $since) : null;

        if ($gone === null) {
            $unseen[] = self::say($mayStock ? 'unseen.stock' : 'unseen.stock_kept');
        } elseif ($gone > 0) {
            $found[] = ['kind' => 'stock', 'said' => self::say('found.stock', ['n' => $gone])];
        }

        array_push($found, ...self::changed($companies, $before, $since, $campaign));

        return ['found' => $found, 'unseen' => $unseen];
    }

    /**
     * A season that stands in one of the two spans only, or in unlike parts of them.
     *
     * @param  list<int>  $companies
     * @return list<Said>
     */
    private static function seasons(array $companies, array $before, array $since): array
    {
        $found = [];

        foreach (Seasons::between($before[0], $since[1], CountriesSoldTo::in($companies)) as $season) {
            [$was, $is] = [self::within($season, $before), self::within($season, $since)];

            if (abs($was - $is) >= 2 || ($was === 0) !== ($is === 0)) {
                $found[] = self::say('found.season', ['season' => self::named($season), 'before' => $was, 'since' => $is]);
            }
        }

        return $found;
    }

    /** @param  array{0: string, 1: string}  $span */
    private static function within(Season $season, array $span): int
    {
        return $season->touches(...$span) ? (int) CarbonImmutable::parse(max($season->from, $span[0]))->diffInDays(CarbonImmutable::parse(min($season->to, $span[1])), true) + 1 : 0;
    }

    /**
     * Whether prices were taken down more than before, and whether there were days on which the shop told of no order.
     *
     * @param  list<int>  $companies
     * @return list<array{kind: string, said: Said}>|null null where no shop is connected
     */
    private static function sold(array $companies, array $before, array $since): ?array
    {
        $frame = self::frame($before[0], $since[1]);
        $days = ReadOnce::of('orders by day '.implode(',', $companies).implode($frame), static fn () => DB::table('fabric_orders')->whereIn('legal_entity_id', $companies)->whereNull('gone_at')->whereRaw('is_test is not true')->whereBetween('on_day', $frame)
            ->groupBy('on_day')->selectRaw('on_day::text as day, count(*) as orders, count(*) filter (where coalesce(reduction, 0) > 0 or coupon is not null) as cheaper')->get())
            ->filter(static fn (stdClass $one): bool => $one->day >= $before[0] && $one->day <= $since[1]);

        if ($days->isEmpty()) {
            return null;
        }

        $sum = static fn (array $span, string $of): int => (int) $days->filter(static fn (stdClass $one): bool => $one->day >= $span[0] && $one->day <= $span[1])->sum($of);
        $found = [];
        [$was, $is] = [$sum($before, 'orders'), $sum($since, 'orders')];

        if ($was >= self::LEAST_ORDERS && $is >= self::LEAST_ORDERS) {
            [$first, $then] = [intdiv($sum($before, 'cheaper') * 1000, $was), intdiv($sum($since, 'cheaper') * 1000, $is)];

            if (abs($then - $first) >= self::PROMOTED * 10) {
                $found[] = ['kind' => 'promotion', 'said' => self::say('found.promotion', ['before' => self::tenth($first), 'since' => self::tenth($then)])];
            }
        }

        $silent = [];

        for ($day = CarbonImmutable::parse($since[0]); $day->toDateString() <= $since[1]; $day = $day->addDay()) {
            if (! $days->contains('day', $day->toDateString())) {
                $silent[] = $day->toDateString();
            }
        }

        // A shop that sells every other day has days without an order all the time.
        $quietBefore = self::length($before) - $days->filter(static fn (stdClass $one): bool => $one->day >= $before[0] && $one->day <= $before[1])->count();

        if ($silent !== [] && $quietBefore === 0) {
            $found[] = ['kind' => 'outage', 'said' => self::say('found.outage', ['n' => count($silent), 'first' => $silent[0]])];
        }

        return $found;
    }

    /**
     * Articles that sold in the first span and stood at nought on a day of the second, each store with its last count up to
     * that day. Null where nobody counts stock.
     *
     * @param  list<int>  $companies
     */
    private static function gone(array $companies, array $before, array $since): ?int
    {
        if (DB::table('fabric_stock')->whereIn('legal_entity_id', $companies)->whereNull('gone_at')->whereBetween('on_day', $since)->doesntExist()) {
            return null;
        }

        return (int) DB::scalar(<<<'SQL'
            with sold as (
                select distinct l.legal_entity_id, lower(btrim(l.sku)) as sku from fabric_order_lines l join fabric_orders o on o.id = l.parent_id
                where o.legal_entity_id = any(?) and o.on_day between ? and ? and o.gone_at is null and l.sku is not null
            ), counts as materialized (
                select distinct legal_entity_id, connect_source_id, place_key, on_day from fabric_stock where legal_entity_id = any(?) and on_day <= ? and gone_at is null
            ), standing as (
                select on_a.legal_entity_id, on_a.on_day as day, c.connect_source_id, c.place_key, max(c.on_day) as on_day
                from (select distinct legal_entity_id, on_day from counts where on_day >= ?) as on_a join counts c on c.legal_entity_id = on_a.legal_entity_id and c.on_day <= on_a.on_day group by 1, 2, 3, 4
            ), counted as (
                select t.legal_entity_id, lower(btrim(s.sku)) as sku, t.day, sum(coalesce(s.free, s.on_hand)) as free
                from standing t join fabric_stock s on s.legal_entity_id = t.legal_entity_id and s.connect_source_id = t.connect_source_id and s.place_key = t.place_key and s.on_day = t.on_day
                where s.gone_at is null and s.sku is not null group by 1, 2, 3
            )
            select count(distinct (c.legal_entity_id, c.sku)) from counted c join sold using (legal_entity_id, sku) where c.free <= 0
            SQL, [$ids = '{'.implode(',', $companies).'}', ...$before, $ids, $since[1], $since[0]]);
    }

    /**
     * @param  list<int>  $companies
     * @param  ?array{0: int, 1: string}  $campaign
     * @return list<array{kind: string, said: Said}>
     */
    private static function changed(array $companies, array $before, array $since, ?array $campaign): array
    {
        $its = $others = [];

        foreach (self::steps($companies, $before[0], $since[1]) as $one) {
            $isIts = $campaign !== null && $one['source'] === $campaign[0] && ($one['key'] === $campaign[1] || $one['campaign'] === $campaign[1]);

            if ($isIts && in_array($one['field'], ['audience', 'learning', 'state', 'bidding', 'countries'], true)) {
                $its[$one['field']] = $one['day'];
            } elseif (! $isIts && $one['field'] === 'budget_day' && $one['day'] >= $since[0] && Disruption::percent((string) $one['was'], (string) $one['is'])?->abs()->isGreaterThanOrEqualTo(Disruption::SHARP) === true) {
                $others[$one['source'].':'.$one['key']] = true;
            }
        }

        $found = [];

        foreach ($its as $field => $day) {
            $found[] = ['kind' => $field, 'said' => self::say('found.'.$field, ['day' => $day])];
        }

        if ($others !== []) {
            $found[] = ['kind' => 'others', 'said' => self::say('found.others', ['n' => count($others)])];
        }

        return $found;
    }

    /**
     * What was changed at the campaigns, their sets and their advertisements, each on the day of its own account.
     *
     * @param  list<int>  $companies
     * @return list<array{source: int, key: string, field: string, day: string, was: mixed, is: mixed, campaign: ?string, level: string, name: string}>
     */
    public static function steps(array $companies, string $from, string $to): array
    {
        [$first, $last] = self::frame($from, $to);
        $steps = ReadOnce::of('changes of campaigns '.implode(',', $companies).$first.$last, static fn (): array => self::read($companies, $first, $last));

        return array_values(array_filter($steps, static fn (array $one): bool => $one['day'] >= $from && $one['day'] <= $to));
    }

    /** Several campaigns are looked at over spans that nearly are the same: whole quarters are read, and once. @return array{0: string, 1: string} */
    private static function frame(string $from, string $to): array
    {
        return [CarbonImmutable::parse($from)->startOfQuarter()->toDateString(), CarbonImmutable::parse($to)->endOfQuarter()->toDateString()];
    }

    /**
     * @param  list<int>  $companies
     * @return list<array{source: int, key: string, field: string, day: string, was: mixed, is: mixed, campaign: ?string, level: string, name: string}>
     */
    private static function read(array $companies, string $from, string $to): array
    {
        $steps = Changes::among($companies, 'campaigns', ['budget_day', 'state', 'learning', 'audience', 'bidding', 'countries'], new Span(CarbonImmutable::parse($from, 'UTC'), CarbonImmutable::parse($to, 'UTC')));

        if ($steps === []) {
            return [];
        }

        $zones = DB::table('connect_sources')->whereIn('legal_entity_id', $companies)->whereIn('id', array_unique(array_column($steps, 'source')))->pluck('zone', 'id');
        $names = DB::table('fabric_campaigns')->whereIn('legal_entity_id', $companies)->whereIn('connect_source_id', array_unique(array_column($steps, 'source')))->whereIn('key', array_values(array_unique(array_column($steps, 'key'))))
            ->get(['connect_source_id', 'key', 'campaign_key', 'level', 'name'])->keyBy(static fn (stdClass $one): string => $one->connect_source_id.':'.$one->key);

        return array_map(static function (array $one) use ($zones, $names): array {
            $its = $names[$one['source'].':'.$one['key']] ?? null;

            return array_diff_key($one, ['at' => true]) + ['day' => $one['at']->setTimezone($zones[$one['source']] ?? 'UTC')->toDateString(), 'campaign' => $its?->campaign_key, 'level' => $its->level ?? 'campaign', 'name' => $its->name ?? $one['key']];
        }, $steps);
    }

    /** @return array{en: string, ar: string} */
    public static function named(Season $season): array
    {
        return ['en' => (string) __('enterprise_marketing.seasons.'.$season->key, [], 'en'), 'ar' => (string) __('enterprise_marketing.seasons.'.$season->key, [], 'ar')];
    }

    /** @param  array{0: string, 1: string}  $span */
    private static function length(array $span): int
    {
        return (int) CarbonImmutable::parse($span[0])->diffInDays(CarbonImmutable::parse($span[1]), true) + 1;
    }

    private static function tenth(int $thousandths): string
    {
        return (string) BigDecimal::ofUnscaledValue($thousandths, 1)->strippedOfTrailingZeros();
    }

    /** @param  array<string, mixed>  $with */
    private static function say(string $what, array $with = []): Said
    {
        return Said::of('enterprise_marketing.else.'.$what, $with);
    }
}
