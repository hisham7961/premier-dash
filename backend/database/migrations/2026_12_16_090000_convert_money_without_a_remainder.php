<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The same conversion, arrived at without computing a remainder.
 *
 * `premier_convert_money` has to reproduce one step of `CurrencyConverter::convert()` exactly:
 * the amount, rounded to six decimals, divided by the source rate and rounded HALF UP at the
 * twelfth decimal — half away from zero, as `Brick\Math\RoundingMode::HalfUp` does it.
 *
 * The first version got there the obvious way: take the integer quotient, take the remainder,
 * and round up when twice the remainder reaches the divisor. Correct, and expensive. Measured on
 * premier_bench, a product ranking over a year of sales converts 114,070 cells for each of three
 * money metrics, and that form cost about 2,200 ms of a 2,400 ms query — the `mod()` and the
 * second twelve-digit multiplication it needs, 342,000 times over.
 *
 * Rounding half away from zero needs neither. For a positive divisor,
 *
 *     round_half_up(x / d) = sign(x) * trunc((2|x| + d) / 2d)
 *
 * because adding half a divisor before truncating is what rounding half up means. One division,
 * no remainder, and the twelve-digit scaling folded into the constant that was there anyway. The
 * same query now runs in about 950 ms — as fast as the inexact `round(x / d, 12)` it replaces,
 * which is the point: exactness is no longer something performance has to be traded for.
 *
 * A rate is never zero or negative here: `RateCalendar` stores NULL where `CurrencyConverter`
 * refuses, and a NULL rate makes this STRICT function return NULL, which the caller reads as
 * "no rate" rather than as a figure.
 *
 * Verified against the form it replaces on 300,000 randomised amounts and rates, and against
 * `Brick\Math` itself by `Tests\Feature\Money\SqlConversionEquivalenceTest`.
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
                        (
                            div(round(amount, 6) * 1000000000000::numeric, rate_from)
                            + CASE
                                WHEN abs(mod(round(amount, 6) * 1000000000000::numeric, rate_from)) * 2
                                     >= rate_from
                                THEN sign(amount)
                                ELSE 0
                              END
                        ) / 1000000000000::numeric
                    ) * rate_to,
                    6
                )
            $$;
        SQL);
    }
};
