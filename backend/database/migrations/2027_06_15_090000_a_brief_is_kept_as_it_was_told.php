<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The briefs of a company as they were written, who has seen them, when each person wants which, and the
 * meetings somebody held over one.
 *
 * A brief is never changed: what is known better later is another edition of the same days.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('strategy_briefs', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->string('kind', 16);
            $table->string('slot', 64);
            $table->unsignedSmallInteger('edition')->default(1);
            $table->date('days_from');
            $table->date('days_to');
            $table->foreignId('profile_version_id')->nullable()->constrained('strategy_profile_versions')->restrictOnDelete();
            $table->string('severity', 16)->nullable();
            $table->jsonb('sections');
            $table->jsonb('charts')->default('[]');
            $table->jsonb('coverage');
            $table->char('digest', 64);
            $table->jsonb('needs')->default('[]');
            $table->string('because', 16);
            $table->foreignId('asked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('made_at');

            $table->unique(['legal_entity_id', 'kind', 'slot', 'edition']);
            $table->unique(['id', 'legal_entity_id']);
            $table->index(['legal_entity_id', 'made_at']);
            $table->index('profile_version_id');
            $table->index('asked_by');
        });

        DB::statement("ALTER TABLE strategy_briefs ADD CONSTRAINT strategy_briefs_kind CHECK (kind IN ('daily', 'weekly', 'monthly', 'quarterly', 'annual', 'event'))");
        DB::statement("ALTER TABLE strategy_briefs ADD CONSTRAINT strategy_briefs_because CHECK (because IN ('schedule', 'person', 'event'))");
        DB::statement('ALTER TABLE strategy_briefs ADD CONSTRAINT strategy_briefs_days CHECK (days_from <= days_to AND edition >= 1)');
        DB::statement("ALTER TABLE strategy_briefs ADD CONSTRAINT strategy_briefs_severity CHECK ((kind = 'event') = (severity IS NOT NULL) AND (severity IS NULL OR severity IN ('critical', 'high')))");
        DB::unprepared('CREATE TRIGGER strategy_briefs_are_kept BEFORE UPDATE ON strategy_briefs FOR EACH ROW EXECUTE FUNCTION premier_strategy_row_is_kept()');

        Schema::create('strategy_brief_marks', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('brief_id');
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->jsonb('needs')->default('[]');
            $table->timestampTz('seen_at');
            $table->timestampTz('acknowledged_at')->nullable();

            $table->foreign(['brief_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_briefs')->restrictOnDelete();
            $table->unique(['brief_id', 'user_id']);
            $table->index(['legal_entity_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::create('strategy_brief_settings', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->jsonb('needs')->default('[]');
            $table->jsonb('rhythms');
            $table->jsonb('told')->default('{}');
            $table->jsonb('puts_first')->default('[]');
            $table->string('language', 2)->nullable();
            $table->string('tells_from', 16)->default('critical');
            $table->unsignedSmallInteger('answer_within_hours')->nullable();
            $table->foreignId('stand_in_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('paused_until')->nullable();
            $table->timestampsTz();

            $table->unique(['legal_entity_id', 'user_id']);
            $table->index('user_id');
            $table->index('stand_in_id');
        });

        DB::statement("ALTER TABLE strategy_brief_settings ADD CONSTRAINT strategy_brief_settings_language CHECK (language IS NULL OR language IN ('en', 'ar'))");
        DB::statement("ALTER TABLE strategy_brief_settings ADD CONSTRAINT strategy_brief_settings_tells CHECK (tells_from IN ('critical', 'high', 'none'))");
        DB::statement('ALTER TABLE strategy_brief_settings ADD CONSTRAINT strategy_brief_settings_answer CHECK (answer_within_hours IS NULL OR answer_within_hours BETWEEN 1 AND 72)');

        Schema::create('strategy_meetings', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('brief_id');
            $table->foreignId('ai_conversation_id')->nullable()->constrained('ai_conversations')->nullOnDelete();
            $table->jsonb('needs')->default('[]');
            $table->jsonb('reports')->default('[]');
            $table->string('language', 2);
            $table->timestampTz('opened_at');
            $table->timestampTz('ended_at')->nullable();
            $table->timestampsTz();

            $table->foreign(['brief_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_briefs')->restrictOnDelete();
            $table->unique(['user_id', 'brief_id']);
            $table->index(['brief_id', 'legal_entity_id']);
            $table->index(['legal_entity_id', 'user_id']);
            $table->index('ai_conversation_id');
        });

        DB::statement("ALTER TABLE strategy_meetings ADD CONSTRAINT strategy_meetings_language CHECK (language IN ('en', 'ar'))");
    }

    public function down(): void
    {
        foreach (['strategy_meetings', 'strategy_brief_settings', 'strategy_brief_marks', 'strategy_briefs'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
