<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a person decided about each thing that was read in the paper an entry rests on.
 *
 * The reading belongs to the paper and the entry to its register. This is the act between the two:
 * a date was taken over, a clause became a duty of the contract, or somebody looked at it and left
 * the entry as it was. Named by a fingerprint of what was read, so that reading the same file again
 * does not put it in front of anybody a second time.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('compliance_record_readings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->unsignedBigInteger('compliance_record_id');
            $table->unsignedBigInteger('legal_document_id');

            // A field of the entry, or the register a clause was recorded in under it.
            $table->string('about', 48);
            $table->char('reading_sha256', 64);
            $table->string('outcome', 8);

            // The clause it was, and the entry it became, for the page of either to name the other.
            $table->unsignedBigInteger('legal_document_finding_id')->nullable();
            $table->unsignedBigInteger('became_record_id')->nullable();

            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at');
            $table->timestamps();

            $table->unique(['compliance_record_id', 'legal_document_id', 'about', 'reading_sha256'], 'compliance_record_readings_decided_once');
            $table->index('legal_document_finding_id', 'compliance_record_readings_by_finding');
            $table->index(['legal_entity_id', 'legal_document_id'], 'compliance_record_readings_by_paper');
        });

        foreach ([
            ['record', 'compliance_record_id', 'compliance_records', 'CASCADE'],
            ['document', 'legal_document_id', 'legal_documents', 'CASCADE'],
            ['finding', 'legal_document_finding_id', 'legal_document_findings', 'SET NULL (legal_document_finding_id)'],
            ['became', 'became_record_id', 'compliance_records', 'SET NULL (became_record_id)'],
        ] as [$name, $column, $target, $onDelete]) {
            DB::statement(sprintf(
                'ALTER TABLE compliance_record_readings ADD CONSTRAINT compliance_record_readings_%s_foreign '
                .'FOREIGN KEY (%s, legal_entity_id) REFERENCES %s (id, legal_entity_id) ON DELETE %s',
                $name,
                $column,
                $target,
                $onDelete,
            ));
        }

        DB::statement("ALTER TABLE compliance_record_readings ADD CONSTRAINT compliance_record_readings_outcome_known CHECK (outcome IN ('taken', 'left'))");
        DB::statement("ALTER TABLE compliance_record_readings ADD CONSTRAINT compliance_record_readings_only_what_was_taken_became_an_entry CHECK (became_record_id IS NULL OR outcome = 'taken')");
    }

    public function down(): void
    {
        Schema::dropIfExists('compliance_record_readings');
    }
};
