<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The order a renewal came from, so revenue that MOVED is not reported as revenue that LEFT.
 *
 * Odoo's renewal flow does not extend the running order: it raises a successor, writes the
 * revenue onto that, and moves the predecessor to `5_renewed` — which is not a billing stage.
 * With no link between the two, `SubscriptionMovement::bridge()` could only see one contract
 * stop billing and another start, so a month in which every contract was renewed and nothing
 * was lost published revenue churn 100%, customer churn 100% and net revenue retention 0%.
 *
 * ## The field, and how it was established
 *
 * `sale.order.subscription_id` — Odoo labels it "Parent Contract" — is the many2one the
 * successor carries back to the order it renews. It is declared by the enterprise
 * `sale_subscription` module, alongside `origin_order_id` ("First contract") and the
 * `subscription_child_ids` inverse, and it was verified the only way an enterprise field name
 * can be: against that module's published translation catalogues for 19.0, which are generated
 * from the module and name
 * `sale_subscription.field_sale_order__subscription_id` exactly. Odoo's own 19.0 documentation
 * (`sales/subscriptions/renewals`) describes the behaviour the field implements — a confirmed
 * renewal quotation becomes its own sales order and a "Sales History" button then lists every
 * order attached to the same subscription. The community source carries none of it:
 * `addons/sale/models/sale_order.py` at 19.0 declares no subscription field at all.
 *
 * The *parent* link and not the *child* one, because a many2one mirrors as a column on the row
 * that carries it, while `subscription_child_ids` would need a second read and would answer the
 * same question backwards.
 *
 * ## Why this is safe on a database that does not have it
 *
 * `subscription_id` is registered as an OPTIONAL field in `ModelRegistry`, so
 * `CapabilityDiscovery::fieldsFor()` asks Odoo for it only when `fields_get` returned it. On a
 * community database, or an enterprise one without the Subscriptions app, the request is
 * byte-for-byte the request made before this migration existed and the column stays null —
 * which is "not known", not "no parent". The bridge therefore nets a renewal off only where it
 * can see the link, and goes on booking the whole amount as churn, with the limitation already
 * published, where it cannot.
 *
 * The cursor is cleared for the `sales_orders` step on accounts already known to carry the
 * subscription shape, exactly as `2026_12_18_090000_mirror_odoo_subscriptions` did and for the
 * same reason: incremental synchronisation reads by `write_date`, so an order that has not
 * changed since this release would never be read again and its new column would stay null for
 * ever. Nothing is deleted, nothing is written to Odoo, and the next run upserts over what is
 * already held.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_orders', function (Blueprint $table): void {
            // Odoo's id, not the mirror's: an order can be mirrored before its parent is, so a
            // foreign key would refuse the row. Resolved on read, the way
            // `subscription_plan_odoo_id` is.
            $table->unsignedBigInteger('subscription_parent_odoo_id')->nullable()->after('first_contract_date');
        });

        /*
         * Partial, like its neighbours: on a trading company's database every row here is null.
         * The lookup is always "which order names THIS one as its parent, on this account", so
         * the connection leads and the company follows — a company belongs to one connection, so
         * the pair is never less selective than the connection alone.
         */
        DB::statement('CREATE INDEX IF NOT EXISTS sales_orders_subscription_parent_index ON sales_orders (odoo_connection_id, subscription_parent_odoo_id, company_id) WHERE subscription_parent_odoo_id IS NOT NULL');

        if (Schema::hasTable('sync_checkpoints') && Schema::hasTable('odoo_connections')) {
            DB::table('sync_checkpoints')
                ->where('step_key', 'sales_orders')
                ->whereIn('odoo_connection_id', DB::table('odoo_connections')
                    ->where('subscription_state', 'discovered')
                    ->where('subscription_shape', 'sale_order_subscription')
                    ->select('id'))
                ->update([
                    'cursor_write_date' => null,
                    'backfill_complete' => false,
                    'full_import_completed_at' => null,
                    'full_import_provider' => null,
                    'full_import_mode' => null,
                ]);
        }
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS sales_orders_subscription_parent_index');

        Schema::table('sales_orders', function (Blueprint $table): void {
            $table->dropColumn('subscription_parent_odoo_id');
        });
    }
};
