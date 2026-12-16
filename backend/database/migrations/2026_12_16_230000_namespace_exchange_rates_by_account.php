<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * An exchange rate belongs to the Odoo account that published it.
 *
 * `currency_rates_unique` covered (currency_code, company_key, rate_date). Every mirrored
 * table in this schema is keyed `(odoo_connection_id, odoo_id)`; this one was not, because
 * its identity is the currency and the day rather than an Odoo id, and the connection was
 * left out of it.
 *
 * With one account that was invisible. With two it is a collision: both databases publish
 * USD against KWD for 1 June, maintained by different people at different rates, and the
 * second account's sync either overwrote the first's rate or — once the key is enforced —
 * failed outright on a unique violation. A rate is the most load-bearing number in the
 * product: every historical figure reported in another currency passes through one. Taking
 * the wrong account's rate silently restates the other account's history.
 *
 * Adding a column to a unique key only ever narrows what collides, so nothing that fits the
 * old key can fail the new one, and no existing row moves. An installation with one
 * connection is unaffected: its rows all carry the same connection id, so the new key
 * partitions them into the one group the old key already had.
 *
 * Two indexes are widened the same way, so a per-account lookup reaches a row by index
 * rather than by filtering the whole table after the fact.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Nothing to collapse first: the old key already forbade two rows per
        // (currency, company, day), so a duplicate under the new key cannot exist. Asserted
        // rather than assumed, because a migration that silently does nothing when its
        // premise is wrong is worse than one that stops.
        $duplicates = DB::table('currency_rates')
            ->selectRaw('odoo_connection_id, currency_code, company_key, rate_date, count(*) as copies')
            ->groupBy('odoo_connection_id', 'currency_code', 'company_key', 'rate_date')
            ->havingRaw('count(*) > 1')
            ->count();

        if ($duplicates > 0) {
            throw new RuntimeException(
                "currency_rates holds {$duplicates} groups that the account-scoped key would reject. ".
                'This cannot happen under the previous key and means the table was written to '.
                'outside the sync engine. Resolve by hand before migrating; nothing has been changed.',
            );
        }

        Schema::table('currency_rates', function ($table): void {
            $table->dropUnique('currency_rates_unique');
            $table->unique(
                ['odoo_connection_id', 'currency_code', 'company_key', 'rate_date'],
                'currency_rates_unique',
            );

            $table->dropIndex(['currency_code', 'rate_date']);
            $table->index(['odoo_connection_id', 'currency_code', 'rate_date']);
        });
    }

    public function down(): void
    {
        // Narrowing back can collide where two accounts published the same day. Refuse rather
        // than drop one of them: a rollback that loses a rate is worse than one that stops.
        $collisions = DB::table('currency_rates')
            ->selectRaw('currency_code, company_key, rate_date, count(*) as copies')
            ->groupBy('currency_code', 'company_key', 'rate_date')
            ->havingRaw('count(*) > 1')
            ->count();

        if ($collisions > 0) {
            throw new RuntimeException(
                "Cannot restore the account-blind key: {$collisions} (currency, company, date) groups ".
                'are published by more than one connection. Remove the extra connections\' rates first.',
            );
        }

        Schema::table('currency_rates', function ($table): void {
            $table->dropUnique('currency_rates_unique');
            $table->unique(['currency_code', 'company_key', 'rate_date'], 'currency_rates_unique');

            $table->dropIndex(['odoo_connection_id', 'currency_code', 'rate_date']);
            $table->index(['currency_code', 'rate_date']);
        });
    }
};
