<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('odoo_connection_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('odoo_id');
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();

            $table->string('name', 64);
            $table->foreignId('partner_id')->nullable()->constrained('partners')->nullOnDelete();
            $table->unsignedBigInteger('partner_odoo_id')->nullable();
            $table->string('partner_name')->nullable();

            $table->timestamp('date_order');
            $table->timestamp('date_approve')->nullable();
            $table->timestamp('date_planned')->nullable();
            $table->string('state', 24);                      // draft|sent|purchase|done|cancel
            $table->string('invoice_status', 24)->nullable();
            $table->string('receipt_status', 24)->nullable(); // capability-detected

            $table->string('currency_code', 3);
            $table->decimal('amount_untaxed', 20, 6)->default(0);
            $table->decimal('amount_tax', 20, 6)->default(0);
            $table->decimal('amount_total', 20, 6)->default(0);
            $table->string('company_currency_code', 3);
            $table->decimal('rate_to_company', 28, 12)->nullable();
            $table->decimal('amount_untaxed_company', 20, 6)->nullable();
            $table->decimal('amount_total_company', 20, 6)->nullable();

            $table->unsignedBigInteger('user_odoo_id')->nullable();
            $table->string('user_name')->nullable();
            $table->string('partner_ref')->nullable();

            $table->timestamp('odoo_create_date')->nullable();
            $table->timestamp('odoo_write_date')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['odoo_connection_id', 'odoo_id']);
            $table->index(['company_id', 'date_order']);
            $table->index(['company_id', 'state', 'date_order']);
            $table->index('partner_id');
            $table->index('name');
        });

        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('odoo_connection_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('odoo_id');
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('order_odoo_id');
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();

            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->unsignedBigInteger('product_odoo_id')->nullable();
            $table->foreignId('product_brand_id')->nullable()->constrained()->nullOnDelete();
            $table->text('name')->nullable();

            $table->decimal('product_qty', 20, 6)->default(0);
            $table->decimal('qty_received', 20, 6)->default(0);
            $table->decimal('qty_invoiced', 20, 6)->default(0);
            $table->decimal('price_unit', 20, 6)->default(0);
            $table->decimal('discount', 9, 4)->default(0);
            $table->decimal('price_subtotal', 20, 6)->default(0);
            $table->decimal('price_total', 20, 6)->default(0);
            $table->decimal('price_tax', 20, 6)->default(0);
            $table->string('currency_code', 3);
            $table->timestamp('date_planned')->nullable();
            $table->timestamp('order_date')->nullable();

            $table->timestamp('odoo_write_date')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['odoo_connection_id', 'odoo_id']);
            $table->index(['company_id', 'order_date']);
            $table->index(['product_id', 'order_date']);
            $table->index('purchase_order_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_order_items');
        Schema::dropIfExists('purchase_orders');
    }
};
