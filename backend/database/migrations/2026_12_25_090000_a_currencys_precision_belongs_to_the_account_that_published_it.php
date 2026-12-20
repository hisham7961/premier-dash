<?php

declare(strict_types=1);

use App\Domain\Money\CurrencyPrecision;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A currency's precision belongs to the Odoo account that published it.
 *
 * `currencies` was keyed on the ISO code alone — `2026_01_01_000300:44` is
 * `$table->string('code', 3)->unique()` — so one row served every account and the last
 * `res.currency` sync to run won every column of it: `decimal_places`, `rounding`,
 * `position`, `is_active`, `symbol`, `name`. That is the same namespacing gap
 * `currency_rates` had and had fixed in `2026_12_16_230000`, and the consequences here are
 * quieter but wider. `decimal_places` is read by `CurrencyPrecision::for()`, which decides
 * how many places EVERY figure on the platform prints at, and by
 * `FinancialReconciler` (:516-518), which derives the §31 Odoo-agreement tolerance from it —
 * so a second account whose administrator stored KWD at 2 took the first account's dinars
 * down to two decimals and widened its reconciliation tolerance from 0.001 to 0.01, with no
 * screen and no quality check showing that it had happened.
 *
 * The shape is the one the rates table already uses: the account joins the key, so two
 * accounts' answers sit side by side instead of overwriting one another.
 *
 * Two deliberate differences from `currency_rates`:
 *
 *  1. **The column is nullable**, and NULL means "this installation knows this currency, but
 *     no account claims it" — a row seeded locally or written before this migration on an
 *     installation with more than one account. Resolution reads the account's own row first
 *     and falls back to the unattributed one, so nothing that resolves today stops resolving.
 *  2. **The unique index is `NULLS NOT DISTINCT`** (PostgreSQL 15+). A plain unique index
 *     treats two NULLs as different values, which would let the unattributed row double on
 *     every sync — the exact bug `CurrencyRateMapper`'s docblock describes `company_key`
 *     solving with COALESCE. `NULLS NOT DISTINCT` is a full, non-partial index on
 *     (odoo_connection_id, code), so `upsert`'s `ON CONFLICT (odoo_connection_id, code)`
 *     matches it.
 *
 * Backfill. Where exactly one Odoo account exists, every existing row was published by it and
 * is attributed to it: that is a fact, not a guess, and it is the overwhelmingly common
 * installation. Where there are several, nothing records which one wrote the row — the old key
 * is precisely the reason — so those rows keep a NULL account and stand as the fallback until
 * each account's next `res.currency` sync writes its own. Inventing an attribution would be
 * worse than admitting we do not have one.
 *
 * Widening a unique key only narrows what collides, so no row moves and no row that fits the
 * old key can fail the new one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('currencies', function (Blueprint $table): void {
            $table->foreignId('odoo_connection_id')->nullable()->after('id')
                ->constrained()->cascadeOnDelete();
        });

        // One account: every row is its row. Several: we do not know, so we do not say.
        $connections = DB::table('odoo_connections')->orderBy('id')->pluck('id');

        if ($connections->count() === 1) {
            DB::table('currencies')->update(['odoo_connection_id' => $connections->first()]);
        }

        Schema::table('currencies', function (Blueprint $table): void {
            $table->dropUnique('currencies_code_unique');
        });

        // Raw, because the Blueprint has no NULLS NOT DISTINCT and the semantics are the point.
        DB::statement(
            'CREATE UNIQUE INDEX currencies_connection_code_unique '.
            'ON currencies (odoo_connection_id, code) NULLS NOT DISTINCT',
        );

        // The precision map is memoised for 30 minutes and keyed by code alone; its shape
        // changes here. Left stale it would serve the pre-migration answer to the first half
        // hour of requests.
        try {
            CurrencyPrecision::flush();
        } catch (Throwable) {
            // No cache store in a bare migrate — nothing to invalidate.
        }
    }

    public function down(): void
    {
        // Narrowing back collides wherever two accounts published the same code. Refuse rather
        // than drop one of them: a rollback that picks an account's precision at random is
        // worse than one that stops.
        $collisions = DB::table('currencies')
            ->select('code')
            ->groupBy('code')
            ->havingRaw('count(*) > 1')
            ->count();

        if ($collisions > 0) {
            throw new RuntimeException(
                "Cannot restore the account-blind key: {$collisions} currency codes are published ".
                'by more than one account. Remove the extra accounts\' currency rows first.',
            );
        }

        DB::statement('DROP INDEX currencies_connection_code_unique');

        Schema::table('currencies', function (Blueprint $table): void {
            $table->unique('code');
            $table->dropConstrainedForeignId('odoo_connection_id');
        });
    }
};
