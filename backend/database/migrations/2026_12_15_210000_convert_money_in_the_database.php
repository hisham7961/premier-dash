<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Two things conversion needs before it can happen in the database: the arithmetic, and a rate
 * it can join against.
 *
 * ## `premier_convert_money`
 *
 * The same arithmetic `App\Domain\Money\CurrencyConverter::convert()` performs, to the digit:
 *
 *   1. the cell subtotal is rounded to six decimals, because `Money::of()` does that on the way in;
 *   2. it is divided by the rate of its own currency against the company's base, to twelve
 *      decimals, rounding halves away from zero;
 *   3. that is multiplied by the rate of the reporting currency against the same base;
 *   4. the product is rounded to six decimals, halves away from zero.
 *
 * Step 2 is the delicate one. `a / r` in PostgreSQL does not give an exact quotient: numeric
 * division picks its own scale — sixteen significant digits — and rounds there. Rounding that
 * result again to twelve decimals can disagree with rounding the exact quotient once, when the
 * exact value sits within 1e-16 of a tie. It is a vanishingly rare disagreement and it is still
 * a disagreement, and a figure that differs from the authoritative one in the twelfth decimal
 * on one row in a billion is the beginning of a second financial engine.
 *
 * So the division is done on integers, where PostgreSQL is exact: `div()` for the quotient
 * truncated toward zero, `mod()` for the remainder, and one comparison to decide the tie. Twice
 * the remainder against the divisor is the half; `sign()` carries it away from zero, which is
 * what brick/math's HALF_UP means. Measured against the plain `round(a / r, 12)` on 119,080
 * cells of the benchmark dataset, exactness costs 5 ms in 400 — it is, to within noise, free.
 *
 * The function has no FROM clause on purpose: PostgreSQL inlines a SQL function that is a bare
 * expression, and will not inline one that selects from a subquery. The same arithmetic written
 * with a subquery measured 817 ms against this one's 697 on the query that motivated it.
 *
 * ## `currency_rate_days`
 *
 * A join cannot run a binary search over a rate series, prefer a company's own table over the
 * shared one, or decide that the nearest earlier rate is too old to use. Those are policy, they
 * live in `CurrencyConverter`, and they are not being reimplemented in SQL.
 *
 * Instead this table holds the ANSWER that policy gives, one row per company, base, currency and
 * day, built by `App\Domain\Money\RateCalendar` calling the converter itself. A row with a null
 * rate is not a gap in the table: it is the converter saying it would refuse that day, recorded
 * so a join can tell "no rate" apart from "not built yet". Coverage is therefore the table's own
 * date span, and a query outside it falls back to folding in PHP rather than quietly reporting
 * a figure as unavailable because nobody had built the calendar that far.
 *
 * It is derived data. Dropping it costs a rebuild and nothing else.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION premier_convert_money(
                amount numeric, rate_from numeric, rate_to numeric
            ) RETURNS numeric
            LANGUAGE sql
            IMMUTABLE STRICT PARALLEL SAFE
            AS $fn$
                SELECT round(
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
            $fn$;
        SQL);

        Schema::create('currency_rate_days', function (Blueprint $table): void {
            // COALESCE(company_id, 0). A fact row with no company converts against the reporting
            // currency as its base, which is the converter's own rule for a null company, so the
            // zero key carries a row per base rather than one.
            $table->unsignedBigInteger('company_key');
            $table->string('base_currency_code', 3);
            $table->string('currency_code', 3);
            $table->date('rate_date');

            // Null means the converter would refuse this day: no rate on or before it inside the
            // tolerance window, or one that is zero or negative. Recorded, not omitted.
            $table->decimal('rate', 28, 12)->nullable();

            $table->primary(
                ['company_key', 'base_currency_code', 'currency_code', 'rate_date'],
                'currency_rate_days_pk',
            );
        });

        // What the calendar was built from, so a reader can tell whether it still describes the
        // rate table. Without this a sync that corrects a rate leaves a calendar that disagrees
        // with the converter, and the disagreement is invisible: both return a figure, and only
        // one of them is right. The fingerprint is deliberately crude — how many rate rows there
        // are, the highest id, and the latest write — because a crude fingerprint that forces a
        // rebuild too often costs a rebuild, and a clever one that misses a change costs a wrong
        // number.
        Schema::create('currency_rate_calendar_state', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();   // always 1; one calendar per database
            $table->string('rate_fingerprint', 128);
            $table->unsignedInteger('tolerance_days');
            $table->date('covered_from');
            $table->date('covered_to');
            $table->unsignedInteger('rows_built');
            $table->timestamp('built_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('currency_rate_calendar_state');
        Schema::dropIfExists('currency_rate_days');
        DB::unprepared('DROP FUNCTION IF EXISTS premier_convert_money(numeric, numeric, numeric)');
    }
};
