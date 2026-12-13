<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('odoo_connection_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('odoo_id');
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();

            $table->string('name', 64);                      // SO number
            $table->foreignId('partner_id')->nullable()->constrained('partners')->nullOnDelete();
            $table->unsignedBigInteger('partner_odoo_id')->nullable();
            $table->unsignedBigInteger('commercial_partner_odoo_id')->nullable();
            $table->string('partner_name')->nullable();      // denormalised for fast lists

            $table->timestamp('date_order');
            $table->timestamp('commitment_date')->nullable();
            $table->string('state', 24);                     // draft|sent|sale|done|cancel
            $table->string('invoice_status', 24)->nullable(); // upselling|invoiced|to invoice|no
            $table->string('delivery_status', 24)->nullable(); // capability-detected

            // Money: source currency values are authoritative; conversion happens at read time.
            $table->string('currency_code', 3);
            $table->decimal('amount_untaxed', 20, 6)->default(0);
            $table->decimal('amount_tax', 20, 6)->default(0);
            $table->decimal('amount_total', 20, 6)->default(0);
            $table->string('company_currency_code', 3);
            $table->decimal('rate_to_company', 28, 12)->nullable();
            $table->decimal('amount_untaxed_company', 20, 6)->nullable();
            $table->decimal('amount_total_company', 20, 6)->nullable();

            $table->unsignedBigInteger('salesperson_odoo_id')->nullable();
            $table->string('salesperson_name')->nullable();
            $table->unsignedBigInteger('team_odoo_id')->nullable();
            $table->string('team_name')->nullable();
            $table->string('client_order_ref')->nullable();
            $table->text('note')->nullable();

            $table->timestamp('odoo_create_date')->nullable();
            $table->timestamp('odoo_write_date')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['odoo_connection_id', 'odoo_id']);
            $table->index(['company_id', 'date_order']);
            $table->index(['company_id', 'state', 'date_order']);
            $table->index(['company_id', 'invoice_status']);
            $table->index('partner_id');
            $table->index('name');
            $table->index('salesperson_odoo_id');
            $table->index('odoo_write_date');
        });

        Schema::create('sales_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('odoo_connection_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('odoo_id');
            $table->foreignId('sales_order_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('order_odoo_id');
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();

            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->unsignedBigInteger('product_odoo_id')->nullable();
            $table->foreignId('product_brand_id')->nullable()->constrained()->nullOnDelete();
            $table->text('name')->nullable();

            $table->decimal('product_uom_qty', 20, 6)->default(0);
            $table->decimal('qty_delivered', 20, 6)->default(0);
            $table->decimal('qty_invoiced', 20, 6)->default(0);
            $table->decimal('price_unit', 20, 6)->default(0);
            $table->decimal('discount', 9, 4)->default(0);
            $table->decimal('price_subtotal', 20, 6)->default(0);
            $table->decimal('price_total', 20, 6)->default(0);
            $table->decimal('price_tax', 20, 6)->default(0);
            // sale_margin module: cost captured at order time. NULL when the module is absent.
            $table->decimal('purchase_price', 20, 6)->nullable();
            $table->string('currency_code', 3);
            $table->unsignedSmallInteger('sequence')->default(10);
            $table->string('display_type', 24)->nullable();  // line_section / line_note are not real lines

            $table->timestamp('order_date')->nullable();     // denormalised for period aggregation
            $table->timestamp('odoo_write_date')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['odoo_connection_id', 'odoo_id']);
            $table->index(['company_id', 'order_date']);
            $table->index(['product_id', 'order_date']);
            $table->index('sales_order_id');
            $table->index('product_brand_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_order_items');
        Schema::dropIfExists('sales_orders');
    }
};
