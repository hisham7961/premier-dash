<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The rate calendar's shared rows belong to an account too.
 *
 * `currency_rate_days` is the transcript of `CurrencyConverter`'s rate policy, read by the SQL
 * fold so that a figure computed in the database and a figure computed in PHP cannot disagree
 * about which rate governs a day. Its key was (company_key, base, currency, day).
 *
 * `company_key` is COALESCE(company_id, 0), and the zero key stands for a fact row with no
 * company of its own. With one Odoo account that is unambiguous. With two it is the same
 * collision the rate table itself had: both accounts' company-independent series map to key
 * zero, the second rebuild overwrites the first's rows, and the fast path then converts one
 * account's figures at the other's rates while the PHP path — now account-aware — converts
 * them at the right ones. Two engines, two answers, no error: the exact failure this table
 * was built to make impossible.
 *
 * So the key gains `connection_key`, and every row records the account whose rate policy
 * produced it. The table is derived; it is truncated here and rebuilt by `premier:rate-calendar`
 * rather than migrated row by row, because a rebuild is a few seconds and a half-migrated
 * calendar is a calendar nobody can prove right. `isFresh()` reports false against an empty
 * calendar, so the fast path stays off and figures keep coming from PHP until the rebuild runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::drop('currency_rate_days');

        Schema::create('currency_rate_days', function (Blueprint $table): void {
            // The account whose rate table this answer was read from. Never zero: every rate
            // belongs to a connection, and a company determines its own.
            $table->unsignedBigInteger('connection_key');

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
                ['connection_key', 'company_key', 'base_currency_code', 'currency_code', 'rate_date'],
                'currency_rate_days_pk',
            );
        });

        // Force a rebuild: the state row's fingerprint no longer describes an empty table, and
        // `isFresh()` compares the two. Deleting it says "never built", which is true.
        DB::table('currency_rate_calendar_state')->delete();
    }

    public function down(): void
    {
        Schema::drop('currency_rate_days');

        Schema::create('currency_rate_days', function (Blueprint $table): void {
            $table->unsignedBigInteger('company_key');
            $table->string('base_currency_code', 3);
            $table->string('currency_code', 3);
            $table->date('rate_date');
            $table->decimal('rate', 28, 12)->nullable();

            $table->primary(
                ['company_key', 'base_currency_code', 'currency_code', 'rate_date'],
                'currency_rate_days_pk',
            );
        });

        DB::table('currency_rate_calendar_state')->delete();
    }
};
