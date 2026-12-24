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
        Schema::create('strategy_evidence', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->string('kind', 32);
            // What the kind has to name: a metric and its figure, an observation, a paper, a method.
            $table->jsonb('source');
            $table->string('standing', 24);
            $table->jsonb('said')->nullable();
            $table->decimal('value', 30, 10)->nullable();
            $table->string('unit', 32)->nullable();
            $table->char('currency', 3)->nullable();
            $table->char('place', 2)->nullable();
            // Three days that are not the same: when it happened, when it was published, when it was seen.
            $table->date('happened_from')->nullable();
            $table->date('happened_to')->nullable();
            $table->date('published_on')->nullable();
            $table->timestampTz('observed_at');
            $table->date('fresh_until')->nullable();
            $table->jsonb('confidence')->nullable();
            $table->jsonb('limitations')->default('[]');
            $table->jsonb('needs')->default('[]');
            $table->char('digest', 64);
            $table->unsignedBigInteger('supersedes_id')->nullable();
            $table->timestampsTz();

            $table->unique(['legal_entity_id', 'digest']);
            $table->unique(['id', 'legal_entity_id']);
            $table->index(['legal_entity_id', 'kind', 'observed_at']);
            $table->index('supersedes_id');
            $table->foreign(['supersedes_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_evidence')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE strategy_evidence ADD CONSTRAINT strategy_evidence_kind_known CHECK (kind IN ('internal_figure', 'public_observation', 'statement', 'document', 'legal_reference', 'estimate'))");
        DB::statement("ALTER TABLE strategy_evidence ADD CONSTRAINT strategy_evidence_standing_known CHECK (standing IN ('verified_internal', 'owner_stated', 'observed_public', 'inferred', 'estimated', 'unknown', 'conflicting'))");
        DB::statement('ALTER TABLE strategy_evidence ADD CONSTRAINT strategy_evidence_days_in_order CHECK (happened_to >= happened_from)');
        DB::unprepared('CREATE TRIGGER strategy_evidence_is_kept BEFORE UPDATE ON strategy_evidence FOR EACH ROW EXECUTE FUNCTION premier_strategy_row_is_kept()');

        Schema::create('strategy_evidence_links', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('strategy_evidence_id');
            // The table of the record and its number.
            $table->string('record_type', 64);
            $table->unsignedBigInteger('record_id');
            $table->string('role', 16);
            $table->timestampsTz();

            $table->unique(['strategy_evidence_id', 'record_type', 'record_id', 'role'], 'strategy_evidence_links_once');
            $table->index(['record_type', 'record_id']);
            $table->index('legal_entity_id');
            $table->foreign(['strategy_evidence_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_evidence')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE strategy_evidence_links ADD CONSTRAINT strategy_evidence_links_role_known CHECK (role IN ('supports', 'contradicts', 'context'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('strategy_evidence_links');
        Schema::dropIfExists('strategy_evidence');
    }
};
