<?php

declare(strict_types=1);

namespace App\Domain\Odoo;

use App\Models\OdooConnection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * What a connection holds, and what it would cost to remove it.
 *
 * Every foreign key that references `odoo_connections.id` is ON DELETE CASCADE — 39 of them
 * — and `companies` is one of them, with 33 more cascading keys of its own. So
 * `$connection->delete()` would take out every mirrored invoice, payment, order, customer
 * and product of that account, and with them the owner's OWN work: sales targets, inventory
 * thresholds, notification rules, tax settings, tax category assignments, and which staff
 * could see which company. One statement, no prompt, nothing recoverable.
 *
 * V3 §9 says deleting a connection must not silently delete its data, and asks for a
 * separate explicit retention or deletion workflow with safeguards. This is that workflow,
 * and it has two answers rather than one:
 *
 *   KEEP THE DATA — disable the connection. Nothing is read from Odoo for it again; every
 *   mirrored row stays exactly where it is and keeps reading correctly, because the rows are
 *   addressed by `(odoo_connection_id, odoo_id)` and that id still resolves. This is the
 *   right answer for an account the owner has stopped using but whose history still matters.
 *   There is deliberately no way to drop the connection row and keep its rows: the row IS
 *   the provenance those records are required to preserve (V3 §13).
 *
 *   DELETE THE DATA — purge the mirror explicitly, then remove the connection. Two separate
 *   authorised steps, in that order, each confirmed. The model refuses to be deleted while
 *   it still holds anything, so there is no path — HTTP, console or tinker — where the
 *   cascade fires as a side effect of something else.
 */
final class ConnectionRetention
{
    /**
     * Every table keyed by `odoo_connection_id`, except the connection itself.
     *
     * `ConnectionRetentionTest::the_table_list_covers_every_table_keyed_by_a_connection`
     * compares this, together with {@see self::CONNECTION_RECORD_TABLES}, with the live schema,
     * so a table added later cannot quietly escape the inventory and be deleted without ever
     * being counted.
     *
     * @var list<string>
     */
    public const SCOPED_TABLES = [
        'accounting_reconciliations', 'accounting_entry_lines', 'accounting_entries',
        'invoice_taxes', 'invoice_items', 'invoices', 'payments',
        // Before `sales_orders`, whose cascade would otherwise take the observations with it
        // mid-purge and leave the count in the returned inventory describing rows that an
        // earlier statement had already removed.
        'subscription_observations', 'subscription_observation_runs',
        'sales_order_items', 'sales_orders', 'purchase_order_items', 'purchase_orders',
        'inventory_movements', 'shipments', 'inventory_balances', 'inventory_lots',
        'inventory_locations', 'warehouses',
        'product_company_costs', 'products', 'product_categories', 'partners',
        'taxes', 'tax_groups', 'fiscal_positions', 'journals', 'accounting_accounts',
        // `currencies` beside the rates it prices: both are res.currency's, and both belong to
        // the account that published them, since the migration that gave the table an
        // odoo_connection_id so one account's administrator could not rewrite another's
        // precision. A row no account claims — the column is nullable — is not this account's
        // and is left alone by the purge's own `where odoo_connection_id = ?`.
        'currencies', 'currency_rates', 'units_of_measure', 'subscription_plans',
        // Before `companies`, for the same reason the observations are before `sales_orders`:
        // a reconciliation line is keyed to a company and would be taken by its cascade.
        'reconciliation_checks', 'reconciliation_runs',
        'sync_completeness_checks', 'sync_errors', 'sync_jobs', 'sync_checkpoints',
        'sync_runs', 'odoo_capabilities',
        // Last: 33 further cascading keys hang off it, which is the point of listing it here.
        'companies',
    ];

    /**
     * Tables that describe the connection rather than hold anything under it.
     *
     * Keyed by `odoo_connection_id` like the rest, and deleted with the connection like the
     * rest, but deliberately NOT part of the mirror: a host approval is a security record about
     * where this account may connect, not a row of the owner's business. Keeping it out of
     * `holdsData()` matters, because otherwise a connection that was added and approved and has
     * never synchronised anything would report that it holds data and refuse to be removed until
     * the owner "purged" a single approval row. The inventory exists so the choice is made with
     * accurate numbers; one of its numbers meaning something else would defeat it.
     *
     * Still purged, and still counted — under its own heading, where it reads as what it is.
     *
     * @var list<string>
     */
    public const CONNECTION_RECORD_TABLES = [
        'odoo_host_approvals',
    ];

    /**
     * Tables that name a connection as a FILTER and survive its removal.
     *
     * A dashboard the owner arranged is their own work, and §38 lets them point one at a single
     * connection the way it can be pointed at a single company. That key is `nullOnDelete`, not
     * `cascadeOnDelete`: removing the connection widens the dashboard back to everything the
     * reader may see, and keeps the layout they built.
     *
     * Listed so the schema check still accounts for every `odoo_connection_id` in the database,
     * and listed apart so the purge never touches it: counting a dashboard as mirrored data
     * would have the owner "purge" their own screens to remove an account, and cascading it
     * would delete work Odoo never held.
     *
     * @var list<string>
     */
    public const CONNECTION_FILTER_TABLES = [
        'dashboards',
    ];

