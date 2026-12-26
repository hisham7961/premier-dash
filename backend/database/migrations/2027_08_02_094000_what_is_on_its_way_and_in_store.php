<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Parcels, stock, orders to suppliers, consignments and faults. One table for each dataset of `Fabric\Datasets\Datasets`, each row with its company, its source and its key there. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fabric_parcels', static function (Blueprint $table): void {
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

            $table->string('order_key', 191)->nullable();
            $table->string('order_number', 500)->nullable();
            $table->string('carrier', 120)->nullable();
            $table->string('service', 120)->nullable();
            $table->string('direction', 24);
            $table->string('state', 24);
            $table->string('said_state', 120)->nullable();
            $table->timestampTz('made_at', 6);
            $table->timestampTz('picked_at', 6)->nullable();
            $table->date('promised_on')->nullable();
            $table->timestampTz('first_try_at', 6)->nullable();
            $table->timestampTz('delivered_at', 6)->nullable();
            $table->timestampTz('closed_at', 6)->nullable();
            $table->bigInteger('tries')->nullable();
            $table->string('failure', 500)->nullable();
            $table->char('from_country', 2)->nullable();
            $table->string('from_city', 500)->nullable();
            $table->char('country', 2)->nullable();
            $table->string('city', 500)->nullable();
            $table->string('zone', 120)->nullable();
            $table->bigInteger('weight_grams')->nullable();
            $table->bigInteger('charged_grams')->nullable();
            $table->bigInteger('pieces')->nullable();
            $table->decimal('price', 20, 6)->nullable();
            $table->char('currency', 3)->nullable();
            $table->jsonb('price_parts')->nullable();
            $table->decimal('cod_amount', 20, 6)->nullable();
            $table->char('cod_currency', 3)->nullable();
            $table->timestampTz('cod_collected_at', 6)->nullable();
            $table->string('cod_payout_key', 191)->nullable();
            $table->string('return_of', 191)->nullable();

            $table->foreign(['connect_source_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->unique(['connect_source_id', 'key']);
            $table->index(['legal_entity_id', 'on_day']);
            // A child names all three, so it can be of no other company and no other source than its parent.
            $table->unique(['id', 'connect_source_id', 'legal_entity_id'], 'fabric_parcels_whose');
        });
        DB::statement(<<<'SQL'
            ALTER TABLE fabric_parcels
                ADD CONSTRAINT fabric_parcels_direction_known CHECK ("direction" IN ('out', 'back')),
                ADD CONSTRAINT fabric_parcels_state_known CHECK ("state" IN ('made', 'picked_up', 'in_transit', 'out_for_delivery', 'delivered', 'failed', 'returning', 'returned', 'lost', 'cancelled', 'unknown')),
                ADD CONSTRAINT fabric_parcels_currency_told CHECK ("currency" ~ '^[A-Z]{3}$'),
                ADD CONSTRAINT fabric_parcels_price_parts_shaped CHECK (jsonb_typeof("price_parts") = 'object'),
                ADD CONSTRAINT fabric_parcels_cod_currency_told CHECK ("cod_currency" ~ '^[A-Z]{3}$')
            SQL);
        DB::statement('CREATE INDEX fabric_parcels_order_key_index ON fabric_parcels (legal_entity_id, "order_key") WHERE "order_key" IS NOT NULL');
        DB::statement('CREATE INDEX fabric_parcels_order_number_index ON fabric_parcels (legal_entity_id, "order_number") WHERE "order_number" IS NOT NULL');
        DB::statement('CREATE INDEX fabric_parcels_cod_payout_key_index ON fabric_parcels (legal_entity_id, "cod_payout_key") WHERE "cod_payout_key" IS NOT NULL');

        Schema::create('fabric_parcel_events', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_entity_id');
            $table->unsignedBigInteger('connect_source_id');
            $table->unsignedBigInteger('parent_id');
            $table->string('key', 191);

            $table->timestampTz('at', 6);
            $table->string('state', 24)->nullable();
            $table->string('code', 120)->nullable();
            $table->char('country', 2)->nullable();
            $table->string('city', 500)->nullable();

            $table->foreign(['parent_id', 'connect_source_id', 'legal_entity_id'])->references(['id', 'connect_source_id', 'legal_entity_id'])->on('fabric_parcels')->cascadeOnDelete();
            $table->unique(['parent_id', 'key']);
        });
        DB::statement(<<<'SQL'
            ALTER TABLE fabric_parcel_events
                ADD CONSTRAINT fabric_parcel_events_state_known CHECK ("state" IN ('made', 'picked_up', 'in_transit', 'out_for_delivery', 'delivered', 'failed', 'returning', 'returned', 'lost', 'cancelled', 'unknown'))
            SQL);

        Schema::create('fabric_stock', static function (Blueprint $table): void {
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

            $table->string('place_key', 191);
            $table->string('place_name', 500)->nullable();
            $table->string('place_kind', 24)->nullable();
            $table->string('product_key', 191)->nullable();
            $table->string('sku', 500)->nullable();
            $table->string('barcode', 120)->nullable();
            $table->string('lot', 500)->nullable();
            $table->date('expires_on')->nullable();
            $table->string('unit', 120)->nullable();
            $table->decimal('on_hand', 18, 4)->nullable();
            $table->decimal('free', 18, 4)->nullable();
            $table->decimal('reserved', 18, 4)->nullable();
            $table->decimal('damaged', 18, 4)->nullable();
            $table->decimal('coming', 18, 4)->nullable();
            $table->decimal('unit_value', 20, 6)->nullable();
            $table->char('currency', 3)->nullable();

            $table->foreign(['connect_source_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->unique(['connect_source_id', 'key']);
            $table->index(['legal_entity_id', 'on_day']);
        });
        DB::statement(<<<'SQL'
            ALTER TABLE fabric_stock
                ADD CONSTRAINT fabric_stock_place_kind_known CHECK ("place_kind" IN ('own', 'carrier', 'marketplace', 'shop', 'on_the_way', 'unknown')),
                ADD CONSTRAINT fabric_stock_currency_told CHECK ("currency" ~ '^[A-Z]{3}$')
            SQL);
        DB::statement('CREATE INDEX fabric_stock_product_key_index ON fabric_stock (legal_entity_id, "product_key") WHERE "product_key" IS NOT NULL');
        DB::statement('CREATE INDEX fabric_stock_sku_index ON fabric_stock (legal_entity_id, "sku") WHERE "sku" IS NOT NULL');
        DB::statement('CREATE INDEX fabric_stock_barcode_index ON fabric_stock (legal_entity_id, "barcode") WHERE "barcode" IS NOT NULL');

        Schema::create('fabric_supplies', static function (Blueprint $table): void {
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
            $table->string('supplier_key', 191)->nullable();
            $table->string('supplier_name', 500)->nullable();
            $table->string('state', 24);
            $table->date('ordered_on');
            $table->date('promised_on')->nullable();
            $table->date('received_on')->nullable();
            $table->char('currency', 3)->nullable();
            $table->decimal('total', 20, 6)->nullable();
            $table->bigInteger('terms_days')->nullable();

            $table->foreign(['connect_source_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->unique(['connect_source_id', 'key']);
            $table->index(['legal_entity_id', 'on_day']);
            // A child names all three, so it can be of no other company and no other source than its parent.
            $table->unique(['id', 'connect_source_id', 'legal_entity_id'], 'fabric_supplies_whose');
        });
        DB::statement(<<<'SQL'
            ALTER TABLE fabric_supplies
                ADD CONSTRAINT fabric_supplies_state_known CHECK ("state" IN ('asked', 'ordered', 'partly_received', 'received', 'cancelled', 'unknown')),
                ADD CONSTRAINT fabric_supplies_currency_told CHECK ("currency" ~ '^[A-Z]{3}$')
            SQL);
        DB::statement('CREATE INDEX fabric_supplies_number_index ON fabric_supplies (legal_entity_id, "number") WHERE "number" IS NOT NULL');

        Schema::create('fabric_supply_lines', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_entity_id');
            $table->unsignedBigInteger('connect_source_id');
            $table->unsignedBigInteger('parent_id');
            $table->string('key', 191);

            $table->string('sku', 500)->nullable();
            $table->string('name', 500)->nullable();
            $table->decimal('quantity', 18, 4);
            $table->decimal('received', 18, 4)->nullable();
            $table->decimal('refused', 18, 4)->nullable();
            $table->decimal('unit_price', 20, 6)->nullable();
            $table->decimal('total', 20, 6)->nullable();

            $table->foreign(['parent_id', 'connect_source_id', 'legal_entity_id'])->references(['id', 'connect_source_id', 'legal_entity_id'])->on('fabric_supplies')->cascadeOnDelete();
            $table->unique(['parent_id', 'key']);
        });
        DB::statement('CREATE INDEX fabric_supply_lines_sku_index ON fabric_supply_lines (legal_entity_id, "sku") WHERE "sku" IS NOT NULL');

        Schema::create('fabric_freights', static function (Blueprint $table): void {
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

            $table->string('mode', 24);
            $table->string('carrier', 500)->nullable();
            $table->string('origin', 500)->nullable();
            $table->string('destination', 500)->nullable();
            $table->string('incoterm', 120)->nullable();
            $table->string('state', 24);
            $table->date('booked_on');
            $table->date('expected_out')->nullable();
            $table->date('left_on')->nullable();
            $table->date('expected_in')->nullable();
            $table->date('arrived_on')->nullable();
            $table->date('cleared_on')->nullable();
            $table->date('received_on')->nullable();
            $table->decimal('weight_kg', 18, 4)->nullable();
            $table->decimal('volume_m3', 18, 4)->nullable();
            $table->string('declaration', 120)->nullable();

            $table->foreign(['connect_source_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->unique(['connect_source_id', 'key']);
            $table->index(['legal_entity_id', 'on_day']);
            // A child names all three, so it can be of no other company and no other source than its parent.
            $table->unique(['id', 'connect_source_id', 'legal_entity_id'], 'fabric_freights_whose');
        });
        DB::statement(<<<'SQL'
            ALTER TABLE fabric_freights
                ADD CONSTRAINT fabric_freights_mode_known CHECK ("mode" IN ('air', 'sea', 'road', 'courier', 'unknown')),
                ADD CONSTRAINT fabric_freights_state_known CHECK ("state" IN ('planned', 'on_the_way', 'arrived', 'cleared', 'received', 'cancelled', 'unknown'))
            SQL);

        Schema::create('fabric_freight_lines', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_entity_id');
            $table->unsignedBigInteger('connect_source_id');
            $table->unsignedBigInteger('parent_id');
            $table->string('key', 191);

            $table->string('supply_key', 191)->nullable();
            $table->string('purchase_number', 500)->nullable();
            $table->string('sku', 500)->nullable();
            $table->decimal('quantity', 18, 4);
            $table->decimal('received', 18, 4)->nullable();
            $table->decimal('unit_price', 20, 6)->nullable();
            $table->char('currency', 3)->nullable();
            $table->decimal('weight_kg', 18, 4)->nullable();
            $table->decimal('volume_m3', 18, 4)->nullable();

            $table->foreign(['parent_id', 'connect_source_id', 'legal_entity_id'])->references(['id', 'connect_source_id', 'legal_entity_id'])->on('fabric_freights')->cascadeOnDelete();
            $table->unique(['parent_id', 'key']);
        });
        DB::statement(<<<'SQL'
            ALTER TABLE fabric_freight_lines
                ADD CONSTRAINT fabric_freight_lines_currency_told CHECK ("currency" ~ '^[A-Z]{3}$')
            SQL);
        DB::statement('CREATE INDEX fabric_freight_lines_supply_key_index ON fabric_freight_lines (legal_entity_id, "supply_key") WHERE "supply_key" IS NOT NULL');
        DB::statement('CREATE INDEX fabric_freight_lines_purchase_number_index ON fabric_freight_lines (legal_entity_id, "purchase_number") WHERE "purchase_number" IS NOT NULL');
        DB::statement('CREATE INDEX fabric_freight_lines_sku_index ON fabric_freight_lines (legal_entity_id, "sku") WHERE "sku" IS NOT NULL');

        Schema::create('fabric_freight_costs', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_entity_id');
            $table->unsignedBigInteger('connect_source_id');
            $table->unsignedBigInteger('parent_id');
            $table->string('key', 191);

            $table->string('kind', 24);
            $table->decimal('amount', 20, 6);
            $table->char('currency', 3);
            $table->boolean('is_recoverable')->nullable();
            $table->boolean('is_in_stock_value')->nullable();
            $table->string('by', 24)->nullable();

            $table->foreign(['parent_id', 'connect_source_id', 'legal_entity_id'])->references(['id', 'connect_source_id', 'legal_entity_id'])->on('fabric_freights')->cascadeOnDelete();
            $table->unique(['parent_id', 'key']);
        });
        DB::statement(<<<'SQL'
            ALTER TABLE fabric_freight_costs
                ADD CONSTRAINT fabric_freight_costs_kind_known CHECK ("kind" IN ('freight', 'insurance', 'duty', 'clearance', 'handling', 'inland', 'storage', 'inspection', 'tax', 'other')),
                ADD CONSTRAINT fabric_freight_costs_currency_told CHECK ("currency" ~ '^[A-Z]{3}$'),
                ADD CONSTRAINT fabric_freight_costs_by_known CHECK ("by" IN ('quantity', 'value', 'weight', 'volume', 'named'))
            SQL);

        Schema::create('fabric_defects', static function (Blueprint $table): void {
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

            $table->string('sku', 500)->nullable();
            $table->string('lot', 500)->nullable();
            $table->string('supplier_key', 191)->nullable();
            $table->string('kind', 24);
            $table->string('stage', 24);
            $table->decimal('quantity', 18, 4);
            $table->decimal('amount', 20, 6)->nullable();
            $table->char('currency', 3)->nullable();
            $table->string('claim_state', 24)->nullable();

            $table->foreign(['connect_source_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->unique(['connect_source_id', 'key']);
            $table->index(['legal_entity_id', 'on_day']);
        });
        DB::statement(<<<'SQL'
            ALTER TABLE fabric_defects
                ADD CONSTRAINT fabric_defects_kind_known CHECK ("kind" IN ('damaged', 'faulty', 'wrong', 'expired', 'short')),
                ADD CONSTRAINT fabric_defects_stage_known CHECK ("stage" IN ('inbound', 'storage', 'delivery', 'customer')),
                ADD CONSTRAINT fabric_defects_currency_told CHECK ("currency" ~ '^[A-Z]{3}$'),
                ADD CONSTRAINT fabric_defects_claim_state_known CHECK ("claim_state" IN ('none', 'open', 'accepted', 'refused', 'paid'))
            SQL);
        DB::statement('CREATE INDEX fabric_defects_sku_index ON fabric_defects (legal_entity_id, "sku") WHERE "sku" IS NOT NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('fabric_defects');
        Schema::dropIfExists('fabric_freight_costs');
        Schema::dropIfExists('fabric_freight_lines');
        Schema::dropIfExists('fabric_freights');
        Schema::dropIfExists('fabric_supply_lines');
        Schema::dropIfExists('fabric_supplies');
        Schema::dropIfExists('fabric_stock');
        Schema::dropIfExists('fabric_parcel_events');
        Schema::dropIfExists('fabric_parcels');
    }
};
