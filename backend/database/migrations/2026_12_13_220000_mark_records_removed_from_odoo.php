<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When a record is deleted in Odoo, the mirror has no way of hearing about it.
 *
 * Incremental synchronisation reads by `write_date`: a record that no longer exists has no
 * write_date to read, so it sits in the mirror forever and keeps being counted. A cancelled
 * order deleted rather than cancelled, a draft invoice thrown away — each one leaves a
 * figure on the dashboard that Odoo itself no longer shows.
 *
 * `removed_at` is how the mirror says "Odoo no longer has this". It is set by the
 * reconciliation pass, which reads a model whole and compares what came back with what is
 * held; it is cleared again if the record comes back. Nothing is deleted locally: an audit
 * trail of what was once there is worth more than the row it occupies, and a reconciliation
 * run against a half-answered Odoo must be able to change its mind.
 */
return new class extends Migration
{
    /** The mirror tables whose rows feed a figure somebody reads. */
    private const TABLES = [
        'sales_orders',
        'sales_order_items',
        'invoices',
        'invoice_items',
        'payments',
        'purchase_orders',
        'purchase_order_items',
        'products',
        'partners',
        'inventory_balances',
        'inventory_lots',
        'inventory_movements',
        'accounting_entries',
        'accounting_entry_lines',
        'accounting_reconciliations',
        'shipments',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (! Schema::hasTable($table) || Schema::hasColumn($table, 'removed_at')) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) use ($table): void {
                $blueprint->timestampTz('removed_at')->nullable()->index("{$table}_removed_at_index");
            });
        }

        // What a reconciliation run found missing, and what it found again, belong on the
        // run that found them: a drift of three hundred records is a thing to look at, and
        // a line in a log file is not where the owner looks.
        if (Schema::hasTable('sync_jobs') && ! Schema::hasColumn('sync_jobs', 'records_removed')) {
            Schema::table('sync_jobs', function (Blueprint $blueprint): void {
                $blueprint->unsignedInteger('records_removed')->default(0);
                $blueprint->unsignedInteger('records_restored')->default(0);
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'removed_at')) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->dropColumn('removed_at');
            });
        }

        if (Schema::hasTable('sync_jobs') && Schema::hasColumn('sync_jobs', 'records_removed')) {
            Schema::table('sync_jobs', function (Blueprint $blueprint): void {
                $blueprint->dropColumn(['records_removed', 'records_restored']);
            });
        }
    }
};
