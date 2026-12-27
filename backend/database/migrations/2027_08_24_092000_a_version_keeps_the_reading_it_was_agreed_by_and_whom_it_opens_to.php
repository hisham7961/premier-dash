<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enterprise_procedure_versions', static function (Blueprint $table): void {
            // The reading of its paper that was there when it was asked for: a later one says something nobody agreed to.
            $table->foreignId('legal_document_extraction_id')->nullable()->constrained('legal_document_extractions')->restrictOnDelete();
            // What its reader has to hold once somebody else said yes, where that is less than now.
            $table->jsonb('needs_then')->nullable();
            $table->index('legal_document_extraction_id');
        });

        // What was asked for before stands by the last reading that was there when it was decided, or that is there now.
        DB::statement("UPDATE enterprise_procedure_versions AS v SET legal_document_extraction_id = (
            SELECT e.id FROM legal_document_extractions AS e WHERE e.legal_document_id = v.legal_document_id ORDER BY COALESCE(e.read_at <= COALESCE(v.decided_at, now()), false) DESC, e.version DESC LIMIT 1
        ) WHERE v.legal_document_id IS NOT NULL AND v.state <> 'draft'");
        DB::statement('ALTER TABLE enterprise_procedure_versions ADD CONSTRAINT enterprise_procedure_versions_reading_of_a_paper CHECK (legal_document_extraction_id IS NULL OR legal_document_id IS NOT NULL)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE enterprise_procedure_versions DROP CONSTRAINT IF EXISTS enterprise_procedure_versions_reading_of_a_paper');
        Schema::table('enterprise_procedure_versions', static function (Blueprint $table): void {
            $table->dropConstrainedForeignId('legal_document_extraction_id');
            $table->dropColumn('needs_then');
        });
    }
};
