<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What no bank tells: that an amount may not be used, what a movement was, and which journal of the books an account is. None of it is an entry. */
return new class extends Migration
{
    private const REASONS = "('pledge', 'guarantee', 'deposit', 'court', 'customers_money', 'project', 'tax', 'other')";

    private const WORDS = "('customer', 'payout', 'supplier', 'salary', 'rent', 'tax', 'bank_fee', 'loan_in', 'loan_back', 'owner_in', 'owner_out', 'own_transfer', 'exchange', 'interest', 'refund', 'cash', 'other')";

    public function up(): void
    {
        Schema::create('enterprise_restrictions', static function (Blueprint $table): void {
            $table->id();
            self::ofAnAccount($table, 'enterprise_restrictions');
            $table->char('currency', 3);
            $table->decimal('amount', 20, 6);
            $table->string('reason', 16);
            $table->string('about', 300);
            // The paper it stands in, by its name: a letter of the bank, a contract, a decision.
            $table->string('paper', 200)->nullable();
            $table->date('from_day');
            $table->date('until_day')->nullable();
            // The bank already leaves it out of what it calls available, so it is not taken off a second time.
            $table->boolean('is_left_out')->default(false);
            $table->string('state', 8)->default('stands');
            $table->unsignedInteger('lock_version')->default(1);
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('ended_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('ended_at', 6)->nullable();
            $table->string('ended_why', 300)->nullable();
            $table->timestampsTz(6);

            $table->index('recorded_by');
            $table->index('ended_by');
        });
        DB::statement("ALTER TABLE enterprise_restrictions
            ADD CONSTRAINT enterprise_restrictions_money CHECK (amount > 0 AND currency ~ '^[A-Z]{3}$'),
            ADD CONSTRAINT enterprise_restrictions_reason_known CHECK (reason IN ".self::REASONS."),
            ADD CONSTRAINT enterprise_restrictions_days_in_order CHECK (until_day IS NULL OR until_day >= from_day),
            ADD CONSTRAINT enterprise_restrictions_state_known CHECK (state IN ('stands', 'ended')),
            ADD CONSTRAINT enterprise_restrictions_ended_by_somebody CHECK ((state = 'ended') = (ended_at IS NOT NULL) AND (state = 'ended') = (ended_by IS NOT NULL) AND (state = 'ended') = (ended_why IS NOT NULL))");

        Schema::create('enterprise_movement_words', static function (Blueprint $table): void {
            $table->id();
            self::ofAnAccount($table, 'enterprise_movement_words');
            // The movement by the bank's own number: a statement that is read again keeps what was said of it.
            $table->string('movement_key', 200);
            $table->string('is_a', 16);
            $table->string('about', 300)->nullable();
            // The other side of a transfer between two accounts of this company, where it was seen.
            $table->unsignedBigInteger('other_source_id')->nullable();
            $table->string('other_key', 200)->nullable();
            $table->foreignId('said_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('said_at', 6);
            $table->foreignId('ended_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('valid_to', 6)->nullable();

            $table->foreign(['other_source_id', 'legal_entity_id'], 'enterprise_movement_words_of_the_other')->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->index(['other_source_id', 'legal_entity_id']);
            $table->index('said_by');
            $table->index('ended_by');
        });
        DB::statement('ALTER TABLE enterprise_movement_words
            ADD CONSTRAINT enterprise_movement_words_known CHECK (is_a IN '.self::WORDS."),
            ADD CONSTRAINT enterprise_movement_words_other_whole CHECK ((other_source_id IS NULL) = (other_key IS NULL)),
            ADD CONSTRAINT enterprise_movement_words_other_of_a_transfer CHECK (other_key IS NULL OR is_a = 'own_transfer'),
            ADD CONSTRAINT enterprise_movement_words_ended_by_somebody CHECK ((valid_to IS NULL) = (ended_by IS NULL))");
        DB::statement('CREATE UNIQUE INDEX enterprise_movement_words_one_stands ON enterprise_movement_words (connect_source_id, movement_key) WHERE valid_to IS NULL');

        Schema::create('enterprise_account_journals', static function (Blueprint $table): void {
            $table->id();
            self::ofAnAccount($table, 'enterprise_account_journals');
            // The journal by its place in the mirror. No key: what was said stays told after an account of Odoo was taken away.
            $table->unsignedBigInteger('books_account_id');
            $table->unsignedBigInteger('books_company_id');
            $table->unsignedBigInteger('journal_number');
            $table->foreignId('said_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('said_at', 6);
            $table->foreignId('ended_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('valid_to', 6)->nullable();

            $table->index('books_account_id');
            $table->index('books_company_id');
            $table->index('said_by');
            $table->index('ended_by');
        });
        DB::statement('ALTER TABLE enterprise_account_journals ADD CONSTRAINT enterprise_account_journals_ended_by_somebody CHECK ((valid_to IS NULL) = (ended_by IS NULL))');
        DB::statement('CREATE UNIQUE INDEX enterprise_account_journals_one_stands ON enterprise_account_journals (connect_source_id) WHERE valid_to IS NULL');
        DB::statement('CREATE UNIQUE INDEX enterprise_account_journals_of_one_account ON enterprise_account_journals (books_account_id, journal_number) WHERE valid_to IS NULL');

        // The last day an account was told of is asked for on every page about money.
        DB::statement('CREATE INDEX fabric_balances_last_told ON fabric_balances (connect_source_id, currency, kind, on_day DESC) WHERE gone_at IS NULL');
        DB::statement('CREATE INDEX fabric_movements_last_told ON fabric_movements (connect_source_id, on_day DESC) WHERE gone_at IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS fabric_movements_last_told');
        DB::statement('DROP INDEX IF EXISTS fabric_balances_last_told');
        Schema::dropIfExists('enterprise_account_journals');
        Schema::dropIfExists('enterprise_movement_words');
        Schema::dropIfExists('enterprise_restrictions');
    }

    private static function ofAnAccount(Blueprint $table, string $name): void
    {
        $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
        $table->unsignedBigInteger('connect_source_id');
        $table->foreign(['connect_source_id', 'legal_entity_id'], $name.'_of_its_source')->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
        $table->index(['connect_source_id', 'legal_entity_id']);
        $table->index('legal_entity_id');
    }
};
