<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A redacted copy is a document like any other, and says which version of which paper it was made from.
 *
 * What was taken out is never written here: how many passages, of what kind and why. The words are in
 * the original, for whoever may read that.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legal_documents', function (Blueprint $table): void {
            $table->unsignedBigInteger('redacted_from_id')->nullable();
            $table->char('redacted_from_sha256', 64)->nullable();
            $table->jsonb('redaction')->nullable();
            $table->foreign(['redacted_from_id', 'legal_entity_id'], 'legal_documents_redacted_from_foreign')
                ->references(['id', 'legal_entity_id'])->on('legal_documents');
        });

        DB::statement('create index legal_documents_redacted_from on legal_documents (redacted_from_id) where redacted_from_id is not null');
        DB::statement("alter table legal_documents add constraint legal_documents_a_redacted_copy_names_its_source check (
            (redacted_from_id is null and redacted_from_sha256 is null and redaction is null)
            or (redacted_from_id is not null and redacted_from_id <> id and redacted_from_sha256 ~ '^[0-9a-f]{64}$' and redaction is not null)
        )");
    }

    public function down(): void
    {
        DB::statement('alter table legal_documents drop constraint legal_documents_a_redacted_copy_names_its_source');
        DB::statement('drop index legal_documents_redacted_from');

        Schema::table('legal_documents', function (Blueprint $table): void {
            $table->dropForeign('legal_documents_redacted_from_foreign');
            $table->dropColumn(['redacted_from_id', 'redacted_from_sha256', 'redaction']);
        });
    }
};
