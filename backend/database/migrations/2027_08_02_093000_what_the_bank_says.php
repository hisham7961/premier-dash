<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What a bank account or a wallet holds and what moved in it. One table for each dataset of `Fabric\Datasets\Datasets`, each row with its company, its source and its key there. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fabric_balances', static function (Blueprint $table): void {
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

            $table->timestampTz('at', 6);
            $table->string('kind', 24);
            $table->decimal('amount', 20, 6);
            $table->char('currency', 3);

            $table->foreign(['connect_source_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->unique(['connect_source_id', 'key']);
            $table->index(['legal_entity_id', 'on_day']);
        });
        DB::statement(<<<'SQL'
            ALTER TABLE fabric_balances
                ADD CONSTRAINT fabric_balances_kind_known CHECK ("kind" IN ('booked', 'available', 'pending', 'reserved', 'restricted', 'credit_line')),
                ADD CONSTRAINT fabric_balances_currency_told CHECK ("currency" ~ '^[A-Z]{3}$')
            SQL);

        Schema::create('fabric_movements', static function (Blueprint $table): void {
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
            $table->date('booked_on');
            $table->date('value_on')->nullable();
            $table->decimal('amount', 20, 6);
            $table->char('currency', 3);
            $table->string('kind', 24);
            $table->string('reference', 500)->nullable();
            $table->text('about')->nullable();
            $table->string('other_side', 72)->nullable();
            $table->string('other_side_kind', 24)->nullable();
            $table->decimal('original_amount', 20, 6)->nullable();
            $table->char('original_currency', 3)->nullable();
            $table->decimal('rate', 24, 12)->nullable();
            $table->decimal('fee', 20, 6)->nullable();
            $table->decimal('balance_after', 20, 6)->nullable();
            $table->string('reverses_key', 191)->nullable();

            $table->foreign(['connect_source_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->unique(['connect_source_id', 'key']);
            $table->index(['legal_entity_id', 'on_day']);
        });
        DB::statement(<<<'SQL'
            ALTER TABLE fabric_movements
                ADD CONSTRAINT fabric_movements_state_known CHECK ("state" IN ('pending', 'booked', 'reversed')),
                ADD CONSTRAINT fabric_movements_currency_told CHECK ("currency" ~ '^[A-Z]{3}$'),
                ADD CONSTRAINT fabric_movements_kind_known CHECK ("kind" IN ('transfer', 'payout', 'card', 'fee', 'interest', 'exchange', 'cash', 'tax', 'other', 'unknown')),
                ADD CONSTRAINT fabric_movements_other_side_is_nobody_by_name CHECK ("other_side" ~ '^[etasx][0-9a-f]{64}$'),
                ADD CONSTRAINT fabric_movements_other_side_kind_known CHECK ("other_side_kind" IN ('company', 'person', 'bank', 'authority', 'unknown')),
                ADD CONSTRAINT fabric_movements_original_currency_told CHECK ("original_currency" ~ '^[A-Z]{3}$')
            SQL);
        DB::statement('CREATE INDEX fabric_movements_reference_index ON fabric_movements (legal_entity_id, "reference") WHERE "reference" IS NOT NULL');
        DB::statement('CREATE INDEX fabric_movements_other_side_index ON fabric_movements (legal_entity_id, "other_side") WHERE "other_side" IS NOT NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('fabric_movements');
        Schema::dropIfExists('fabric_balances');
    }
};
