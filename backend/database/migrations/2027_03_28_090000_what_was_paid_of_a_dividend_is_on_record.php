<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What reached an owner of a dividend the owners decided on, and when.
 *
 * It happened somewhere else and a person wrote it down here: nothing in this platform pays. What each
 * owner is due is worked out from the register of owners each time it is asked and is kept nowhere.
 *
 * A payment is kept as it was written. One written down wrongly is taken back with a reason and written
 * again, so that what was once relied on can still be read.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_dividend_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('legal_governance_act_id');
            // The holding it was paid on, as the register had it. A later correction of that row is followed.
            $table->unsignedBigInteger('legal_entity_fact_id');
            $table->date('paid_on');
            $table->decimal('amount', 20, 6);
            // Held back from this owner for the authority. Empty is nobody said, which is not nought.
            $table->decimal('tax_withheld', 20, 6)->nullable();
            $table->string('currency', 3);
            // The bank's own number for it, or how it was settled.
            $table->string('reference', 160);
            $table->unsignedBigInteger('evidence_document_id')->nullable()->index();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('recorded_at')->useCurrent();
            $table->timestamp('withdrawn_at')->nullable();
            $table->foreignId('withdrawn_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('withdrawal_reason')->nullable();

            $table->index(['legal_governance_act_id', 'paid_on']);
            $table->index('legal_entity_fact_id');
            $table->index('legal_entity_id');
        });

        foreach ([
            'act' => ['legal_governance_act_id', 'legal_governance_acts', 'RESTRICT'],
            'holding' => ['legal_entity_fact_id', 'legal_entity_facts', 'RESTRICT'],
            'paper' => ['evidence_document_id', 'legal_documents', 'SET NULL (evidence_document_id)'],
        ] as $name => [$column, $table, $onDelete]) {
            DB::statement("ALTER TABLE legal_dividend_payments ADD CONSTRAINT legal_dividend_payments_{$name}_foreign FOREIGN KEY ({$column}, legal_entity_id) REFERENCES {$table} (id, legal_entity_id) ON DELETE {$onDelete}");
        }

        foreach ([
            'amount_is_something' => 'amount > 0',
            'tax_is_not_negative' => 'tax_withheld IS NULL OR tax_withheld >= 0',
            'currency_is_a_code' => "currency ~ '^[A-Z]{3}$'",
            'names_itself' => "btrim(reference) <> ''",
            'withdrawal_says_why' => "withdrawn_at IS NULL OR btrim(COALESCE(withdrawal_reason, '')) <> ''",
        ] as $name => $rule) {
            DB::statement("ALTER TABLE legal_dividend_payments ADD CONSTRAINT legal_dividend_payments_{$name} CHECK ({$rule})");
        }

        // One payment written down twice would count twice against what an owner is still due.
        DB::statement('CREATE UNIQUE INDEX legal_dividend_payments_once ON legal_dividend_payments (legal_governance_act_id, legal_entity_fact_id, paid_on, amount, lower(btrim(reference))) WHERE withdrawn_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_dividend_payments');
    }
};