    /**
     * Local configuration that is NOT Odoo's and would go with the companies: the owner's own
     * work, reported separately because losing it is the part nobody expects.
     *
     * @var list<string>
     */
    public const LOCAL_CONFIGURATION_TABLES = [
        'sales_targets', 'inventory_thresholds', 'notification_rules',
        'company_tax_settings', 'tax_category_assignments', 'user_company_access',
        'company_business_activities',
    ];

    /**
     * What this account holds right now.
     *
     * @return array{mirror: array<string, int>, mirror_total: int, connection_records: array<string, int>, connection_records_total: int, local_configuration: array<string, int>, local_configuration_total: int, companies: list<array{id:int, name:string}>}
     */
    public static function inventory(OdooConnection $connection): array
    {
        $companyIds = DB::table('companies')->where('odoo_connection_id', $connection->id)->pluck('id')->all();

        $mirror = [];

        foreach (self::SCOPED_TABLES as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'odoo_connection_id')) {
                continue;
            }

            $count = DB::table($table)->where('odoo_connection_id', $connection->id)->count();

            if ($count > 0) {
                $mirror[$table] = $count;
            }
        }

        $records = [];

        foreach (self::CONNECTION_RECORD_TABLES as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'odoo_connection_id')) {
                continue;
            }

            $count = DB::table($table)->where('odoo_connection_id', $connection->id)->count();

            if ($count > 0) {
                $records[$table] = $count;
            }
        }

        $local = [];

        foreach (self::LOCAL_CONFIGURATION_TABLES as $table) {
            if ($companyIds === [] || ! Schema::hasTable($table) || ! Schema::hasColumn($table, 'company_id')) {
                continue;
            }

            $count = DB::table($table)->whereIn('company_id', $companyIds)->count();

            if ($count > 0) {
                $local[$table] = $count;
            }
        }

        return [
            'mirror' => $mirror,
            'mirror_total' => array_sum($mirror),
            'connection_records' => $records,
            'connection_records_total' => array_sum($records),
            'local_configuration' => $local,
            'local_configuration_total' => array_sum($local),
            'companies' => DB::table('companies')
                ->where('odoo_connection_id', $connection->id)
                ->orderBy('sequence')
                ->get(['id', 'name'])
                ->map(fn (object $c): array => ['id' => (int) $c->id, 'name' => (string) $c->name])
                ->all(),
        ];
    }

    public static function holdsData(OdooConnection $connection): bool
    {
        foreach (self::SCOPED_TABLES as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'odoo_connection_id')) {
                continue;
            }

            if (DB::table($table)->where('odoo_connection_id', $connection->id)->exists()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Delete this account's mirrored rows, and the local configuration that hangs off its
     * companies. Odoo is not contacted and nothing is written to it.
     *
     * One transaction: a purge that half-finished would leave orders without their lines and
     * a dashboard quietly reporting smaller numbers.
     *
     * @return array{mirror: array<string, int>, mirror_total: int, connection_records: array<string, int>, connection_records_total: int, local_configuration: array<string, int>, local_configuration_total: int, companies: list<array{id:int, name:string}>}
     */
    public static function purge(OdooConnection $connection): array
    {
        $inventory = self::inventory($connection);

        DB::transaction(function () use ($connection): void {
            foreach ([...self::SCOPED_TABLES, ...self::CONNECTION_RECORD_TABLES] as $table) {
                if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'odoo_connection_id')) {
                    continue;
                }

                DB::table($table)->where('odoo_connection_id', $connection->id)->delete();
            }
        });

        // Its history is gone, so the claim that history was fully imported goes with it.
        $connection->forceFill([
            'initial_sync_completed_at' => null,
            'verified_at' => null,
            'health_state' => 'unknown',
        ])->save();

        return $inventory;
    }

    /**
     * Refuse to let a connection be deleted while it still holds anything.
     *
     * Registered on the model's `deleting` event, so it guards every path rather than one
     * controller: a console script, a tinker session and a future endpoint are all stopped
     * the same way.
     */
    public static function assertSafeToDelete(OdooConnection $connection): void
    {
        if (! self::holdsData($connection)) {
            return;
        }

        $inventory = self::inventory($connection);

        throw new RuntimeException(sprintf(
            "Connection '%s' still holds %s mirrored row(s) across %d table(s)%s. "
            .'Deleting it would cascade through all of them. Disable the connection to keep its data, '
            .'or purge the data explicitly first.',
            $connection->name,
            number_format($inventory['mirror_total']),
            count($inventory['mirror']),
            $inventory['local_configuration_total'] > 0
                ? sprintf(
                    ', plus %s row(s) of local configuration (%s)',
                    number_format($inventory['local_configuration_total']),
                    implode(', ', array_keys($inventory['local_configuration'])),
                )
                : '',
        ));
    }
}
