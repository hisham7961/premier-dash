<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What was sold, sent back, offered and promised. One table for each dataset of `Fabric\Datasets\Datasets`, each row with its company, its source and its key there. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fabric_orders', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_entity_id');
            $table->unsignedBigInteger('connect_source_id');
            $table->string('key', 191);
            $table->unsignedInteger('revision');
            $table->unsignedBigInteger('fabric_record_id');
            $table->timestampTz('seen_at', 6);
            $table->timestampTz('taken_at', 6);
            $table->timestampTz('gone_at', 6)->nullable();
            $table->date('on_day');

            $table->string('number', 500)->nullable();
            $table->timestampTz('placed_at', 6);
            $table->string('state', 24);
            $table->string('said_state', 120)->nullable();
            $table->string('payment_state', 24)->nullable();
            $table->string('pay_way', 24)->nullable();
            $table->char('currency', 3);
            $table->decimal('goods', 20, 6)->nullable();
            $table->decimal('reduction', 20, 6)->nullable();
            $table->decimal('shipping', 20, 6)->nullable();
            $table->decimal('other_charges', 20, 6)->nullable();
            $table->decimal('tax', 20, 6)->nullable();
            $table->decimal('total', 20, 6);
            $table->boolean('is_tax_inside')->nullable();
            $table->string('coupon', 120)->nullable();
            $table->string('channel', 120)->nullable();
            $table->char('country', 2)->nullable();
            $table->string('city', 500)->nullable();
            $table->string('customer', 72)->nullable();
            $table->boolean('is_first_order')->nullable();
            $table->string('came_source', 120)->nullable();
            $table->string('came_medium', 120)->nullable();
            $table->string('came_campaign', 500)->nullable();
            $table->boolean('is_test')->nullable();
            $table->timestampTz('confirmed_at', 6)->nullable();
            $table->timestampTz('shipped_at', 6)->nullable();
            $table->timestampTz('delivered_at', 6)->nullable();
            $table->timestampTz('cancelled_at', 6)->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->jsonb('refs')->nullable();

            $table->foreign(['connect_source_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->unique(['connect_source_id', 'key']);
            $table->index(['legal_entity_id', 'on_day']);
            // A child names all three, so it can be of no other company and no other source than its parent.
            $table->unique(['id', 'connect_source_id', 'legal_entity_id'], 'fabric_orders_whose');
        });
        DB::statement(<<<'SQL'
            ALTER TABLE fabric_orders
                ADD CONSTRAINT fabric_orders_state_known CHECK ("state" IN ('placed', 'confirmed', 'processing', 'shipped', 'delivered', 'completed', 'cancelled', 'returned', 'failed', 'unknown')),
                ADD CONSTRAINT fabric_orders_payment_state_known CHECK ("payment_state" IN ('unpaid', 'authorised', 'paid', 'partly_paid', 'refunded', 'partly_refunded', 'failed', 'unknown')),
                ADD CONSTRAINT fabric_orders_pay_way_known CHECK ("pay_way" IN ('card', 'cod', 'bank', 'wallet', 'later', 'other', 'unknown')),
                ADD CONSTRAINT fabric_orders_currency_told CHECK ("currency" ~ '^[A-Z]{3}$'),
                ADD CONSTRAINT fabric_orders_customer_is_nobody_by_name CHECK ("customer" ~ '^[etasx][0-9a-f]{64}$'),
                ADD CONSTRAINT fabric_orders_refs_shaped CHECK (jsonb_typeof("refs") = 'object')
            SQL);
        DB::statement('CREATE INDEX fabric_orders_number_index ON fabric_orders (legal_entity_id, "number") WHERE "number" IS NOT NULL');
        DB::statement('CREATE INDEX fabric_orders_customer_index ON fabric_orders (legal_entity_id, "customer") WHERE "customer" IS NOT NULL');

        Schema::create('fabric_order_lines', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_entity_id');
            $table->unsignedBigInteger('connect_source_id');
            $table->unsignedBigInteger('parent_id');
            $table->string('key', 191);

            $table->string('product_key', 191)->nullable();
            $table->string('variant_key', 191)->nullable();
            $table->string('sku', 500)->nullable();
            $table->string('barcode', 120)->nullable();
            $table->string('name', 500)->nullable();
            $table->decimal('quantity', 18, 4);
            $table->decimal('unit_price', 20, 6)->nullable();
            $table->decimal('reduction', 20, 6)->nullable();
            $table->decimal('tax', 20, 6)->nullable();
            $table->decimal('total', 20, 6)->nullable();
            $table->decimal('cost', 20, 6)->nullable();
            $table->decimal('returned_quantity', 18, 4)->nullable();
            $table->boolean('is_gift')->nullable();
            $table->string('category', 500)->nullable();

            $table->foreign(['parent_id', 'connect_source_id', 'legal_entity_id'])->references(['id', 'connect_source_id', 'legal_entity_id'])->on('fabric_orders')->cascadeOnDelete();
            $table->unique(['parent_id', 'key']);
        });
        DB::statement('CREATE INDEX fabric_order_lines_product_key_index ON fabric_order_lines (legal_entity_id, "product_key") WHERE "product_key" IS NOT NULL');
        DB::statement('CREATE INDEX fabric_order_lines_sku_index ON fabric_order_lines (legal_entity_id, "sku") WHERE "sku" IS NOT NULL');
        DB::statement('CREATE INDEX fabric_order_lines_barcode_index ON fabric_order_lines (legal_entity_id, "barcode") WHERE "barcode" IS NOT NULL');

        Schema::create('fabric_returns', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_entity_id');
            $table->unsignedBigInteger('connect_source_id');
            $table->string('key', 191);
            $table->unsignedInteger('revision');
            $table->unsignedBigInteger('fabric_record_id');
            $table->timestampTz('seen_at', 6);
            $table->timestampTz('taken_at', 6);
            $table->timestampTz('gone_at', 6)->nullable();
            $table->date('on_day');

            $table->string('order_key', 191);
            $table->string('kind', 24);
            $table->string('stage', 24);
            $table->string('reason', 500)->nullable();
            $table->char('currency', 3)->nullable();
            $table->decimal('amount', 20, 6)->nullable();
            $table->decimal('shipping_back', 20, 6)->nullable();
            $table->decimal('fee', 20, 6)->nullable();
            $table->boolean('is_restocked')->nullable();
            $table->timestampTz('made_at', 6);
            $table->timestampTz('closed_at', 6)->nullable();

            $table->foreign(['connect_source_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->unique(['connect_source_id', 'key']);
            $table->index(['legal_entity_id', 'on_day']);
            // A child names all three, so it can be of no other company and no other source than its parent.
            $table->unique(['id', 'connect_source_id', 'legal_entity_id'], 'fabric_returns_whose');
        });
        DB::statement(<<<'SQL'
            ALTER TABLE fabric_returns
                ADD CONSTRAINT fabric_returns_kind_known CHECK ("kind" IN ('return', 'refund', 'cancellation', 'exchange')),
                ADD CONSTRAINT fabric_returns_stage_known CHECK ("stage" IN ('asked', 'approved', 'received', 'refunded', 'refused', 'unknown')),
                ADD CONSTRAINT fabric_returns_currency_told CHECK ("currency" ~ '^[A-Z]{3}$')
            SQL);
        DB::statement('CREATE INDEX fabric_returns_order_key_index ON fabric_returns (legal_entity_id, "order_key")');

        Schema::create('fabric_return_lines', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_entity_id');
            $table->unsignedBigInteger('connect_source_id');
            $table->unsignedBigInteger('parent_id');
            $table->string('key', 191);

            $table->string('line_key', 191)->nullable();
            $table->string('sku', 500)->nullable();
            $table->decimal('quantity', 18, 4)->nullable();
            $table->decimal('amount', 20, 6)->nullable();
            $table->string('condition', 24)->nullable();

            $table->foreign(['parent_id', 'connect_source_id', 'legal_entity_id'])->references(['id', 'connect_source_id', 'legal_entity_id'])->on('fabric_returns')->cascadeOnDelete();
            $table->unique(['parent_id', 'key']);
        });
        DB::statement(<<<'SQL'
            ALTER TABLE fabric_return_lines
                ADD CONSTRAINT fabric_return_lines_condition_known CHECK ("condition" IN ('sellable', 'damaged', 'unknown'))
            SQL);
        DB::statement('CREATE INDEX fabric_return_lines_sku_index ON fabric_return_lines (legal_entity_id, "sku") WHERE "sku" IS NOT NULL');

        Schema::create('fabric_listings', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_entity_id');
            $table->unsignedBigInteger('connect_source_id');
            $table->string('key', 191);
            $table->unsignedInteger('revision');
            $table->unsignedBigInteger('fabric_record_id');
            $table->timestampTz('seen_at', 6);
            $table->timestampTz('taken_at', 6);
            $table->timestampTz('gone_at', 6)->nullable();
            $table->date('on_day');

            $table->string('product_key', 191);
            $table->string('variant_key', 191)->nullable();
            $table->string('sku', 500)->nullable();
            $table->string('barcode', 120)->nullable();
            $table->string('name', 500)->nullable();
            $table->string('brand', 500)->nullable();
            $table->string('category', 500)->nullable();
            $table->string('state', 24);
            $table->decimal('price', 20, 6)->nullable();
            $table->decimal('was_price', 20, 6)->nullable();
            $table->char('currency', 3)->nullable();
            $table->boolean('is_tax_inside')->nullable();
            $table->decimal('stock', 18, 4)->nullable();
            $table->bigInteger('weight_grams')->nullable();
            $table->boolean('has_picture')->nullable();
            $table->boolean('has_words')->nullable();
            $table->string('place', 120)->nullable();

            $table->foreign(['connect_source_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->unique(['connect_source_id', 'key']);
            $table->index(['legal_entity_id', 'on_day']);
        });
        DB::statement(<<<'SQL'
            ALTER TABLE fabric_listings
                ADD CONSTRAINT fabric_listings_state_known CHECK ("state" IN ('live', 'draft', 'hidden', 'ended', 'unknown')),
                ADD CONSTRAINT fabric_listings_currency_told CHECK ("currency" ~ '^[A-Z]{3}$')
            SQL);
        DB::statement('CREATE INDEX fabric_listings_product_key_index ON fabric_listings (legal_entity_id, "product_key")');
        DB::statement('CREATE INDEX fabric_listings_sku_index ON fabric_listings (legal_entity_id, "sku") WHERE "sku" IS NOT NULL');
        DB::statement('CREATE INDEX fabric_listings_barcode_index ON fabric_listings (legal_entity_id, "barcode") WHERE "barcode" IS NOT NULL');

        Schema::create('fabric_promotions', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_entity_id');
            $table->unsignedBigInteger('connect_source_id');
            $table->string('key', 191);
            $table->unsignedInteger('revision');
            $table->unsignedBigInteger('fabric_record_id');
            $table->timestampTz('seen_at', 6);
            $table->timestampTz('taken_at', 6);
            $table->timestampTz('gone_at', 6)->nullable();
            $table->date('on_day');

            $table->string('code', 120)->nullable();
            $table->string('name', 500)->nullable();
            $table->string('kind', 24);
            $table->decimal('value', 24, 8)->nullable();
            $table->char('currency', 3)->nullable();
            $table->timestampTz('starts_at', 6)->nullable();
            $table->timestampTz('ends_at', 6)->nullable();
            $table->decimal('least_spend', 20, 6)->nullable();
            $table->bigInteger('used')->nullable();
            $table->bigInteger('limit')->nullable();
            $table->string('state', 24)->nullable();
            $table->boolean('is_platform_paid')->nullable();

            $table->foreign(['connect_source_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->unique(['connect_source_id', 'key']);
            $table->index(['legal_entity_id', 'on_day']);
        });
        DB::statement(<<<'SQL'
            ALTER TABLE fabric_promotions
                ADD CONSTRAINT fabric_promotions_kind_known CHECK ("kind" IN ('percent', 'amount', 'free_shipping', 'bundle', 'gift', 'other')),
                ADD CONSTRAINT fabric_promotions_currency_told CHECK ("currency" ~ '^[A-Z]{3}$'),
                ADD CONSTRAINT fabric_promotions_state_known CHECK ("state" IN ('planned', 'running', 'ended', 'off', 'unknown'))
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('fabric_promotions');
        Schema::dropIfExists('fabric_listings');
        Schema::dropIfExists('fabric_return_lines');
        Schema::dropIfExists('fabric_returns');
        Schema::dropIfExists('fabric_order_lines');
        Schema::dropIfExists('fabric_orders');
    }
};
