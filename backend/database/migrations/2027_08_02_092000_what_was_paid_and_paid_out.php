<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What was paid, given back, disputed and paid out. One table for each dataset of `Fabric\Datasets\Datasets`, each row with its company, its source and its key there. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fabric_charges', static function (Blueprint $table): void {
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

            $table->string('state', 24);
            $table->string('said_state', 120)->nullable();
            $table->string('way', 24)->nullable();
            $table->string('scheme', 120)->nullable();
            $table->decimal('amount', 20, 6);
            $table->decimal('captured', 20, 6)->nullable();
            $table->decimal('refunded', 20, 6)->nullable();
            $table->char('currency', 3);
            $table->decimal('fee', 20, 6)->nullable();
            $table->decimal('fee_tax', 20, 6)->nullable();
            $table->decimal('net', 20, 6)->nullable();
            $table->string('failure', 120)->nullable();
            $table->string('order_key', 191)->nullable();
            $table->string('order_number', 500)->nullable();
            $table->string('invoice_number', 500)->nullable();
            $table->string('customer', 72)->nullable();
            $table->timestampTz('made_at', 6);
            $table->timestampTz('captured_at', 6)->nullable();
            $table->date('expected_on')->nullable();
            $table->string('payout_key', 191)->nullable();
            $table->char('paid_currency', 3)->nullable();
            $table->decimal('paid_amount', 20, 6)->nullable();
            $table->decimal('rate', 24, 12)->nullable();
            $table->boolean('is_test')->nullable();

            $table->foreign(['connect_source_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->unique(['connect_source_id', 'key']);
            $table->index(['legal_entity_id', 'on_day']);
        });
        DB::statement(<<<'SQL'
            ALTER TABLE fabric_charges
                ADD CONSTRAINT fabric_charges_state_known CHECK ("state" IN ('authorised', 'captured', 'partly_captured', 'failed', 'voided', 'expired', 'unknown')),
                ADD CONSTRAINT fabric_charges_way_known CHECK ("way" IN ('card', 'wallet', 'later', 'bank', 'cod', 'other', 'unknown')),
                ADD CONSTRAINT fabric_charges_currency_told CHECK ("currency" ~ '^[A-Z]{3}$'),
                ADD CONSTRAINT fabric_charges_customer_is_nobody_by_name CHECK ("customer" ~ '^[etasx][0-9a-f]{64}$'),
                ADD CONSTRAINT fabric_charges_paid_currency_told CHECK ("paid_currency" ~ '^[A-Z]{3}$')
            SQL);
        DB::statement('CREATE INDEX fabric_charges_order_key_index ON fabric_charges (legal_entity_id, "order_key") WHERE "order_key" IS NOT NULL');
        DB::statement('CREATE INDEX fabric_charges_order_number_index ON fabric_charges (legal_entity_id, "order_number") WHERE "order_number" IS NOT NULL');
        DB::statement('CREATE INDEX fabric_charges_invoice_number_index ON fabric_charges (legal_entity_id, "invoice_number") WHERE "invoice_number" IS NOT NULL');
        DB::statement('CREATE INDEX fabric_charges_customer_index ON fabric_charges (legal_entity_id, "customer") WHERE "customer" IS NOT NULL');
        DB::statement('CREATE INDEX fabric_charges_payout_key_index ON fabric_charges (legal_entity_id, "payout_key") WHERE "payout_key" IS NOT NULL');

        Schema::create('fabric_refunds', static function (Blueprint $table): void {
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

            $table->string('charge_key', 191)->nullable();
            $table->string('order_key', 191)->nullable();
            $table->decimal('amount', 20, 6);
            $table->char('currency', 3);
            $table->string('state', 24);
            $table->string('reason', 500)->nullable();
            $table->decimal('fee_back', 20, 6)->nullable();
            $table->timestampTz('made_at', 6);

            $table->foreign(['connect_source_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->unique(['connect_source_id', 'key']);
            $table->index(['legal_entity_id', 'on_day']);
        });
        DB::statement(<<<'SQL'
            ALTER TABLE fabric_refunds
                ADD CONSTRAINT fabric_refunds_currency_told CHECK ("currency" ~ '^[A-Z]{3}$'),
                ADD CONSTRAINT fabric_refunds_state_known CHECK ("state" IN ('asked', 'done', 'failed', 'unknown'))
            SQL);
        DB::statement('CREATE INDEX fabric_refunds_charge_key_index ON fabric_refunds (legal_entity_id, "charge_key") WHERE "charge_key" IS NOT NULL');
        DB::statement('CREATE INDEX fabric_refunds_order_key_index ON fabric_refunds (legal_entity_id, "order_key") WHERE "order_key" IS NOT NULL');

        Schema::create('fabric_disputes', static function (Blueprint $table): void {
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

            $table->string('charge_key', 191)->nullable();
            $table->string('order_key', 191)->nullable();
            $table->decimal('amount', 20, 6);
            $table->char('currency', 3);
            $table->decimal('fee', 20, 6)->nullable();
            $table->string('reason', 500)->nullable();
            $table->string('state', 24);
            $table->timestampTz('opened_at', 6);
            $table->timestampTz('answer_by', 6)->nullable();
            $table->timestampTz('closed_at', 6)->nullable();
            $table->decimal('recovered', 20, 6)->nullable();

            $table->foreign(['connect_source_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->unique(['connect_source_id', 'key']);
            $table->index(['legal_entity_id', 'on_day']);
        });
        DB::statement(<<<'SQL'
            ALTER TABLE fabric_disputes
                ADD CONSTRAINT fabric_disputes_currency_told CHECK ("currency" ~ '^[A-Z]{3}$'),
                ADD CONSTRAINT fabric_disputes_state_known CHECK ("state" IN ('open', 'in_review', 'won', 'lost', 'closed', 'unknown'))
            SQL);
        DB::statement('CREATE INDEX fabric_disputes_charge_key_index ON fabric_disputes (legal_entity_id, "charge_key") WHERE "charge_key" IS NOT NULL');
        DB::statement('CREATE INDEX fabric_disputes_order_key_index ON fabric_disputes (legal_entity_id, "order_key") WHERE "order_key" IS NOT NULL');

        Schema::create('fabric_payouts', static function (Blueprint $table): void {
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

            $table->string('state', 24);
            $table->string('said_state', 120)->nullable();
            $table->date('made_on');
            $table->date('expected_on')->nullable();
            $table->date('arrived_on')->nullable();
            $table->decimal('amount', 20, 6);
            $table->char('currency', 3);
            $table->decimal('gross', 20, 6)->nullable();
            $table->decimal('fees', 20, 6)->nullable();
            $table->decimal('refunds', 20, 6)->nullable();
            $table->decimal('held_back', 20, 6)->nullable();
            $table->decimal('released', 20, 6)->nullable();
            $table->decimal('other', 20, 6)->nullable();
            $table->date('covers_from')->nullable();
            $table->date('covers_to')->nullable();
            $table->string('reference', 500)->nullable();
            $table->string('account_hint', 120)->nullable();

            $table->foreign(['connect_source_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->unique(['connect_source_id', 'key']);
            $table->index(['legal_entity_id', 'on_day']);
            // A child names all three, so it can be of no other company and no other source than its parent.
            $table->unique(['id', 'connect_source_id', 'legal_entity_id'], 'fabric_payouts_whose');
        });
        DB::statement(<<<'SQL'
            ALTER TABLE fabric_payouts
                ADD CONSTRAINT fabric_payouts_state_known CHECK ("state" IN ('planned', 'on_the_way', 'paid', 'failed', 'held', 'cancelled', 'unknown')),
                ADD CONSTRAINT fabric_payouts_currency_told CHECK ("currency" ~ '^[A-Z]{3}$')
            SQL);
        DB::statement('CREATE INDEX fabric_payouts_reference_index ON fabric_payouts (legal_entity_id, "reference") WHERE "reference" IS NOT NULL');

        Schema::create('fabric_payout_items', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_entity_id');
            $table->unsignedBigInteger('connect_source_id');
            $table->unsignedBigInteger('parent_id');
            $table->string('key', 191);

            $table->string('kind', 24);
            $table->string('for_kind', 24)->nullable();
            $table->string('for_key', 191)->nullable();
            $table->decimal('amount', 20, 6);
            $table->decimal('fee', 20, 6)->nullable();
            $table->decimal('net', 20, 6)->nullable();
            $table->char('currency', 3);
            $table->date('on_day')->nullable();

            $table->foreign(['parent_id', 'connect_source_id', 'legal_entity_id'])->references(['id', 'connect_source_id', 'legal_entity_id'])->on('fabric_payouts')->cascadeOnDelete();
            $table->unique(['parent_id', 'key']);
        });
        DB::statement(<<<'SQL'
            ALTER TABLE fabric_payout_items
                ADD CONSTRAINT fabric_payout_items_kind_known CHECK ("kind" IN ('charge', 'refund', 'dispute', 'fee', 'commission', 'fulfilment', 'storage', 'shipping', 'advertising', 'reserve', 'release', 'cod', 'tax', 'adjustment', 'other')),
                ADD CONSTRAINT fabric_payout_items_for_kind_known CHECK ("for_kind" IN ('charge', 'order', 'parcel', 'refund', 'dispute', 'other')),
                ADD CONSTRAINT fabric_payout_items_currency_told CHECK ("currency" ~ '^[A-Z]{3}$')
            SQL);
        DB::statement('CREATE INDEX fabric_payout_items_for_key_index ON fabric_payout_items (legal_entity_id, "for_key") WHERE "for_key" IS NOT NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('fabric_payout_items');
        Schema::dropIfExists('fabric_payouts');
        Schema::dropIfExists('fabric_disputes');
        Schema::dropIfExists('fabric_refunds');
        Schema::dropIfExists('fabric_charges');
    }
};
