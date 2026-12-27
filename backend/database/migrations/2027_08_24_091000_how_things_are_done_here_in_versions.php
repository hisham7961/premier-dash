<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Procedures, policies, rules, lessons and guides of a company, each in versions of which one is in force on a day. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enterprise_procedures', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedInteger('number');
            $table->string('kind', 10);
            $table->string('area', 12)->nullable();
            // The process it is about, by the code its cases carry.
            $table->string('process', 64)->nullable();
            // What its reader has to hold beside seeing how the company works.
            $table->jsonb('needs');
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            // How long the words of a version are kept after it was replaced. Empty is for good.
            $table->unsignedSmallInteger('keeps_months')->nullable();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz(6);

            $table->unique(['id', 'legal_entity_id']);
            $table->unique(['legal_entity_id', 'number']);
            $table->index('owner_id');
            $table->index('recorded_by');
        });
        DB::statement("ALTER TABLE enterprise_procedures
            ADD CONSTRAINT enterprise_procedures_kind_known CHECK (kind IN ('procedure', 'policy', 'rule', 'lesson', 'guide')),
            ADD CONSTRAINT enterprise_procedures_keeps CHECK (keeps_months IS NULL OR keeps_months BETWEEN 1 AND 600)");

        Schema::create('enterprise_procedure_versions', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('enterprise_procedure_id');
            $table->foreign(['enterprise_procedure_id', 'legal_entity_id'], 'enterprise_procedure_versions_of_its_procedure')->references(['id', 'legal_entity_id'])->on('enterprise_procedures')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('state', 10)->default('draft');
            $table->string('title', 200);
            $table->string('summary', 1000)->nullable();
            // What its reader has to hold, as its procedure says it: they are changed together.
            $table->jsonb('needs');
            $table->text('text')->nullable();
            // Its words as they are searched. Those of a paper stay in the archive and are read there.
            $table->text('folded')->nullable();
            $table->foreignId('legal_document_id')->nullable()->constrained('legal_documents')->restrictOnDelete();
            $table->jsonb('steps');
            $table->string('because', 500);
            $table->date('from_day')->nullable();
            $table->date('to_day')->nullable();
            $table->date('review_on')->nullable();
            $table->foreignId('written_by')->constrained('users')->restrictOnDelete();
            // Everybody who had a hand in it: none of them says yes to it.
            $table->jsonb('writers');
            $table->string('drafted_with', 8)->default('person');
            $table->string('drafted_by_name', 200)->nullable();
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at', 6)->nullable();
            $table->char('text_sha256', 64)->nullable();
            $table->timestampTz('forgotten_at', 6)->nullable();
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestampsTz(6);

            $table->unique(['id', 'legal_entity_id']);
            $table->unique(['enterprise_procedure_id', 'version']);
            $table->index(['enterprise_procedure_id', 'legal_entity_id']);
            $table->index('legal_entity_id');
            $table->index('legal_document_id');
            $table->index('written_by');
            $table->index('approval_id');
            $table->index('decided_by');
        });
        DB::statement("ALTER TABLE enterprise_procedure_versions
            ADD CONSTRAINT enterprise_procedure_versions_state_known CHECK (state IN ('draft', 'waiting', 'approved', 'refused', 'withdrawn')),
            ADD CONSTRAINT enterprise_procedure_versions_drafted_with_known CHECK (drafted_with IN ('person', 'employee', 'model')),
            ADD CONSTRAINT enterprise_procedure_versions_days_in_order CHECK (to_day IS NULL OR (from_day IS NOT NULL AND to_day >= from_day)),
            ADD CONSTRAINT enterprise_procedure_versions_says_something CHECK (text IS NOT NULL OR legal_document_id IS NOT NULL OR forgotten_at IS NOT NULL),
            ADD CONSTRAINT enterprise_procedure_versions_one_or_the_other CHECK (text IS NULL OR legal_document_id IS NULL),
            ADD CONSTRAINT enterprise_procedure_versions_forgotten_whole CHECK (forgotten_at IS NULL OR (text IS NULL AND folded IS NULL AND to_day IS NOT NULL)),
            ADD CONSTRAINT enterprise_procedure_versions_approved_whole CHECK (state <> 'approved' OR (from_day IS NOT NULL AND review_on IS NOT NULL AND approval_id IS NOT NULL AND decided_by IS NOT NULL AND decided_by <> written_by)),
            ADD CONSTRAINT enterprise_procedure_versions_one_a_day EXCLUDE USING gist (int8range(enterprise_procedure_id, enterprise_procedure_id, '[]') WITH &&, daterange(from_day, to_day, '[]') WITH &&) WHERE (state = 'approved')");
        DB::statement('CREATE INDEX enterprise_procedure_versions_folded_trgm ON enterprise_procedure_versions USING gin (folded gin_trgm_ops)');
    }

    public function down(): void
    {
        Schema::dropIfExists('enterprise_procedure_versions');
        Schema::dropIfExists('enterprise_procedures');
    }
};
