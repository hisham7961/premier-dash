<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A lawyer's advice loses its protection the moment the wrong person reads it.
 *
 * The marker sits on the document and not on a list beside it, so that every query on documents
 * meets it. Who marked it, when and why are all there or none is: a paper that became invisible to
 * most of the office without anybody's name on that decision could not be argued with.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legal_documents', function (Blueprint $table): void {
            $table->timestampTz('privileged_at')->nullable();
            $table->foreignId('privileged_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('privilege_reason', 500)->nullable();
            $table->foreignId('privileged_for_case_id')->nullable();
            $table->foreign(['privileged_for_case_id', 'legal_entity_id'], 'legal_documents_privileged_for_a_case_of_the_same_company')
                ->references(['id', 'legal_entity_id'])->on('legal_cases')->restrictOnDelete();
        });

        DB::statement('
            ALTER TABLE legal_documents ADD CONSTRAINT legal_documents_a_privilege_is_attributed CHECK (
                (privileged_at IS NULL AND privileged_by IS NULL AND privilege_reason IS NULL AND privileged_for_case_id IS NULL)
                OR (privileged_at IS NOT NULL AND privileged_by IS NOT NULL AND length(trim(privilege_reason)) > 0)
            )
        ');

        DB::statement('CREATE INDEX legal_documents_privileged ON legal_documents (legal_entity_id) WHERE privileged_at IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE legal_documents DROP CONSTRAINT IF EXISTS legal_documents_a_privilege_is_attributed');

        Schema::table('legal_documents', function (Blueprint $table): void {
            $table->dropForeign('legal_documents_privileged_for_a_case_of_the_same_company');
            $table->dropConstrainedForeignId('privileged_by');
            $table->dropColumn(['privileged_at', 'privilege_reason', 'privileged_for_case_id']);
        });
    }
};
