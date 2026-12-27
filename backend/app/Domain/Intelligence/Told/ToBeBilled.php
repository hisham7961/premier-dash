<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Told;

use App\Domain\Money\Money;
use Illuminate\Support\Facades\DB;

/** What running subscriptions of the customers of a company bring when they renew, by day and source. */
final class ToBeBilled
{
    /**
     * One renews at the end of what is paid for, and again as often as it comes round. One that is to end, that is late
     * with its payment or paused, or of which no price is told is not in it.
     *
     * @return list<array{source: int, name: string, day: string, amount: Money, count: int}>
     */
    public static function of(int $company, string $from, string $to): array
    {
        $rows = DB::select(<<<'SQL'
            select source, name, day::text as day, currency, sum(greatest(price - case when reduction is not null and (reduction_ends_at is null or reduction_ends_at::date > day) then reduction else 0 end, 0)) as amount, count(*) as count
            from (
                select f.connect_source_id as source, s.name, f.currency, f.price, f.reduction, f.reduction_ends_at,
                    ((case when f.state = 'trial' then coalesce(f.trial_ends_at, f.to_at) else f.to_at end) at time zone coalesce(s.zone, 'Asia/Kuwait') + n * coalesce(f.every_count, 1) * ('1 ' || coalesce(f.every, 'month'))::interval)::date as day, f.ends_at
                from fabric_subscriptions f join connect_sources s on s.id = f.connect_source_id
                cross join lateral generate_series(0, case when f.every is null then 0 when f.every = 'day' then 366 when f.every = 'week' then 53 else 12 end) n
                where f.legal_entity_id = ? and f.gone_at is null and f.state in ('trial', 'active') and f.price > 0 and f.currency is not null and coalesce(f.to_at, f.trial_ends_at) >= ?::date - 1
            ) renewals
            where day between ?::date and ?::date and (ends_at is null or ends_at::date > day) group by source, name, day, currency order by day, source
            SQL, [$company, $from, $from, $to]);

        return array_map(static fn (object $one): array => ['source' => (int) $one->source, 'name' => (string) $one->name, 'day' => (string) $one->day, 'amount' => Money::fromDatabase($one->amount, trim((string) $one->currency)), 'count' => (int) $one->count], $rows);
    }
}
