<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Reconcile;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MissingExchangeRateException;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * What the rates in the books of a company say of two amounts in two currencies. What arrived never proves its own rate:
 * a part of the money would then always be the whole of it.
 */
final class RateOfTheDay
{
    /** What a payer or a bank takes for changing money lies within this share of the rate of the day. */
    public const NEAR = '0.03';

    /** So many lines of one payout at one rate say what the payer used, where the books have none. */
    private const ALIKE = 5;

    private const ONE = '1000000';

    /** How much of the one currency one unit of the other was on that day, or null where the books do not say. */
    public static function on(int $company, string $from, string $to, string $day): ?BigDecimal
    {
        $books = CompanyAuthority::companiesBehind($company);
        $converter = CurrencyConverter::make();
        $whose = $books === [] ? null : $converter->whoseRates($books);

        if ($whose === null) {
            return null;
        }

        try {
            $rate = $converter->convertAtOneTable(Money::of(self::ONE, $from), $to, CarbonImmutable::parse($day), $whose);
        } catch (MissingExchangeRateException) {
            return null;
        }

        $rate = BigDecimal::of((string) $rate->amount)->dividedBy(self::ONE, 12, RoundingMode::HalfUp);

        return $rate->isPositive() ? $rate : null;
    }

    /**
     * Of the ties in {@see WhatFollows::TABLE} whose rate only follows from their two amounts: near the rate of the day
     * they stand as they are. Far from it, what came is worth what it is on that day and not more. Where nobody publishes
     * a rate the lines of a payout speak for one another; a movement of the bank does not say how much it brings, and a
     * line that stands alone says that nobody confirmed it.
     */
    public static function confirm(int $company): void
    {
        $asked = DB::table(WhatFollows::TABLE)->where('is_implied', true)->distinct()->get(['currency', 'to_currency', 'rate_on']);

        if ($asked->isEmpty()) {
            return;
        }

        DB::statement('drop table if exists pg_temp.ties_rates');
        DB::statement('create temporary table ties_rates (currency char(3) not null, to_currency char(3) not null, on_day date not null, rate numeric(30, 12), primary key (currency, to_currency, on_day)) on commit drop');

        foreach ($asked->chunk(500) as $some) {
            DB::table('ties_rates')->insert($some->map(static fn (object $one): array => ['currency' => $one->currency, 'to_currency' => $one->to_currency, 'on_day' => $one->rate_on, 'rate' => (string) (self::on($company, $one->currency, $one->to_currency, $one->rate_on) ?? '') ?: null])->values()->all());
        }

        DB::statement(strtr(<<<'SQL'
            with usual as (
                select to_origin, to_key, currency, to_currency, percentile_disc(0.5) within group (order by rate) as rate from ties_found where is_implied and unit = 'payout' group by 1, 2, 3, 4
            ), alike as (
                select u.to_origin, u.to_key, u.currency, u.to_currency, u.rate, count(*) filter (where abs(f.rate / u.rate - 1) <= {near}) as lines
                from usual u join ties_found f on f.is_implied and f.unit = 'payout' and f.to_origin = u.to_origin and f.to_key = u.to_key and f.currency = u.currency and f.to_currency = u.to_currency group by 1, 2, 3, 4, 5
            ), judged as (
                select f.ctid as at, r.rate as published, case when r.rate is not null then abs(f.rate / r.rate - 1) <= {near} else a.lines >= {alike} and abs(f.rate / a.rate - 1) <= {near} end is true as is_near
                from ties_found f join ties_rates r on r.currency = f.currency and r.to_currency = f.to_currency and r.on_day = f.rate_on
                left join alike a on f.unit = 'payout' and a.to_origin = f.to_origin and a.to_key = f.to_key and a.currency = f.currency and a.to_currency = f.to_currency where f.is_implied
            )
            update ties_found f set
                amount = case when j.is_near then f.amount when j.published is not null then (f.amount * f.rate / j.published)::numeric(20, 6) when f.unit = 'payout' then f.amount end,
                rate = case when j.is_near then f.rate when j.published is not null then j.published when f.unit = 'payout' then f.rate end,
                rate_on = case when j.is_near or j.published is not null or f.unit = 'payout' then f.rate_on end,
                evidence = f.evidence || case when j.is_near and j.published is not null then '[{"code": "near_the_rate"}]'::jsonb else '[]' end,
                against = f.against || case when j.is_near then '[]'::jsonb when j.published is not null then '[{"code": "far_from_the_rate"}]' when f.unit = 'payout' then '[{"code": "rate_not_confirmed"}]' else '[{"code": "part_not_known"}]' end
            from judged j where f.ctid = j.at
            SQL, ['{near}' => self::NEAR, '{alike}' => (string) self::ALIKE]));
    }
}
