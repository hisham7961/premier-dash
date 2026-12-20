<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Mirror of res.partner. company_id is NULL for records shared across companies
        // (Odoo's own multi-company "shared contact"). Per-company activity is always derived
        // from company-scoped transactions, never from the contact row itself.
        Schema::create('partners', function (Blueprint $table) {
            $table->id();
            $table->foreignId('odoo_connection_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('odoo_id');
            $table->foreignId('company_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('commercial_partner_odoo_id')->nullable();
            $table->unsignedBigInteger('parent_odoo_id')->nullable();

            $table->string('name');
            $table->string('display_name')->nullable();
            $table->boolean('is_company')->default(false);
            $table->boolean('is_customer')->default(false);
            $table->boolean('is_supplier')->default(false);
            $table->unsignedInteger('customer_rank')->default(0);
            $table->unsignedInteger('supplier_rank')->default(0);

            $table->string('email')->nullable();
            $table->string('phone', 64)->nullable();
            $table->string('mobile', 64)->nullable();
            $table->string('vat', 64)->nullable();
            $table->string('street')->nullable();
            $table->string('street2')->nullable();
            $table->string('city')->nullable();
            $table->string('state_name')->nullable();
            $table->string('zip', 32)->nullable();
            $table->string('country_code', 2)->nullable();
            $table->string('country_name')->nullable();
            $table->string('lang', 16)->nullable();
            $table->boolean('active')->default(true);

            $table->timestamp('odoo_create_date')->nullable();
            $table->timestamp('odoo_write_date')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['odoo_connection_id', 'odoo_id']);
            $table->index(['company_id', 'is_customer']);
            $table->index(['company_id', 'is_supplier']);
            $table->index('commercial_partner_odoo_id');
            $table->index('name');
            $table->index('email');
            $table->index('phone');
            $table->index('vat');
        });

        Schema::create('product_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('odoo_connection_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('odoo_id');
            $table->string('name');
            $table->string('complete_name')->nullable();
            $table->unsignedBigInteger('parent_odoo_id')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamp('odoo_write_date')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
            $table->unique(['odoo_connection_id', 'odoo_id']);
        });

        // LOCAL ONLY. Odoo has no first-class brand field; the owner maintains brands here.
        // Nothing in this table is ever written back to Odoo.
        Schema::create('product_brands', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('name_ar')->nullable();
            $table->string('slug', 96)->unique();
            $table->string('logo_path')->nullable();
            $table->string('color', 9)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // Rules that assign products to brands. Evaluated by priority, first match wins.
        Schema::create('product_brand_mappings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_brand_id')->constrained()->cascadeOnDelete();
            $table->string('match_type', 24);  // odoo_field | category | sku_prefix | name_contains | manual
            $table->string('match_field', 64)->nullable(); // for odoo_field
            $table->string('match_value');
            $table->unsignedSmallInteger('priority')->default(100);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['match_type', 'is_active']);
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('odoo_connection_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('odoo_id');                 // product.product id
            $table->unsignedBigInteger('template_odoo_id')->nullable();
            $table->foreignId('company_id')->nullable()->constrained()->cascadeOnDelete();

            $table->string('name');
            $table->string('default_code', 96)->nullable();        // SKU
            $table->string('barcode', 96)->nullable();
            $table->unsignedBigInteger('category_odoo_id')->nullable();
            $table->foreignId('product_brand_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('brand_locked')->default(false);       // manual assignment wins over rules

            $table->string('product_type', 24)->nullable();        // consu | service | combo
            $table->boolean('is_storable')->default(false);
            $table->string('uom_name', 48)->nullable();
            $table->decimal('list_price', 20, 6)->default(0);
            $table->decimal('standard_price', 20, 6)->nullable();  // company-dependent; read in company context
            $table->string('currency_code', 3)->nullable();
            $table->string('image_path')->nullable();
            $table->string('image_checksum', 64)->nullable();
            $table->jsonb('variant_attributes')->nullable();
            $table->boolean('active')->default(true);

            $table->timestamp('odoo_write_date')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['odoo_connection_id', 'odoo_id']);
            $table->index(['company_id', 'active']);
            $table->index('default_code');
            $table->index('barcode');
            $table->index('name');
            $table->index('category_odoo_id');
            $table->index('product_brand_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
        Schema::dropIfExists('product_brand_mappings');
        Schema::dropIfExists('product_brands');
        Schema::dropIfExists('product_categories');
        Schema::dropIfExists('partners');
    }
};
