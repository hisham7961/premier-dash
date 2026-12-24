<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The same conversion, digit for digit, written so that PostgreSQL can put it into the statement.
 *
 * A function that holds a WITH is called once for every amount. A year of sales by product is two hundred
 * thousand amounts, and calling it was a quarter to a third of what such a page took. Without the WITH the
 * planner writes the arithmetic into the statement itself. A rate is never nought or negative here, so the
 * sign of the amount is the sign of the whole.
 *
 * `Tests\Feature\Money\SqlConversionEquivalenceTest` holds it to what `Brick\Math` returns.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            create or replace function premier_convert_money(amount numeric, rate_from numeric, rate_to numeric)
            returns numeric language sql immutable strict parallel safe
            as $$
                select sign(amount) * div(
                    div(abs(round(amount, 6)) * 2000000000000::numeric + rate_from, rate_from * 2)
                        * rate_to * 2000000::numeric + 1000000000000::numeric,
                    2000000000000::numeric
                ) * 0.000001
            $$;
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            create or replace function premier_convert_money(amount numeric, rate_from numeric, rate_to numeric)
            returns numeric language sql immutable strict parallel safe
            as $$
                with q as (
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
};
