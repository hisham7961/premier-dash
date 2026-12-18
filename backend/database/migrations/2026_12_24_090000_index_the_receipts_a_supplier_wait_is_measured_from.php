<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A supplier's measured wait is read from `shipments`, which had no way in by purchase order.
 *
 * `LeadTimeReader` measures how long a supplier actually took as the gap between a purchase
 * order's date and the LAST of its incoming receipts, which means joining `shipments` to
 * `purchase_orders` on `(odoo_connection_id, company_id, purchase_order_odoo_id)`. The table
 * carried an index on `sale_order_odoo_id` — the outbound side, added when deliveries were
 * mirrored — and nothing at all on the inbound one, so every reorder recommendation scanned the
 * shipments table once to find its receipts.
 *
 * Found by the §48 benchmark, which is the first fixture to hold purchase orders and receipts at
 * all: before it, `tools/bench/dataset.php` generated neither, so the whole lead-time path ran
 * against empty tables and came back instantly having read nothing.
 *
 * All three key columns and in that order. `odoo_id` is unique within one Odoo account and not
 * across them — two connections can each hold a purchase order 41 — so the connection has to be
 * part of the key rather than inferred from the company.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipments', function (Blueprint $table): void {
            $table->index(
                ['odoo_connection_id', 'company_id', 'purchase_order_odoo_id'],
                'shipments_connection_company_purchase_index',
            );
        });
    }

    public function down(): void
    {
        Schema::table('shipments', function (Blueprint $table): void {
            $table->dropIndex('shipments_connection_company_purchase_index');
        });
    }
};
