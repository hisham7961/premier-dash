<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The same conversion, with no division PostgreSQL picks the scale of.
 *
 * `premier_convert_money` reproduces one step of `CurrencyConverter::convert()`: the amount,
 * rounded to six decimals, divided by the source rate and rounded HALF UP at the twelfth
 * decimal, then multiplied by the target rate and rounded half up at the sixth. The
 * 2026_12_16_090000 form got the first rounding exactly right — it is done in integer space,
 * `sign(x) * div(2|x| + d, 2d)`, which is what rounding half away from zero means — and then
 * threw the exactness away on the next line by dividing that integer by 1e12.
 *
 * PostgreSQL chooses the result scale of a numeric division. For the quotients this function
 * produces it chooses eight decimals where the contract needs twelve, so the twelve-decimal
 * quotient the `div()` had just computed exactly was truncated four places before being
 * multiplied by `rate_to`. Measured: `premier_convert_money(3686776593.157331, 12.2, 11.95)`
 * returned 3611227892.477878 where `Brick\Math` returns ...477877, and `scale()` of the
 * intermediate printed 8. The gap widens with magnitude — at the top of `decimal(20,6)` the two
 * paths differed by 4.3e-4, not by one unit in the sixth place.
 *
 * No figure an owner can see moves: every published amount is rounded to its currency's own
 * precision by `Figures::money()`, two decimals or three, so a difference in the sixth decimal
 * is four orders of magnitude below the smallest displayable unit. What was damaged is the
 * doctrine this function is licensed under. `MoneyAggregator::sum()` folds the finance totals
 * in PHP and `sumByKey()` folds the directory and schedule balances in SQL, and above roughly a
 * billion base units in one cell the same money could be computed two ways — which is the
 * second financial engine section 8 forbids, arriving by arithmetic rather than by design.
 *
 * ## The fix
 *
 * Neither rounding depends on a scale PostgreSQL chooses, and the only division by a power of
 * ten is replaced by a multiplication, which numeric performs exactly (the scale of a product
 * is the sum of its factors' scales, and nothing is dropped):
 *
 *   1. `q` is the twelve-decimal quotient, as an exact integer scaled by 1e12 — unchanged.
 *   2. `q * rate_to` is exact: both are numerics of finite scale.
 *   3. the final half-up rounding at six decimals is the same integer-space identity,
 *      `sign(x) * div(2|x| + d, 2d)` with `d = 1e12`, and the result is brought back down by
 *      `* 0.000001` rather than by `/ 1000000`.
 *
 * Two forms that look like fixes and are not, both swept before this one was written: rounding
 * after the division — `round(div(...)/1e12, 12)` — changes nothing, because the digits are
 * already gone by the time `round` sees them; and applying `rate_to` before dividing moves the
 * problem without solving it, because PostgreSQL re-selects the scale on that division too.
 *
 * Verified against `Brick\Math` over the full `decimal(20,6)` range of the amount column, both
 * signs, with rates across the whole of `decimal(28,12)`: 0 disagreements in 10,000 draws per
 * band where the previous form disagreed in 100/400 at 1e11 and 216/400 at 1e14, plus the named
 * boundary case and the column's own extremes. `Tests\Feature\Money\SqlConversionEquivalenceTest`
 * holds that range and that case.
 *
 * `currency_rate_days` is not rebuilt: the calendar stores rates, not converted figures.
 *
 * A rate is never zero or negative here: `RateCalendar` stores NULL where `CurrencyConverter`
 * refuses, and a NULL rate makes this STRICT function return NULL, which the caller reads as
 * "no rate" rather than as a figure.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            create or replace function premier_convert_money(
                amount numeric,
                rate_from numeric,
                rate_to numeric
            ) returns numeric
            language sql
            immutable
            strict
            parallel safe
            as $$
                with q as (
                    -- The twelve-decimal quotient, half away from zero, as an exact integer
                    -- scaled by 1e12, then taken to the target rate. Both steps are exact.
                    select sign(amount) * div(
                        abs(round(amount, 6)) * 2000000000000::numeric + rate_from,
                        rate_from * 2
                    ) * rate_to as scaled
                )
                select sign(scaled) * div(
                    abs(scaled) * 2000000::numeric + 1000000000000::numeric,
                    2000000000000::numeric
                ) * 0.000001
                from q
            $$;
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            create or replace function premier_convert_money(
                amount numeric,
                rate_from numeric,
                rate_to numeric
            ) returns numeric
            language sql
            immutable
            strict
            parallel safe
            as $$
                select round(
                    (
                        sign(amount) * div(
                            abs(round(amount, 6)) * 2000000000000::numeric + rate_from,
                            rate_from * 2
                        )
                    ) / 1000000000000::numeric * rate_to,
                    6
                )
            $$;
        SQL);
    }
};
