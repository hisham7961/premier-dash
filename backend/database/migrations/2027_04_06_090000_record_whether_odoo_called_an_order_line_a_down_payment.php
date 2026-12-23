<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Whether Odoo calls this line of a sales order a down payment.
 *
 * Odoo writes a down payment on the order as a line of its own, and once it is billed that line carries
 * an invoiced quantity of one. Nothing was ordered or delivered by it. The line stays, because it belongs
 * to the order. What it may not do is count as goods.
 *
 * `null` is a third answer: nobody has said. It is what every line copied before this column has until
 * the order lines are read again, and what an Odoo without the field leaves for good.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_order_items', function (Blueprint $table): void {
            $table->boolean('is_downpayment')->nullable()->after('display_type');
            $table->index(['company_id', 'is_downpayment'], 'sales_order_items_down_payment_index');
        });
    }

    public function down(): void
    {
        Schema::table('sales_order_items', function (Blueprint $table): void {
            $table->dropIndex('sales_order_items_down_payment_index');
            $table->dropColumn('is_downpayment');
        });
    }
};
