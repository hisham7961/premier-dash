<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Beside the versions of a plan: readings of its key results, how far its initiatives are, what a review found,
 * what hangs on its themes, and the analyses it stands on. Readings and steps are added and never changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        $ofAPlan = static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('strategy_plan_id');
            $table->jsonb('needs')->default('[]');
            $table->unique(['id', 'legal_entity_id']);
            $table->index('legal_entity_id');
            $table->foreign(['strategy_plan_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_plans')->restrictOnDelete();
        };

        Schema::create('strategy_plan_readings', static function (Blueprint $table) use ($ofAPlan): void {
            $ofAPlan($table);
            $table->string('key_result_key', 40);
            // What is measured, so that a key result that measures something else later has a line of its own.
            $table->string('measured', 120);
            $table->date('on_day');
            $table->jsonb('figure');
            $table->unsignedBigInteger('strategy_evidence_id')->nullable();
            $table->foreignId('noted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('note')->nullable();
            $table->timestampTz('created_at');
            $table->index(['strategy_plan_id', 'key_result_key', 'on_day']);
            $table->index('strategy_evidence_id');
            $table->index('noted_by');
            $table->foreign(['strategy_evidence_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_evidence')->restrictOnDelete();
        });

        Schema::create('strategy_plan_steps', static function (Blueprint $table) use ($ofAPlan): void {
            $ofAPlan($table);
            $table->string('initiative_key', 40);
            $table->string('milestone_key', 40)->nullable();
            $table->string('state', 16);
            $table->date('on_day');
            $table->text('note')->nullable();
            $table->foreignId('noted_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at');
            $table->index(['strategy_plan_id', 'initiative_key']);
            $table->index('noted_by');
        });
        DB::statement("ALTER TABLE strategy_plan_steps
            ADD CONSTRAINT strategy_plan_steps_state_known CHECK (state IN ('not_begun', 'underway', 'held_up', 'done', 'dropped')),
            ADD CONSTRAINT strategy_plan_steps_says_why CHECK (state NOT IN ('held_up', 'dropped') OR note IS NOT NULL)");

        Schema::create('strategy_plan_reviews', static function (Blueprint $table) use ($ofAPlan): void {
            $ofAPlan($table);
            $table->unsignedBigInteger('strategy_plan_version_id');
            $table->date('on_day');
            $table->jsonb('found')->default('[]');
            $table->string('state', 16);
            $table->char('digest', 64);
            $table->unsignedBigInteger('draft_version_id')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->text('decided_because')->nullable();
            $table->timestampsTz();
            $table->index(['strategy_plan_id', 'state']);
            $table->index('strategy_plan_version_id');
            $table->index('draft_version_id');
            $table->index('decided_by');
            $table->foreign(['strategy_plan_version_id', 'strategy_plan_id'], 'strategy_plan_reviews_version_foreign')->references(['id', 'strategy_plan_id'])->on('strategy_plan_versions')->restrictOnDelete();
            $table->foreign(['draft_version_id', 'strategy_plan_id'], 'strategy_plan_reviews_draft_foreign')->references(['id', 'strategy_plan_id'])->on('strategy_plan_versions')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE strategy_plan_reviews
            ADD CONSTRAINT strategy_plan_reviews_state_known CHECK (state IN ('open', 'settled', 'set_aside', 'replaced')),
            ADD CONSTRAINT strategy_plan_reviews_set_aside_by_somebody CHECK (state <> 'set_aside' OR (decided_by IS NOT NULL AND decided_because IS NOT NULL))");
        DB::statement("CREATE UNIQUE INDEX strategy_plan_reviews_one_open ON strategy_plan_reviews (strategy_plan_id) WHERE state = 'open'");

        Schema::create('strategy_plan_links', static function (Blueprint $table) use ($ofAPlan): void {
            $ofAPlan($table);
            $table->string('item', 16);
            $table->string('item_key', 40);
            $table->string('kind', 40);
            $table->string('record_type', 60);
            $table->unsignedBigInteger('record_id');
            $table->string('role', 16);
            $table->text('because')->nullable();
            $table->foreignId('added_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('ended_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('ended_at')->nullable();
            $table->timestampsTz();
            $table->index(['strategy_plan_id', 'item_key']);
            $table->index(['record_type', 'record_id']);
            $table->index('added_by');
            $table->index('ended_by');
        });
        DB::statement("ALTER TABLE strategy_plan_links
            ADD CONSTRAINT strategy_plan_links_item_known CHECK (item IN ('theme', 'objective', 'initiative')),
            ADD CONSTRAINT strategy_plan_links_role_known CHECK (role IN ('serves', 'threatens', 'led_to'))");
        DB::statement('CREATE UNIQUE INDEX strategy_plan_links_once ON strategy_plan_links (strategy_plan_id, item_key, record_type, record_id) WHERE ended_at IS NULL');

        Schema::create('strategy_analyses', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('strategy_plan_id')->nullable();
            $table->string('kind', 16);
            $table->string('name', 200);
            $table->string('state', 8)->default('live');
            // What it is about and how it is drawn: the axes of a map, the lines of a matrix, the country, the days.
            $table->jsonb('frame')->default('{}');
            $table->timestampTz('looked_at')->nullable();
            $table->foreignId('made_by')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('profile_version_id')->nullable();
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();
            $table->unique(['id', 'legal_entity_id']);
            $table->index(['legal_entity_id', 'kind', 'state']);
            foreach (['strategy_plan_id', 'made_by', 'profile_version_id'] as $points) {
                $table->index($points);
            }
            $table->foreign(['strategy_plan_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_plans')->restrictOnDelete();
            $table->foreign(['profile_version_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_profile_versions')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE strategy_analyses
            ADD CONSTRAINT strategy_analyses_kind_known CHECK (kind IN ('swot', 'pestle', 'forces', 'bcg', 'positioning', 'scenarios', 'capital')),
            ADD CONSTRAINT strategy_analyses_state_known CHECK (state IN ('live', 'ended'))");

        Schema::create('strategy_analysis_items', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('strategy_analysis_id');
            $table->string('place', 24);
            // The words of a person with their language, or a sentence of the center.
            $table->text('text')->nullable();
            $table->string('language', 2)->nullable();
            $table->jsonb('said')->nullable();
            // The numbers of it, where its analysis works with numbers.
            $table->jsonb('says')->default('{}');
            $table->string('weight', 8)->nullable();
            $table->string('standing', 24);
            $table->date('on_day');
            $table->string('found_by', 8);
            $table->string('state', 12)->default('kept');
            $table->char('identity', 64);
            $table->unsignedBigInteger('replaced_by_id')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->text('decided_because')->nullable();
            $table->jsonb('needs')->default('[]');
            $table->timestampTz('created_at');
            $table->unique(['id', 'legal_entity_id']);
            $table->index('legal_entity_id');
            $table->index(['strategy_analysis_id', 'state']);
            $table->index('replaced_by_id');
            $table->index('decided_by');
            $table->foreign(['strategy_analysis_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_analyses')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE strategy_analysis_items
            ADD CONSTRAINT strategy_analysis_items_says_something CHECK (text IS NOT NULL OR said IS NOT NULL),
            ADD CONSTRAINT strategy_analysis_items_weight_known CHECK (weight IN ('low', 'medium', 'high')),
            ADD CONSTRAINT strategy_analysis_items_found_by_known CHECK (found_by IN ('person', 'engine')),
            ADD CONSTRAINT strategy_analysis_items_state_known CHECK (state IN ('suggested', 'kept', 'left_out', 'replaced')),
            ADD CONSTRAINT strategy_analysis_items_left_out_by_somebody CHECK (state <> 'left_out' OR (decided_by IS NOT NULL AND decided_because IS NOT NULL))");
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION premier_strategy_plan_row_stays() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE what_became text[] := ARRAY['state', 'replaced_by_id', 'decided_by', 'decided_at', 'decided_because'];
            BEGIN
                IF (to_jsonb(NEW) - what_became) IS DISTINCT FROM (to_jsonb(OLD) - what_became) THEN
                    RAISE EXCEPTION 'This is added to and not changed.' USING ERRCODE = 'restrict_violation';
                END IF;
                RETURN NEW;
            END $$;
            SQL);
        foreach (['strategy_plan_readings', 'strategy_plan_steps', 'strategy_analysis_items'] as $table) {
            DB::unprepared("CREATE TRIGGER {$table}_stay BEFORE UPDATE ON {$table} FOR EACH ROW EXECUTE FUNCTION premier_strategy_plan_row_stays();");
        }
    }

    public function down(): void
    {
        foreach (['strategy_analysis_items', 'strategy_analyses', 'strategy_plan_links', 'strategy_plan_reviews', 'strategy_plan_steps', 'strategy_plan_readings'] as $table) {
            Schema::dropIfExists($table);
        }
        DB::unprepared('DROP FUNCTION IF EXISTS premier_strategy_plan_row_stays();');
    }
};
