<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('odoo_connection_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('odoo_id');
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('code', 16)->nullable();
            $table->unsignedBigInteger('view_location_odoo_id')->nullable();
            $table->unsignedBigInteger('lot_stock_odoo_id')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamp('odoo_write_date')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
            $table->unique(['odoo_connection_id', 'odoo_id']);
            $table->index('company_id');
        });

        Schema::create('inventory_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('odoo_connection_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('odoo_id');
            $table->foreignId('company_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('complete_name')->nullable();
            // internal|view|supplier|customer|inventory|production|transit
            // Only 'internal' counts as physical stock.
            $table->string('usage', 24);
            $table->unsignedBigInteger('parent_odoo_id')->nullable();
            $table->foreignId('warehouse_id')->nullable()->constrained()->nullOnDelete();
            // 'view' locations aggregate children and must never be summed with them.
            $table->boolean('is_leaf')->default(true);
            $table->unsignedSmallInteger('depth')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamp('odoo_write_date')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
            $table->unique(['odoo_connection_id', 'odoo_id']);
            $table->index(['company_id', 'usage']);
            $table->index('parent_odoo_id');
        });

        Schema::create('inventory_lots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('odoo_connection_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('odoo_id');
            $table->foreignId('company_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name', 96);
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->unsignedBigInteger('product_odoo_id')->nullable();
            $table->date('expiration_date')->nullable();
            $table->date('removal_date')->nullable();
            $table->decimal('product_qty', 20, 6)->default(0);
            $table->timestamp('odoo_write_date')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
            $table->unique(['odoo_connection_id', 'odoo_id']);
            $table->index(['company_id', 'expiration_date']);
            $table->index('product_id');
        });

        // stock.quant — current on-hand. Physical totals sum only usage='internal' leaf locations.
        Schema::create('inventory_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('odoo_connection_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('odoo_id');
            $table->foreignId('company_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->unsignedBigInteger('product_odoo_id');
            $table->foreignId('inventory_location_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('location_odoo_id');
            $table->string('location_usage', 24)->nullable();
            $table->foreignId('warehouse_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('inventory_lot_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('lot_odoo_id')->nullable();

            $table->decimal('quantity', 20, 6)->default(0);
            $table->decimal('reserved_quantity', 20, 6)->default(0);
            $table->decimal('available_quantity', 20, 6)->default(0); // quantity - reserved
            $table->decimal('inventory_quantity', 20, 6)->nullable();
            $table->decimal('value', 20, 6)->nullable();   // only when valuation is readable
            $table->string('currency_code', 3)->nullable();
            $table->timestamp('inventory_date')->nullable();

            $table->timestamp('odoo_write_date')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['odoo_connection_id', 'odoo_id']);
            $table->index(['company_id', 'product_id']);
            $table->index(['company_id', 'location_usage']);
            $table->index(['warehouse_id', 'product_id']);
            $table->index('location_odoo_id');
        });

        Schema::create('shipments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('odoo_connection_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('odoo_id');
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 64);
            $table->foreignId('partner_id')->nullable()->constrained('partners')->nullOnDelete();
            $table->unsignedBigInteger('partner_odoo_id')->nullable();
            $table->string('partner_name')->nullable();
            $table->string('picking_type_code', 16)->nullable(); // incoming|outgoing|internal
            $table->string('state', 24);
            $table->timestamp('scheduled_date')->nullable();
            $table->timestamp('date_done')->nullable();
            $table->string('origin')->nullable();
            $table->unsignedBigInteger('sale_order_odoo_id')->nullable();
            $table->unsignedBigInteger('purchase_order_odoo_id')->nullable();
            $table->timestamp('odoo_write_date')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
            $table->unique(['odoo_connection_id', 'odoo_id']);
            $table->index(['company_id', 'picking_type_code', 'state']);
            $table->index(['company_id', 'scheduled_date']);
            $table->index('sale_order_odoo_id');
            $table->index('partner_id');
        });

        Schema::create('inventory_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('odoo_connection_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('odoo_id');
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('reference')->nullable();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->unsignedBigInteger('product_odoo_id');
            $table->timestamp('date');
            $table->string('state', 24);
            $table->decimal('quantity', 20, 6)->default(0);
            $table->decimal('product_uom_qty', 20, 6)->default(0);
            $table->unsignedBigInteger('location_odoo_id')->nullable();
            $table->string('location_usage', 24)->nullable();
            $table->unsignedBigInteger('location_dest_odoo_id')->nullable();
            $table->string('location_dest_usage', 24)->nullable();
            $table->foreignId('shipment_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('picking_odoo_id')->nullable();
            $table->string('origin')->nullable();
            // Physical return: customer -> internal. Tracked separately from credit notes.
            $table->boolean('is_return')->default(false);
            $table->unsignedBigInteger('partner_odoo_id')->nullable();
            $table->timestamp('odoo_write_date')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
            $table->unique(['odoo_connection_id', 'odoo_id']);
            $table->index(['company_id', 'date']);
            $table->index(['product_id', 'date']);
            $table->index(['company_id', 'is_return', 'date']);
        });

        // Local-only reorder thresholds. Never written to Odoo.
        Schema::create('inventory_thresholds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('warehouse_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('product_brand_id')->nullable()->constrained()->cascadeOnDelete();
            $table->decimal('low_stock_qty', 20, 6)->default(0);
            $table->unsignedSmallInteger('expiry_warning_days')->default(30);
            $table->unsignedSmallInteger('priority')->default(100); // most specific rule wins
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['company_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_thresholds');
        Schema::dropIfExists('inventory_movements');
        Schema::dropIfExists('shipments');
        Schema::dropIfExists('inventory_balances');
        Schema::dropIfExists('inventory_lots');
        Schema::dropIfExists('inventory_locations');
        Schema::dropIfExists('warehouses');
    }
};
