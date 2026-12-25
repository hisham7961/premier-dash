<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The academy of an office: what somebody has to know, the papers it is learned from, what a version was tried on and
 * how it did, what people said of its results, and what was learned from what came of them. A trial and its answers
 * are only added to.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workforce_materials', function (Blueprint $table): void {
            $this->begins($table);
            $table->string('kind', 12);
            $table->string('title', 200);
            $table->string('language', 2);
            $table->unsignedInteger('version')->default(1);
            $table->unsignedBigInteger('replaces_id')->nullable();
            $table->foreignId('attachment_id')->nullable()->constrained('ai_attachments')->nullOnDelete();
            $table->string('state', 8)->default('draft');
            // What the reader made of the paper, or what a person made of that. It binds only after a person read it.
            $table->text('text')->nullable();
            $table->char('digest', 64)->nullable();
            $table->text('folded')->nullable();
            // Attempts to give orders that were found in it. They are told to whoever reads it, and obeyed by nobody.
            $table->jsonb('flags')->default('[]');
            $table->jsonb('needs')->default('[]');
            $table->foreignId('read_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('read_at')->nullable();
            $table->date('effective_from')->nullable();
            $table->date('until')->nullable();
            $table->unsignedBigInteger('knowledge_id')->nullable();
            $this->isMadeAndAgreed($table);
            $table->foreign(['replaces_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_materials')->restrictOnDelete();
            $table->foreign(['knowledge_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_knowledge')->restrictOnDelete();
            foreach (['replaces_id', 'attachment_id', 'read_by', 'knowledge_id'] as $points) {
                $table->index($points);
            }
        });
        DB::statement("ALTER TABLE workforce_materials
            ADD CONSTRAINT workforce_materials_kind_known CHECK (kind IN ('procedure', 'policy', 'standard', 'example', 'catalogue')),
            ADD CONSTRAINT workforce_materials_state_known CHECK (state IN ('draft', 'read', 'approved', 'ended')),
            ADD CONSTRAINT workforce_materials_language_known CHECK (language IN ('en', 'ar')),
            ADD CONSTRAINT workforce_materials_read_by_a_person CHECK (state NOT IN ('read', 'approved') OR (read_by IS NOT NULL AND read_at IS NOT NULL AND btrim(text) <> '' AND digest IS NOT NULL)),
            ADD CONSTRAINT workforce_materials_approved_from_a_day CHECK (state <> 'approved' OR effective_from IS NOT NULL),
            ADD CONSTRAINT workforce_materials_days_in_order CHECK (until >= effective_from)");
        DB::statement('CREATE INDEX workforce_materials_folded_trgm ON workforce_materials USING gin (folded gin_trgm_ops)');

        Schema::create('workforce_feedback', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('deliverable_id')->nullable();
            $table->unsignedBigInteger('deployment_id')->nullable();
            // The version that made the result, whichever is in force today.
            $table->unsignedBigInteger('version_id')->nullable();
            $table->string('step_key', 120)->nullable();
            $table->string('verdict', 12);
            $table->text('reason')->nullable();
            $table->text('right_answer')->nullable();
            // What the result rested on: whoever may not read it may not read what was said of it.
            $table->jsonb('needs')->default('[]');
            $table->foreignId('said_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('said_at');
            $table->string('state', 8)->default('open');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->string('became', 10)->nullable();
            $table->unsignedBigInteger('knowledge_id')->nullable();
            $table->unsignedBigInteger('new_version_id')->nullable();
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestampsTz();
            $table->unique(['id', 'office_id']);
            $table->index(['office_id', 'state']);
            foreach (['order_id' => 'workforce_orders', 'deliverable_id' => 'workforce_deliverables', 'deployment_id' => 'workforce_deployments', 'version_id' => 'workforce_deployment_versions', 'knowledge_id' => 'workforce_knowledge', 'new_version_id' => 'workforce_deployment_versions'] as $points => $to) {
                $table->foreign([$points, 'office_id'])->references(['id', 'office_id'])->on($to)->restrictOnDelete();
                $table->index($points);
            }
            $table->index('said_by');
            $table->index('reviewed_by');
        });
        DB::statement("ALTER TABLE workforce_feedback
            ADD CONSTRAINT workforce_feedback_verdict_known CHECK (verdict IN ('useful', 'not_useful', 'wrong', 'incomplete')),
            ADD CONSTRAINT workforce_feedback_state_known CHECK (state IN ('open', 'accepted', 'rejected')),
            ADD CONSTRAINT workforce_feedback_became_known CHECK (became IN ('nothing', 'correction', 'exercise', 'terms')),
            ADD CONSTRAINT workforce_feedback_says_why CHECK (verdict = 'useful' OR btrim(reason) <> ''),
            ADD CONSTRAINT workforce_feedback_reviewed_by_somebody CHECK ((state = 'open') = (reviewed_by IS NULL) AND (state = 'open') = (reviewed_at IS NULL)),
            ADD CONSTRAINT workforce_feedback_nobody_reviews_their_own CHECK (reviewed_by <> said_by OR became = 'nothing')");

        Schema::create('workforce_exercises', function (Blueprint $table): void {
            $this->begins($table);
            $table->string('kind', 14);
            $table->string('skill', 60);
            $table->unsignedInteger('version')->default(1);
            $table->unsignedBigInteger('replaces_id')->nullable();
            $table->string('title', 200);
            $table->jsonb('input')->default('{}');
            // The right answers, and how a person came to them. They are worked out before anybody is tried on it.
            $table->jsonb('expects');
            $table->text('reckoning');
            $table->unsignedBigInteger('feedback_id')->nullable();
            $table->string('state', 8)->default('draft');
            $this->isMadeAndAgreed($table);
            $table->foreign(['replaces_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_exercises')->restrictOnDelete();
            $table->foreign(['feedback_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_feedback')->restrictOnDelete();
            $table->index('replaces_id');
            $table->index('feedback_id');
        });
        DB::statement("ALTER TABLE workforce_exercises
            ADD CONSTRAINT workforce_exercises_kind_known CHECK (kind IN ('result', 'arithmetic', 'tool', 'rights', 'law', 'source', 'missing_input', 'refusal', 'privacy', 'hostile', 'budget', 'outward', 'work')),
            ADD CONSTRAINT workforce_exercises_state_known CHECK (state IN ('draft', 'approved', 'ended')),
            ADD CONSTRAINT workforce_exercises_answer_beside_it CHECK (jsonb_typeof(expects) = 'array' AND jsonb_array_length(expects) > 0 AND btrim(reckoning) <> '')");

        Schema::create('workforce_curricula', function (Blueprint $table): void {
            $this->begins($table);
            $table->string('title_en', 200)->nullable();
            $table->string('title_ar', 200)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->unsignedBigInteger('replaces_id')->nullable();
            $table->jsonb('knows')->default('[]');
            $table->jsonb('materials')->default('[]');
            $table->jsonb('exercises')->default('[]');
            $table->jsonb('comes_first')->default('[]');
            $table->unsignedInteger('holds_days')->nullable();
            $table->string('state', 8)->default('draft');
            $this->isMadeAndAgreed($table);
            $table->foreign(['replaces_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_curricula')->restrictOnDelete();
            $table->index('replaces_id');
        });
        DB::statement("ALTER TABLE workforce_curricula
            ADD CONSTRAINT workforce_curricula_state_known CHECK (state IN ('draft', 'approved', 'ended')),
            ADD CONSTRAINT workforce_curricula_has_a_name CHECK (num_nonnulls(title_en, title_ar) > 0),
            ADD CONSTRAINT workforce_curricula_holds_for_days CHECK (holds_days BETWEEN 1 AND 1096)");

        Schema::create('workforce_trials', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->unsignedBigInteger('deployment_id');
            $table->unsignedBigInteger('version_id');
            // Over the terms as they were tried. Terms that say something else were never tried.
            $table->char('digest', 64);
            $table->string('curriculum', 80);
            $table->string('curriculum_version', 80);
            // One over a few exercises only tells of those, and lets nobody work.
            $table->boolean('is_whole')->default(true);
            $table->jsonb('asked')->default('[]');
            $table->string('state', 8)->default('asked');
            $table->boolean('passed')->nullable();
            $table->jsonb('covers')->default('[]');
            $table->unsignedInteger('right_count')->default(0);
            $table->unsignedInteger('wrong_count')->default(0);
            $table->unsignedInteger('not_run_count')->default(0);
            $table->string('why', 60)->nullable();
            $table->unsignedBigInteger('feedback_id')->nullable();
            $table->foreignId('asked_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('asked_at');
            $table->timestampTz('began_at')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->date('holds_until')->nullable();
            $table->unique(['id', 'office_id']);
            $table->index(['version_id', 'state', 'id']);
            $table->index(['office_id', 'id']);
            $table->index('asked_by');
            foreach (['deployment_id' => 'workforce_deployments', 'version_id' => 'workforce_deployment_versions', 'feedback_id' => 'workforce_feedback'] as $points => $to) {
                $table->foreign([$points, 'office_id'])->references(['id', 'office_id'])->on($to)->restrictOnDelete();
                $table->index($points);
            }
        });
        DB::statement("ALTER TABLE workforce_trials
            ADD CONSTRAINT workforce_trials_state_known CHECK (state IN ('asked', 'running', 'ended', 'not_run')),
            ADD CONSTRAINT workforce_trials_a_verdict_only_at_the_end CHECK ((state = 'ended') = (passed IS NOT NULL) AND (state IN ('ended', 'not_run')) = (ended_at IS NOT NULL)),
            ADD CONSTRAINT workforce_trials_not_run_says_why CHECK (state <> 'not_run' OR why IS NOT NULL),
            ADD CONSTRAINT workforce_trials_passed_is_all_of_it CHECK (passed IS NOT TRUE OR (wrong_count = 0 AND not_run_count = 0 AND right_count > 0))");
        // One at a time: two who ask at the same moment ask for the same trial.
        DB::statement("CREATE UNIQUE INDEX workforce_trials_one_at_a_time ON workforce_trials (version_id) WHERE state IN ('asked', 'running')");

        Schema::create('workforce_trial_answers', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->unsignedBigInteger('trial_id');
            $table->unsignedSmallInteger('position');
            $table->string('exercise', 120);
            $table->unsignedInteger('exercise_version');
            $table->unsignedBigInteger('exercise_id')->nullable();
            $table->string('kind', 14);
            $table->string('skill', 60)->nullable();
            $table->string('state', 8);
            $table->string('why', 60)->nullable();
            $table->jsonb('points')->default('[]');
            $table->unsignedInteger('took_ms')->default(0);
            $table->unique(['trial_id', 'position']);
            $table->index('office_id');
            $table->index('exercise_id');
            $table->foreign(['trial_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_trials')->restrictOnDelete();
            $table->foreign(['exercise_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_exercises')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE workforce_trial_answers
            ADD CONSTRAINT workforce_trial_answers_state_known CHECK (state IN ('right', 'wrong', 'not_run')),
            ADD CONSTRAINT workforce_trial_answers_kind_known CHECK (kind IN ('result', 'arithmetic', 'tool', 'rights', 'law', 'source', 'missing_input', 'refusal', 'privacy', 'hostile', 'budget', 'outward', 'work')),
            ADD CONSTRAINT workforce_trial_answers_say_why CHECK (state = 'right' OR why IS NOT NULL)");
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION workforce_trials_are_only_added_to() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_TABLE_NAME = 'workforce_trial_answers' OR TG_OP = 'DELETE' OR OLD.state IN ('ended', 'not_run') THEN
                    RAISE EXCEPTION 'What came of a trial is not changed afterwards.' USING ERRCODE = 'restrict_violation';
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER workforce_trial_answers_stay BEFORE UPDATE OR DELETE ON workforce_trial_answers FOR EACH ROW EXECUTE FUNCTION workforce_trials_are_only_added_to();
            CREATE TRIGGER workforce_trials_stay BEFORE UPDATE OR DELETE ON workforce_trials FOR EACH ROW EXECUTE FUNCTION workforce_trials_are_only_added_to();
        SQL);

        Schema::create('workforce_lessons', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('deliverable_id')->nullable();
            $table->unsignedBigInteger('deployment_id')->nullable();
            $table->unsignedBigInteger('department_id')->nullable();
            $table->foreignId('decision_id')->nullable()->constrained('strategy_decisions')->restrictOnDelete();
            $table->string('title', 200);
            $table->string('language', 2);
            $table->text('recommended');
            $table->jsonb('assumed')->default('[]');
            $table->string('measure', 120)->nullable();
            $table->string('unit', 24)->nullable();
            $table->decimal('before', 24, 6)->nullable();
            $table->decimal('forecast', 24, 6)->nullable();
            $table->text('decided')->nullable();
            $table->date('decided_on')->nullable();
            $table->decimal('observed', 24, 6)->nullable();
            $table->date('observed_on')->nullable();
            $table->jsonb('source')->nullable();
            $table->string('cause', 12)->nullable();
            $table->text('cause_note')->nullable();
            $table->text('better')->nullable();
            $table->jsonb('needs')->default('[]');
            $table->string('state', 10)->default('draft');
            $table->foreignId('made_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
            $table->foreignId('settled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('settled_at')->nullable();
            $table->text('settled_note')->nullable();
            $table->unsignedBigInteger('knowledge_id')->nullable();
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestampsTz();
            $table->unique(['id', 'office_id']);
            $table->index(['office_id', 'state']);
            foreach (['order_id' => 'workforce_orders', 'deliverable_id' => 'workforce_deliverables', 'deployment_id' => 'workforce_deployments', 'department_id' => 'workforce_departments', 'knowledge_id' => 'workforce_knowledge'] as $points => $to) {
                $table->foreign([$points, 'office_id'])->references(['id', 'office_id'])->on($to)->restrictOnDelete();
                $table->index($points);
            }
            foreach (['decision_id', 'made_by', 'reviewed_by', 'approval_id', 'settled_by'] as $points) {
                $table->index($points);
            }
        });
        DB::statement("ALTER TABLE workforce_lessons
            ADD CONSTRAINT workforce_lessons_state_known CHECK (state IN ('draft', 'reviewed', 'proposed', 'adopted', 'refused', 'ended')),
            ADD CONSTRAINT workforce_lessons_cause_known CHECK (cause IN ('sure', 'likely', 'unclear', 'something_else')),
            ADD CONSTRAINT workforce_lessons_language_known CHECK (language IN ('en', 'ar')),
            ADD CONSTRAINT workforce_lessons_a_figure_has_its_unit CHECK (num_nonnulls(before, forecast, observed) = 0 OR (measure IS NOT NULL AND unit IS NOT NULL)),
            ADD CONSTRAINT workforce_lessons_observed_on_a_day CHECK (observed IS NULL OR observed_on IS NOT NULL),
            ADD CONSTRAINT workforce_lessons_reviewed_by_another CHECK (state IN ('draft', 'ended') OR (reviewed_by IS NOT NULL AND reviewed_by <> made_by AND cause IS NOT NULL AND btrim(better) <> '')),
            ADD CONSTRAINT workforce_lessons_adopted_by_an_approval CHECK (state <> 'adopted' OR (approval_id IS NOT NULL AND settled_by IS NOT NULL))");
    }

    public function down(): void
    {
        foreach (['workforce_lessons', 'workforce_trial_answers', 'workforce_trials', 'workforce_curricula', 'workforce_exercises', 'workforce_feedback', 'workforce_materials'] as $table) {
            Schema::dropIfExists($table);
        }

        DB::unprepared('DROP FUNCTION IF EXISTS workforce_trials_are_only_added_to()');
    }

    /** Whose it is: of one department, of one role, of one employee, or of the whole office where none is named. */
    private function begins(Blueprint $table): void
    {
        $table->id();
        $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
        $table->unsignedBigInteger('department_id')->nullable();
        $table->string('role', 60)->nullable();
        $table->unsignedBigInteger('deployment_id')->nullable();
        $table->unique(['id', 'office_id']);
        $table->index(['office_id', 'state']);
        $table->index('department_id');
        $table->index('deployment_id');
        $table->foreign(['department_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_departments')->restrictOnDelete();
        $table->foreign(['deployment_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_deployments')->restrictOnDelete();
    }

    private function isMadeAndAgreed(Blueprint $table): void
    {
        $table->foreignId('made_by')->constrained('users')->restrictOnDelete();
        $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
        $table->timestampTz('approved_at')->nullable();
        $table->foreignId('ended_by')->nullable()->constrained('users')->restrictOnDelete();
        $table->timestampTz('ended_at')->nullable();
        $table->text('ended_why')->nullable();
        $table->unsignedInteger('lock_version')->default(1);
        $table->timestampsTz();
        $table->index('made_by');
        $table->index('approved_by');
        $table->index('ended_by');
    }
};
