<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Indexes for the expression that identifies a customer.
 *
 * A customer is a commercial partner, so every query on the customer surface filters or
 * groups on COALESCE(commercial_partner_odoo_id, partner_odoo_id). An index on the two
 * columns separately cannot serve that: PostgreSQL needs an index on the expression itself,
 * or it scans the table. The customer profile reads orders, invoices and payments for one
 * identity, so without these the page costs three full scans however small the answer.
 *
 * Payments carry no commercial partner column, so their identity is resolved through the
 * partner mirror and the index is on the plain partner column instead.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE INDEX IF NOT EXISTS sales_orders_customer_identity_index ON sales_orders (company_id, (COALESCE(commercial_partner_odoo_id, partner_odoo_id)))');
        DB::statement('CREATE INDEX IF NOT EXISTS invoices_customer_identity_index ON invoices (company_id, (COALESCE(commercial_partner_odoo_id, partner_odoo_id)))');
        DB::statement('CREATE INDEX IF NOT EXISTS payments_company_id_partner_odoo_id_index ON payments (company_id, partner_odoo_id)');
        DB::statement('CREATE INDEX IF NOT EXISTS partners_commercial_identity_index ON partners ((COALESCE(commercial_partner_odoo_id, odoo_id)))');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS sales_orders_customer_identity_index');
        DB::statement('DROP INDEX IF EXISTS invoices_customer_identity_index');
        DB::statement('DROP INDEX IF EXISTS payments_company_id_partner_odoo_id_index');
        DB::statement('DROP INDEX IF EXISTS partners_commercial_identity_index');
    }
};
