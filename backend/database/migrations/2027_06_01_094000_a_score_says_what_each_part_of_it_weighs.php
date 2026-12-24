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
        Schema::create('strategy_score_models', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->string('model', 64);
            $table->unsignedInteger('version');
            $table->jsonb('weights');
            $table->decimal('least_coverage', 5, 2);
            $table->text('because');
            $table->foreignId('changed_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
            $table->timestampsTz();

            $table->unique(['legal_entity_id', 'model', 'version']);
            $table->index('changed_by');
            $table->index('approval_id');
        });

        // Version 1 is what the part of the center that owns the score declares. A company's own begin after it.
        DB::statement('ALTER TABLE strategy_score_models ADD CONSTRAINT strategy_score_models_after_the_first CHECK (version > 1)');
        DB::statement('ALTER TABLE strategy_score_models ADD CONSTRAINT strategy_score_models_coverage CHECK (least_coverage BETWEEN 0 AND 100)');
        DB::unprepared('CREATE TRIGGER strategy_score_models_are_kept BEFORE UPDATE ON strategy_score_models FOR EACH ROW EXECUTE FUNCTION premier_strategy_row_is_kept()');

        Schema::create('strategy_scores', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->string('model', 64);
            $table->unsignedInteger('model_version');
            // The table of what was scored and its number, or nothing where it is the company itself.
            $table->string('subject_type', 64)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->decimal('value', 5, 2)->nullable();
            $table->decimal('coverage', 5, 2);
            $table->jsonb('parts');
            $table->jsonb('blockers')->default('[]');
            $table->unsignedBigInteger('profile_version_id')->nullable();
            $table->jsonb('needs')->default('[]');
            $table->char('digest', 64);
            $table->date('worked_on');
            $table->timestampsTz();

            $table->index(['legal_entity_id', 'model', 'subject_type', 'subject_id', 'worked_on'], 'strategy_scores_of_a_subject');
            $table->unique(['id', 'legal_entity_id']);
            $table->index('profile_version_id');
            $table->foreign(['profile_version_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_profile_versions')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE strategy_scores ADD CONSTRAINT strategy_scores_in_range CHECK ((value IS NULL OR value BETWEEN 0 AND 100) AND coverage BETWEEN 0 AND 100)');
        DB::statement('ALTER TABLE strategy_scores ADD CONSTRAINT strategy_scores_name_a_subject CHECK (num_nonnulls(subject_type, subject_id) IN (0, 2))');
        DB::unprepared('CREATE TRIGGER strategy_scores_are_kept BEFORE UPDATE ON strategy_scores FOR EACH ROW EXECUTE FUNCTION premier_strategy_row_is_kept()');
    }

    public function down(): void
    {
        Schema::dropIfExists('strategy_scores');
        Schema::dropIfExists('strategy_score_models');
    }
};
