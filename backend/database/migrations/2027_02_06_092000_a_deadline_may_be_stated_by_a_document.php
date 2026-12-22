<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A duty a person records from a contract or a licence has a date no rule states.
 *
 * The table refused every date without a rule version, which is right for a duty the law derives
 * and left a contract's notice day with nowhere to go. What the refusal protects is that a date can
 * always be traced to what states it, so the document takes the rule's place here and nothing else
 * does: a date with neither is still refused, and so is one on a derived duty that names a document.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legal_obligations', function (Blueprint $table): void {
            $table->unsignedBigInteger('due_document_id')->nullable()->after('due_rule_version_id');
            $table->index('due_document_id', 'legal_obligations_by_due_document');

            // The same legal person's document, held by the key. No action and not restrict: when an
            // entity itself goes, both go with it, and the check waits for the end of the statement.
            $table->foreign(['due_document_id', 'legal_entity_id'], 'legal_obligations_due_document_foreign')
                ->references(['id', 'legal_entity_id'])
                ->on('legal_documents')
                ->noActionOnDelete();
        });

        DB::statement('ALTER TABLE legal_obligations DROP CONSTRAINT legal_obligations_due_date_names_its_rule');
        DB::statement(<<<'SQL'
            ALTER TABLE legal_obligations ADD CONSTRAINT legal_obligations_due_date_names_its_rule
            CHECK (due_on IS NULL OR due_rule_version_id IS NOT NULL OR (origin = 'manual' AND due_document_id IS NOT NULL))
        SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE legal_obligations DROP CONSTRAINT IF EXISTS legal_obligations_due_date_names_its_rule');

        // Without the column there is nothing left to say what stated these dates.
        DB::statement('UPDATE legal_obligations SET due_on = NULL WHERE due_rule_version_id IS NULL');

        Schema::table('legal_obligations', function (Blueprint $table): void {
            $table->dropForeign('legal_obligations_due_document_foreign');
            $table->dropIndex('legal_obligations_by_due_document');
            $table->dropColumn('due_document_id');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE legal_obligations ADD CONSTRAINT legal_obligations_due_date_names_its_rule
            CHECK (due_on IS NULL OR due_rule_version_id IS NOT NULL)
        SQL);
    }
};
