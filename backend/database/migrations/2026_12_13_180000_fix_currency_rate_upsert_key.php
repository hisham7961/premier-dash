<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The exchange-rate table's unique key could not do its job.
 *
 * `currency_rates_unique` covered (currency_code, company_id, rate_date), and company_id is
 * nullable: in SQL two NULLs are not equal, so a company-independent rate never conflicted
 * with the copy already stored. Every sync inserted the whole shared rate series again.
 * Three syncs, three rows for the same day — and the converter picks one of them with
 * `orderByDesc('rate_date')->first()`, so which rate a report used depended on insertion
 * order. Odoo serves a shared series whenever a rate is not company-specific, so this was
 * waiting for the first live sync rather than hypothetical.
 *
 * The fix is a stored generated column that maps NULL to 0, so the key compares equal for
 * rows that mean the same thing. It is generated rather than written by the mapper because a
 * value the application maintains can be forgotten; this one cannot disagree with company_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Collapse what has already accumulated before the key can be enforced. The newest
        // row for a (currency, company, date) wins: a later sync read a later write_date.
        $removed = DB::delete(<<<'SQL'
            DELETE FROM currency_rates
            WHERE id NOT IN (
                SELECT MAX(id)
                FROM currency_rates
                GROUP BY currency_code, COALESCE(company_id, 0), rate_date
            )
        SQL);

        if ($removed > 0) {
            logger()->warning('Removed duplicate currency rates.', ['rows' => $removed]);
        }

        DB::statement('ALTER TABLE currency_rates ADD COLUMN company_key bigint GENERATED ALWAYS AS (COALESCE(company_id, 0)) STORED');

        Schema::table('currency_rates', function ($table): void {
            $table->dropUnique('currency_rates_unique');
            $table->unique(['currency_code', 'company_key', 'rate_date'], 'currency_rates_unique');
        });
    }

    public function down(): void
    {
        Schema::table('currency_rates', function ($table): void {
            $table->dropUnique('currency_rates_unique');
        });

        DB::statement('ALTER TABLE currency_rates DROP COLUMN company_key');

        Schema::table('currency_rates', function ($table): void {
            $table->unique(['currency_code', 'company_id', 'rate_date'], 'currency_rates_unique');
        });
    }
};
