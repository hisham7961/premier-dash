<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The supplier surface reaches purchase orders by Odoo partner id, not by local key.
 *
 * `purchase.order` has no commercial partner field, so a supplier's orders are found through
 * the partner mirror: the directory joins on `partner_odoo_id`, and one supplier's page
 * filters on the set of contact ids under its identity. Neither path had an index —
 * `purchase_orders_partner_id_index` covers the local foreign key, which is a different
 * column and never the one these queries use.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table): void {
            // Company first: every query is already inside a resolved company scope, so the
            // index is usable for the scope alone as well as for the join.
            $table->index(['company_id', 'partner_odoo_id'], 'purchase_orders_company_supplier_index');
        });

        Schema::table('purchase_order_items', function (Blueprint $table): void {
            // An order's lines are read whole, by order, on the detail screen.
            $table->index(['company_id', 'product_id'], 'purchase_order_items_company_product_index');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table): void {
            $table->dropIndex('purchase_orders_company_supplier_index');
        });

        Schema::table('purchase_order_items', function (Blueprint $table): void {
            $table->dropIndex('purchase_order_items_company_product_index');
        });
    }
};
