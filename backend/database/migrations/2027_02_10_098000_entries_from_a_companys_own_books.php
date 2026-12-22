<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Accounting entries read from a file, for a company whose books are not in Odoo.
 *
 * They are kept apart from everything mirrored: another table, never joined to it and never added
 * to it. A file is read first and counts for nothing until somebody accepts it, and one that is
 * taken back keeps its rows and stops counting.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_accounting_imports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->string('file_name', 255);
            $table->char('file_sha256', 64);
            $table->string('currency', 3);
            $table->date('covers_from')->nullable();
            $table->date('covers_to')->nullable();
            $table->string('state', 16)->default('read');
            $table->unsignedInteger('rows_read')->default(0);
            $table->unsignedInteger('rows_new')->default(0);
            $table->unsignedInteger('rows_repeated')->default(0);
            $table->unsignedInteger('rows_refused')->default(0);
            $table->jsonb('problems')->default('[]');
            $table->text('source_note')->nullable();
            $table->unsignedBigInteger('evidence_document_id')->nullable();
            $table->foreignId('read_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('accepted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('accepted_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->text('closing_reason')->nullable();
            $table->timestamps();

            $table->unique(['id', 'legal_entity_id'], 'legal_accounting_imports_id_entity_unique');
            $table->index(['legal_entity_id', 'state']);
        });

        DB::statement("ALTER TABLE legal_accounting_imports ADD CONSTRAINT legal_accounting_imports_state_known CHECK (state IN ('read', 'accepted', 'discarded', 'withdrawn'))");
        DB::statement('ALTER TABLE legal_accounting_imports ADD CONSTRAINT legal_accounting_imports_acceptance_is_whole CHECK (accepted_at IS NULL OR rows_refused = 0)');
        DB::statement("ALTER TABLE legal_accounting_imports ADD CONSTRAINT legal_accounting_imports_withdrawal_says_why CHECK (state <> 'withdrawn' OR btrim(COALESCE(closing_reason, '')) <> '')");
        DB::statement("CREATE UNIQUE INDEX legal_accounting_imports_one_file_once ON legal_accounting_imports (legal_entity_id, file_sha256) WHERE state = 'accepted'");
        DB::statement('ALTER TABLE legal_accounting_imports ADD CONSTRAINT legal_accounting_imports_document_foreign FOREIGN KEY (evidence_document_id, legal_entity_id) REFERENCES legal_documents (id, legal_entity_id) ON DELETE RESTRICT');

        Schema::create('legal_accounting_entries', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_entity_id');
            $table->unsignedBigInteger('legal_accounting_import_id');
            $table->unsignedInteger('line');
            $table->date('entry_date');
            $table->string('reference', 120)->nullable();
            $table->string('account_code', 64);
            $table->string('account_name', 255)->nullable();
            $table->string('account_type', 16);
            $table->string('description', 500)->nullable();
            $table->decimal('debit', 20, 4)->default(0);
            $table->decimal('credit', 20, 4)->default(0);
            $table->string('currency', 3);
            $table->char('digest', 64);

            // On the pair, so that a row cannot be another company's than its file is.
            $table->foreign(['legal_accounting_import_id', 'legal_entity_id'], 'legal_accounting_entries_import_foreign')
                ->references(['id', 'legal_entity_id'])->on('legal_accounting_imports')->cascadeOnDelete();
            $table->unique(['legal_accounting_import_id', 'line'], 'legal_accounting_entries_line_unique');
            $table->index(['legal_entity_id', 'entry_date']);
            $table->index(['legal_entity_id', 'digest']);
            // Two lines that say the same thing are told apart by which of them came first.
            $table->unique(['legal_accounting_import_id', 'digest'], 'legal_accounting_entries_line_once_a_file');
        });

        DB::statement("ALTER TABLE legal_accounting_entries ADD CONSTRAINT legal_accounting_entries_type_known CHECK (account_type IN ('income', 'expense', 'asset', 'liability', 'equity'))");
        DB::statement('ALTER TABLE legal_accounting_entries ADD CONSTRAINT legal_accounting_entries_is_one_side CHECK (debit >= 0 AND credit >= 0 AND (debit = 0) <> (credit = 0))');
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_accounting_entries');
        Schema::dropIfExists('legal_accounting_imports');
    }
};
