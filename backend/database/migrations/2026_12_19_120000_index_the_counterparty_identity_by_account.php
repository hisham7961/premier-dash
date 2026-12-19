<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The counterparty identity is a pair, and so are the indexes that serve it.
 *
 * `2026_12_13_190000_index_the_customer_identity` indexed the expression that WAS the identity:
 * `COALESCE(commercial_partner_odoo_id, partner_odoo_id)` on its own, under `company_id`. The
 * identity is now `(odoo_connection_id, COALESCE(…))` — an Odoo id names a partner only inside one
 * Odoo database, and Odoo numbers every database's partners from 1, so two connected accounts
 * collide on every one of them.
 *
 * What that costs without these indexes: `PartnerIdentity::heads()` and `contacts()` sort on
 * `(odoo_connection_id, COALESCE(…))` for their `DISTINCT ON`, and the directories group and
 * filter on the same pair. The old index leads with `company_id`, which a query filtering by
 * connection cannot use as a prefix, so the partner mirror was scanned in full to build one page.
 *
 * Added rather than edited. The earlier migration has run on the owner's database and on every
 * environment built from it; rewriting it would leave an installation whose schema does not match
 * its migration history, and no `migrate` would ever repair it. The old indexes are left in place:
 * `company_id` first still serves the per-company reads on the same tables, and dropping an index
 * that is still used to save a few megabytes is a trade in the wrong direction.
 *
 * `IF NOT EXISTS` throughout, like its predecessor, so a database that already carries one of
 * these from a hand-applied fix is not a failed migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        // The two document tables that carry their own commercial-partner column. Company stays in
        // the key after the connection: every read is narrowed to the caller's companies as well,
        // and a company belongs to exactly one connection, so the pair is never less selective.
        DB::statement('CREATE INDEX IF NOT EXISTS sales_orders_counterparty_identity_index ON sales_orders (odoo_connection_id, (COALESCE(commercial_partner_odoo_id, partner_odoo_id)), company_id)');
        DB::statement('CREATE INDEX IF NOT EXISTS invoices_counterparty_identity_index ON invoices (odoo_connection_id, (COALESCE(commercial_partner_odoo_id, partner_odoo_id)), company_id)');

        // Payments and purchase orders carry no commercial-partner column — Odoo writes none on
        // `account.payment` or `purchase.order` — so their identity is resolved through the partner
        // mirror and applied as a set of contact ids, which every caller now pairs with an
        // `odoo_connection_id` predicate. This is the index that predicate needs.
        DB::statement('CREATE INDEX IF NOT EXISTS payments_connection_partner_index ON payments (odoo_connection_id, partner_odoo_id, company_id)');
        DB::statement('CREATE INDEX IF NOT EXISTS purchase_orders_connection_partner_index ON purchase_orders (odoo_connection_id, partner_odoo_id, company_id)');

        // The mirror itself: `heads()`, `contacts()`, `matching()` and `profilesFor()` all narrow
        // by connection and then group or sort on the commercial expression.
        DB::statement('CREATE INDEX IF NOT EXISTS partners_counterparty_identity_index ON partners (odoo_connection_id, (COALESCE(commercial_partner_odoo_id, odoo_id)))');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS sales_orders_counterparty_identity_index');
        DB::statement('DROP INDEX IF EXISTS invoices_counterparty_identity_index');
        DB::statement('DROP INDEX IF EXISTS payments_connection_partner_index');
        DB::statement('DROP INDEX IF EXISTS purchase_orders_connection_partner_index');
        DB::statement('DROP INDEX IF EXISTS partners_counterparty_identity_index');
    }
};
