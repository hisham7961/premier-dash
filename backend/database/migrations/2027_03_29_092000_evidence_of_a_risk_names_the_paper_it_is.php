<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Evidence of a risk can be a paper of the archive, and then the row says which one.
 *
 * The same paper is evidence of one risk once. A paper of another entity is no evidence of this one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legal_risk_evidence', function (Blueprint $table): void {
            $table->unsignedBigInteger('legal_document_id')->nullable();
            $table->foreign(['legal_document_id', 'legal_entity_id'], 'legal_risk_evidence_document_foreign')
                ->references(['id', 'legal_entity_id'])->on('legal_documents')->noActionOnDelete();
        });

        DB::statement('create unique index legal_risk_evidence_a_paper_once on legal_risk_evidence (legal_risk_id, legal_document_id)
            where legal_document_id is not null');
    }

    public function down(): void
    {
        Schema::table('legal_risk_evidence', function (Blueprint $table): void {
            $table->dropForeign('legal_risk_evidence_document_foreign');
            $table->dropColumn('legal_document_id');
        });
    }
};
