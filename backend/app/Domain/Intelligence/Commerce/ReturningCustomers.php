<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Commerce;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\Segmentation\RfmSettings;
use App\Domain\Intelligence\Segmentation\SegmentRules;
use App\Domain\Intelligence\Told\ToldSources;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Who buys again, after how long, and what they come to.
 *
 * A customer is the digest a store gives in place of a name, counted inside one company: the same digest in two companies
 * is two customers here, for nobody was asked whether they may be laid together. An order without a digest belongs to
 * nobody and is counted as such. When a customer began is the day of the first order that was read, and one whom the store
 * does not call new on that day bought before anything was read and begins in no month: that he came back is told, and when
 * he began is not. Where no store says whether an order was the first, the customer was first seen then and may have bought
 * before; how many these are stands beside each figure.
 */
final readonly class ReturningCustomers
{
    /** Months looked at after the first one. */
    public const int MONTHS = 12;

    /** Customers of a month before the part that came back is told: one of three is no third of anything. */
    public const int LEAST = 10;

    /** Months after the first order over which the worth of a customer is told. */
    public const array HORIZONS = [3, 6, 12];

    public function __construct(private CurrencyConverter $rates) {}

    /**
     * @param  list<int>|null  $stores
     * @return list<array{began: string, number: int, unsure: int, again: list<?string>}> out of a hundred who ordered again in each month after, and null where that month is not over
     */
    public function byMonth(MetricContext $context, ?array $stores = null, ?string $country = null): array
    {
        $last = CarbonImmutable::parse($context->range->endDate());
        // A month that is still running would look like one in which few came back.
        $over = $last->isSameDay($last->endOfMonth()) ? $last->startOfMonth() : $last->startOfMonth()->subMonth();
        $from = $over->subMonths(self::MONTHS - 1);
        $first = $this->known($context, $stores, $country)->orderByRaw('f.legal_entity_id, f.customer, f.on_day, f.id')->selectRaw('distinct on (f.legal_entity_id, f.customer) f.legal_entity_id as company, f.customer as who, f.on_day as first_day, f.is_first_order');
        $orders = $this->known($context, $stores, $country)->joinSub($first, 'x', static fn ($on) => $on->on('x.company', '=', 'f.legal_entity_id')->on('x.who', '=', 'f.customer'))
            ->whereRaw('x.is_first_order is not false and x.first_day >= ?::date and x.first_day <= ?::date', [$from->toDateString(), $over->endOfMonth()->toDateString()])->distinct()
            ->selectRaw("x.company, x.who, x.is_first_order is null as is_unsure, date_trunc('month', x.first_day)::date as began, date_trunc('month', f.on_day)::date as month");
        $rows = DB::query()->fromSub($orders, 'o')->groupByRaw('1, 2')->orderByRaw('1, 2')
            ->selectRaw('o.began::text as began, ((extract(year from o.month) - extract(year from o.began)) * 12 + extract(month from o.month) - extract(month from o.began))::int as after, count(*) as customers, count(*) filter (where o.is_unsure) as unsure')->get();
        $told = [];

        foreach ($rows->groupBy('began') as $began => $months) {
            $number = (int) ($months->firstWhere('after', 0)->customers ?? 0);
            $by = $months->pluck('customers', 'after');
            $came = (int) CarbonImmutable::parse($began)->diffInMonths($over);
            $told[] = ['began' => (string) $began, 'number' => $number, 'unsure' => (int) ($months->firstWhere('after', 0)->unsure ?? 0), 'again' => array_map(static fn (int $after): ?string => $after > $came || $number < self::LEAST ? null : (string) BigDecimal::of((int) ($by[$after] ?? 0))->multipliedBy(100)->dividedBy($number, 2, RoundingMode::HalfUp), range(1, self::MONTHS - 1))];
        }

        return $told;
    }

    /**
     * Of all who bought in the days: how many bought more than once so far, and how long the second order took. One whose store
     * says that this was not the first order came back, whatever was read of the orders before.
     *
     * @param  list<int>|null  $stores
     * @return array{customers: int, again: int, unsure: int, days: ?int, unnamed: int} `unsure` bought once here, and no store says whether that was the first time
     */
    public function again(MetricContext $context, ?array $stores = null, ?string $country = null): array
    {
        $of = DB::query()->fromSub($this->known($context, $stores, $country)->selectRaw('f.legal_entity_id as company, f.customer, f.on_day, f.is_first_order, row_number() over (partition by f.legal_entity_id, f.customer order by f.on_day, f.id) as turn'), 'o')
            ->groupBy('o.company', 'o.customer')->havingRaw('max(o.on_day) >= ?::date', [$context->range->startDate()])
            ->selectRaw('count(*) > 1 or bool_or(o.is_first_order is false) as is_again, bool_and(o.is_first_order is null) as is_untold, min(o.on_day) filter (where o.turn = 2) - min(o.on_day) as days');
        $one = DB::query()->fromSub($of, 'c')->selectRaw('count(*) as customers, count(*) filter (where is_again) as again, count(*) filter (where not is_again and is_untold) as unsure, percentile_disc(0.5) within group (order by days) filter (where days is not null) as days')->first();
        $unnamed = $this->orders($context, $stores, $country)->whereNull('f.customer')->whereRaw('f.on_day >= ?::date', [$context->range->startDate()])->count();

        return ['customers' => (int) $one->customers, 'again' => (int) $one->again, 'unsure' => (int) $one->unsure, 'days' => $one->days === null ? null : (int) $one->days, 'unnamed' => $unnamed];
    }

    /**
     * How recently, how often and for how much, by the limits the company set for its customers and the names it gave each group.
     *
     * @param  list<int>|null  $stores
     * @return array{groups: list<array{id: string, en: string, ar: string, about_en: string, about_ar: string, customers: int, orders: int, amount: Money, each: Money}>, untold: int, days: int}
     */
    public function groups(MetricContext $context, ?array $stores = null, ?string $country = null): array
    {
        $settings = RfmSettings::current();
        $last = $context->range->endDate();
        $year = $this->known($context, $stores, $country)->whereRaw('f.on_day > ?::date - ?::int', [$last, $settings->windowDays]);
        [$ours, $theirs, $untold] = [$this->turning(clone $year, $context, $context->reportingCurrency), $this->turning(clone $year, $context, $settings->currency), 0];

        $score = static fn (string $figure, array $cuts, bool $isFewBest): string => 'case '.implode(' ', array_map(static fn (int $at, int|string $cut): string => "when {$figure} <= {$cut} then ".($isFewBest ? 5 - $at : $at + 1), array_keys($cuts), $cuts)).' else '.($isFewBest ? 1 : 5).' end';
        $of = $year->groupBy('f.legal_entity_id', 'f.customer')->selectRaw("count(*) as orders, ?::date - max(f.on_day) as since, sum(f.total * {$ours[0]}) as amount, sum(f.total * {$theirs[0]}) as limits, count(*) filter (where ({$ours[0]}) is null or ({$theirs[0]}) is null) as untold", [$last, ...$ours[1], ...$theirs[1], ...$ours[1], ...$theirs[1]]);
        $cuts = array_map(static fn (string $one): string => (string) BigDecimal::of($one), $settings->monetaryAmounts);
        $rows = DB::query()->fromSub($of, 'c')->groupByRaw('1, 2, 3, 4')->selectRaw($score('c.since', $settings->recencyDays, true).' as r, '.$score('c.orders', $settings->frequencyOrders, false).' as f, '.$score('c.limits', $cuts, false).' as m, c.untold > 0 as is_untold, count(*) as customers, sum(c.orders) as orders, sum(c.amount) as amount')->get();
        $groups = [];

        foreach ($rows as $one) {
            if ($one->is_untold) {
                $untold += (int) $one->customers;

                continue;
            }

            $rule = SegmentRules::match((int) $one->r, (int) $one->f, (int) $one->m);
            $its = $groups[$rule['id']] ?? ['id' => $rule['id'], 'en' => $rule['label'], 'ar' => $rule['label_ar'], 'about_en' => $rule['description'], 'about_ar' => $rule['description_ar'], 'customers' => 0, 'orders' => 0, 'amount' => Money::of('0', $context->reportingCurrency)];
            $groups[$rule['id']] = [...$its, 'customers' => $its['customers'] + (int) $one->customers, 'orders' => $its['orders'] + (int) $one->orders, 'amount' => $its['amount']->plus(Money::of($one->amount, $context->reportingCurrency))];
        }

        usort($groups, static fn (array $one, array $other): int => $other['amount']->amount->compareTo($one['amount']->amount));

        return ['groups' => array_map(static fn (array $one): array => [...$one, 'amount' => $one['amount']->rounded(), 'each' => Money::of($one['amount']->amount->dividedBy($one['customers'], 6, RoundingMode::HalfUp), $context->reportingCurrency)->rounded()], $groups), 'untold' => $untold, 'days' => $settings->windowDays];
    }

    /**
     * What a customer had ordered so many months after the first order: seen, and promised of nobody. Only those are in it who
     * began in the year that ended so many months before the last day, so that each had the whole time to come back.
     *
     * @param  list<int>|null  $stores
     * @return list<array{months: int, customers: int, again: int, orders: int, each: ?Money, untold: int, unsure: int}> `each` is null under the least number
     */
    public function worth(MetricContext $context, ?array $stores = null, ?string $country = null): array
    {
        $last = CarbonImmutable::parse($context->range->endDate());
        [$turn, $given] = $this->turning($this->known($context, $stores, $country), $context, $context->reportingCurrency);
        $first = $this->known($context, $stores, $country)->orderByRaw('f.legal_entity_id, f.customer, f.on_day, f.id')->selectRaw('distinct on (f.legal_entity_id, f.customer) f.legal_entity_id as company, f.customer as who, f.on_day as first_day, f.is_first_order');

        return array_map(function (int $months) use ($context, $stores, $country, $last, $turn, $given, $first): array {
            $until = $last->subMonthsNoOverflow($months);
            $each = $this->known($context, $stores, $country)->joinSub(clone $first, 'x', static fn ($on) => $on->on('x.company', '=', 'f.legal_entity_id')->on('x.who', '=', 'f.customer'))
                ->whereRaw('x.is_first_order is not false and x.first_day > ?::date and x.first_day <= ?::date and f.on_day < x.first_day + make_interval(months => ?)', [$until->subYearNoOverflow()->toDateString(), $until->toDateString(), $months])
                ->groupBy('x.company', 'x.who')->selectRaw("bool_or(x.is_first_order is null) as is_unsure, count(*) as orders, sum(f.total * {$turn}) as amount, count(*) filter (where ({$turn}) is null) as untold", [...$given, ...$given]);
            $told = DB::query()->fromSub($each, 'c')->selectRaw('count(*) filter (where untold = 0) as customers, count(*) filter (where untold = 0 and orders > 1) as again, coalesce(sum(orders) filter (where untold = 0), 0) as orders, sum(amount) filter (where untold = 0) as amount, count(*) filter (where untold > 0) as untold, count(*) filter (where untold = 0 and is_unsure) as unsure')->first();

            return [
                'months' => $months, 'customers' => (int) $told->customers, 'again' => (int) $told->again, 'orders' => (int) $told->orders, 'untold' => (int) $told->untold, 'unsure' => (int) $told->unsure,
                'each' => (int) $told->customers < self::LEAST ? null : Money::of(BigDecimal::of((string) $told->amount)->dividedBy((int) $told->customers, 6, RoundingMode::HalfUp), $context->reportingCurrency)->rounded(),
            ];
        }, self::HORIZONS);
    }

    /**
     * What turns the amount of an order into one currency, at the rate of the last day.
     *
     * @return array{0: string, 1: list<int|string>}
     */
    private function turning(Builder $orders, MetricContext $context, string $into): array
    {
        $rates = [];

        foreach ($orders->distinct()->get(['f.legal_entity_id', 'f.currency']) as $one) {
            $book = FactSource::bookOf((int) $one->legal_entity_id);

            if ($one->currency !== $into && $this->rates->canConvert($one->currency, $into, $context->range->end, ...$book)) {
                $rates[] = [(int) $one->legal_entity_id, $one->currency, (string) $this->rates->convert(Money::of('1', $one->currency), $into, $context->range->end, $book['companyId'], connectionId: $book['connectionId'])->amount];
            }
        }

        return ['case when f.currency = ? then 1'.str_repeat(' when f.legal_entity_id = ? and f.currency = ? then ?::numeric', count($rates)).' end', [$into, ...array_merge(...$rates ?: [[]])]];
    }

    /** @param  list<int>|null  $stores */
    private function known(MetricContext $context, ?array $stores, ?string $country): Builder
    {
        return $this->orders($context, $stores, $country)->whereNotNull('f.customer');
    }

    /**
     * Everything up to the last day, for whether somebody is new cannot be seen in the days themselves.
     *
     * @param  list<int>|null  $stores
     */
    private function orders(MetricContext $context, ?array $stores, ?string $country): Builder
    {
        $all = $context->withRange(DateRange::of('2000-01-01', $context->range->endDate(), 'custom'));

        return FactSource::query(ToldSources::STORE_ORDERS, $all)->whereRaw('f.state not in '.ToldSources::SOLD)
            ->when($stores !== null, static fn (Builder $its): Builder => $its->whereIn('f.connect_source_id', $stores))->when($country !== null, static fn (Builder $its): Builder => $its->where('f.country', $country));
    }
}
