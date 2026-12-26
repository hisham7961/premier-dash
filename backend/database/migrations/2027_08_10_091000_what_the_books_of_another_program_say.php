<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The balances of accounts and the entries of a journal, as another program keeps them and somebody brings them. They
 * are figures to manage by and stand apart from the books a return is made of.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['fabric_ledger_balances', 'fabric_ledger_entries'] as $name) {
            Schema::create($name, static function (Blueprint $table) use ($name): void {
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

                if ($name === 'fabric_ledger_balances') {
                    $table->string('account_code', 191);
                    $table->string('account_name', 500)->nullable();
                    $table->string('account_kind', 24)->nullable();
                    $table->decimal('debit', 20, 6)->nullable();
                    $table->decimal('credit', 20, 6)->nullable();
                    $table->char('currency', 3);
                } else {
                    $table->string('number', 191)->nullable();
                    $table->text('about')->nullable();
                    $table->string('state', 24);
                    $table->char('currency', 3)->nullable();
                }

                $table->foreign(['connect_source_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
                $table->unique(['connect_source_id', 'key']);
                $table->unique(['id', 'connect_source_id', 'legal_entity_id']);
                $table->index(['legal_entity_id', 'on_day']);
            });
        }

        Schema::create('fabric_ledger_lines', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_entity_id');
            $table->unsignedBigInteger('connect_source_id');
            $table->unsignedBigInteger('parent_id');
            $table->string('key', 191);

            $table->string('account_code', 191);
            $table->string('account_name', 500)->nullable();
            $table->string('account_kind', 24)->nullable();
            $table->decimal('debit', 20, 6)->nullable();
            $table->decimal('credit', 20, 6)->nullable();
            $table->char('currency', 3)->nullable();

            $table->foreign(['parent_id', 'connect_source_id', 'legal_entity_id'])->references(['id', 'connect_source_id', 'legal_entity_id'])->on('fabric_ledger_entries')->cascadeOnDelete();
            $table->unique(['parent_id', 'key']);
        });

        foreach (['balances', 'lines'] as $of) {
            DB::statement("ALTER TABLE fabric_ledger_{$of}
                ADD CONSTRAINT fabric_ledger_{$of}_account_kind_known CHECK (account_kind IN ('asset', 'liability', 'equity', 'income', 'expense', 'unknown')),
                ADD CONSTRAINT fabric_ledger_{$of}_currency_told CHECK (currency ~ '^[A-Z]{3}$')");
            DB::statement("CREATE INDEX fabric_ledger_{$of}_account_code_index ON fabric_ledger_{$of} (legal_entity_id, account_code)");
        }

        DB::statement("ALTER TABLE fabric_ledger_entries
            ADD CONSTRAINT fabric_ledger_entries_state_known CHECK (state IN ('posted', 'draft', 'void')),
            ADD CONSTRAINT fabric_ledger_entries_currency_told CHECK (currency ~ '^[A-Z]{3}$')");
    }

    public function down(): void
    {
        Schema::dropIfExists('fabric_ledger_lines');
        Schema::dropIfExists('fabric_ledger_entries');
        Schema::dropIfExists('fabric_ledger_balances');
    }
};
