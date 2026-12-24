<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One question of one company from the day it was asked to the day its outcome was measured: its options, the
 * packet of evidence the board was given, what each voice said, the yes, and what came of it.
 *
 * What was handed in, heard, said and measured is never changed. A decision has a state that moves, and its
 * steps say how.
 */
return new class extends Migration
{
    private const STATES = "('open', 'draft', 'under_review', 'awaiting_approval', 'approved', 'rejected', 'deferred', 'in_progress', 'closed', 'reopened', 'outcome_measured')";

    public function up(): void
    {
        Schema::create('strategy_decisions', static function (Blueprint $table): void {
            self::ofACompany($table);
            $table->string('kind', 24);
            $table->string('question', 300)->nullable();
            // What the center asked by itself, as a sentence of its own in both languages.
            $table->jsonb('asked')->nullable();
            $table->string('language', 2)->nullable();
            $table->text('why')->nullable();
            $table->string('severity', 16)->default('medium');
            $table->string('state', 24)->default('open');
            $table->string('state_before', 24)->nullable();
            $table->date('decide_by')->nullable();
            $table->date('deferred_until')->nullable();
            $table->foreignId('holder_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('asked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->jsonb('origin')->nullable();
            $table->char('origin_key', 64)->nullable();
            $table->date('began_on')->nullable();
            $table->date('closed_on')->nullable();
            $table->text('closed_note')->nullable();
            // What the approved version rested on and says something else now, for one that is carried out already.
            $table->jsonb('look_again')->default('[]');
            $table->timestampTz('looked_again_at')->nullable();
            // Why the outcome could not be measured on its day.
            $table->jsonb('waits')->nullable();
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();
            $table->unique(['id', 'legal_entity_id']);
            $table->index(['legal_entity_id', 'state']);
            $table->index('holder_id');
            $table->index('asked_by');
        });
        DB::statement('ALTER TABLE strategy_decisions ADD CONSTRAINT strategy_decisions_state CHECK (state IN '.self::STATES.' AND (state_before IS NULL OR state_before IN '.self::STATES.'))');
        DB::statement("ALTER TABLE strategy_decisions ADD CONSTRAINT strategy_decisions_severity CHECK (severity IN ('critical', 'high', 'medium', 'low'))");
        DB::statement('ALTER TABLE strategy_decisions ADD CONSTRAINT strategy_decisions_asks_something CHECK (question IS NOT NULL OR asked IS NOT NULL)');
        DB::statement("ALTER TABLE strategy_decisions ADD CONSTRAINT strategy_decisions_put_off CHECK ((state = 'deferred') = (deferred_until IS NOT NULL) AND (state <> 'deferred' OR state_before IS NOT NULL))");
        // One thing that came up is one question, however often it is brought.
        DB::statement("CREATE UNIQUE INDEX strategy_decisions_one_for_a_thing ON strategy_decisions (legal_entity_id, origin_key) WHERE origin_key IS NOT NULL AND state NOT IN ('rejected', 'closed', 'outcome_measured')");

        Schema::create('strategy_decision_versions', static function (Blueprint $table): void {
            self::ofADecision($table);
            $table->unsignedInteger('version');
            $table->unsignedBigInteger('instead_of_id')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->string('state', 16)->default('draft');
            $table->string('question', 300);
            $table->text('scope')->nullable();
            $table->text('baseline')->nullable();
            $table->jsonb('options')->default('[]');
            $table->jsonb('weights')->default('{}');
            $table->text('weights_because')->nullable();
            $table->jsonb('assumptions')->default('[]');
            $table->string('chosen', 40)->nullable();
            $table->text('because')->nullable();
            $table->foreignId('responsible_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->date('holds_until')->nullable();
            $table->jsonb('measure')->nullable();
            $table->unsignedBigInteger('session_id')->nullable();
            $table->unsignedBigInteger('profile_version_id')->nullable();
            $table->jsonb('writers')->default('[]');
            $table->char('digest', 64)->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('submitted_at')->nullable();
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->text('decided_note')->nullable();
            $table->jsonb('void_because')->nullable();
            $table->timestampTz('voided_at')->nullable();
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();
            $table->unique(['decision_id', 'version']);
            $table->unique(['id', 'legal_entity_id']);
            foreach (['responsible_id', 'submitted_by', 'approval_id', 'decided_by', 'session_id', 'profile_version_id', 'instead_of_id'] as $column) {
                $table->index($column);
            }
            $table->foreign(['profile_version_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_profile_versions')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE strategy_decision_versions ADD CONSTRAINT strategy_decision_versions_instead_of FOREIGN KEY (instead_of_id, legal_entity_id) REFERENCES strategy_decision_versions (id, legal_entity_id) ON DELETE RESTRICT');
        DB::statement("ALTER TABLE strategy_decision_versions ADD CONSTRAINT strategy_decision_versions_state CHECK (state IN ('draft', 'waiting', 'approved', 'refused', 'void', 'replaced'))");
        DB::statement("CREATE UNIQUE INDEX strategy_decision_versions_one_is_written ON strategy_decision_versions (decision_id) WHERE state IN ('draft', 'waiting')");
        DB::statement("CREATE UNIQUE INDEX strategy_decision_versions_one_holds ON strategy_decision_versions (decision_id) WHERE state = 'approved'");
        // What somebody was asked to agree to stands as it was asked, whatever becomes of the request.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION premier_strategy_decision_is_kept() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF OLD.state <> 'draft' AND (
                    ROW(OLD.decision_id, OLD.legal_entity_id, OLD.version, OLD.question, OLD.scope, OLD.baseline, OLD.options, OLD.weights, OLD.weights_because, OLD.assumptions,
                        OLD.chosen, OLD.because, OLD.responsible_id, OLD.holds_until, OLD.measure, OLD.session_id)
                    IS DISTINCT FROM
                    ROW(NEW.decision_id, NEW.legal_entity_id, NEW.version, NEW.question, NEW.scope, NEW.baseline, NEW.options, NEW.weights, NEW.weights_because, NEW.assumptions,
                        NEW.chosen, NEW.because, NEW.responsible_id, NEW.holds_until, NEW.measure, NEW.session_id)
                ) THEN
                    RAISE EXCEPTION 'A version of a decision that was handed in is never changed. Write the next one.';
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER strategy_decision_versions_are_kept BEFORE UPDATE ON strategy_decision_versions FOR EACH ROW EXECUTE FUNCTION premier_strategy_decision_is_kept();
        SQL);

        Schema::create('strategy_board_sessions', static function (Blueprint $table): void {
            self::ofADecision($table);
            $table->unsignedBigInteger('decision_version_id');
            $table->string('because', 16);
            $table->foreignId('called_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('state', 16)->default('asked');
            $table->char('asked_digest', 64);
            $table->jsonb('packet')->default('[]');
            $table->char('packet_digest', 64)->nullable();
            $table->jsonb('versions')->default('{}');
            $table->jsonb('missing')->default('[]');
            $table->unsignedBigInteger('profile_version_id')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();
            $table->unique(['id', 'legal_entity_id']);
            $table->index(['decision_version_id', 'id']);
            $table->index('called_by');
            $table->index('profile_version_id');
            $table->foreign(['decision_version_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_decision_versions')->restrictOnDelete();
            $table->foreign(['profile_version_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_profile_versions')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE strategy_board_sessions ADD CONSTRAINT strategy_board_sessions_state CHECK (state IN ('asked', 'sitting', 'heard', 'failed') AND because IN ('person', 'opportunity', 'alert'))");
        DB::statement("CREATE UNIQUE INDEX strategy_board_sessions_one_sits ON strategy_board_sessions (decision_version_id) WHERE state IN ('asked', 'sitting')");
        DB::unprepared("CREATE TRIGGER strategy_board_sessions_are_kept BEFORE UPDATE ON strategy_board_sessions FOR EACH ROW WHEN (OLD.state = 'heard') EXECUTE FUNCTION premier_strategy_row_is_kept()");
        DB::statement('ALTER TABLE strategy_decision_versions ADD CONSTRAINT strategy_decision_versions_session FOREIGN KEY (session_id, legal_entity_id) REFERENCES strategy_board_sessions (id, legal_entity_id) ON DELETE RESTRICT');

        Schema::create('strategy_board_voices', static function (Blueprint $table): void {
            self::ofASession($table);
            $table->string('voice', 16);
            $table->string('position', 16);
            $table->string('option_key', 40)->nullable();
            $table->jsonb('against')->default('[]');
            $table->jsonb('scores')->default('[]');
            $table->jsonb('reasons')->default('[]');
            $table->jsonb('challenges')->default('[]');
            $table->jsonb('alternatives')->default('[]');
            $table->jsonb('confidence')->nullable();
            $table->jsonb('rests_on')->default('[]');
            $table->jsonb('given')->default('[]');
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();
            $table->unique(['session_id', 'voice']);
        });
        DB::statement("ALTER TABLE strategy_board_voices ADD CONSTRAINT strategy_board_voices_position CHECK (position IN ('for', 'abstains', 'failed') AND (position = 'for') = (option_key IS NOT NULL))");
        self::keep('strategy_board_voices');

        // Beside the session, because it takes every permission the matrix rests on and the session does not.
        Schema::create('strategy_board_results', static function (Blueprint $table): void {
            self::ofASession($table);
            $table->jsonb('matrix');
            $table->jsonb('weights');
            $table->unsignedInteger('weights_version');
            $table->jsonb('sensitivity')->default('[]');
            $table->jsonb('checks')->default('[]');
            $table->string('recommended', 40)->nullable();
            $table->jsonb('why');
            $table->jsonb('gaps')->default('[]');
            $table->jsonb('confidence');
            $table->jsonb('rests_on')->default('[]');
            $table->char('digest', 64);
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();
            $table->unique('session_id');
            $table->unique(['id', 'legal_entity_id']);
        });
        self::keep('strategy_board_results');

        Schema::create('strategy_board_words', static function (Blueprint $table): void {
            self::ofASession($table);
            $table->string('voice', 16)->nullable();
            $table->string('language', 2);
            $table->text('text');
            $table->string('model');
            $table->string('provider');
            $table->timestampTz('written_at');
            $table->foreignId('asked_by')->constrained('users')->restrictOnDelete();
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();
            $table->index(['session_id', 'voice', 'language']);
            $table->index('asked_by');
        });
        self::keep('strategy_board_words');

        Schema::create('strategy_decision_steps', static function (Blueprint $table): void {
            self::ofADecision($table);
            $table->unsignedInteger('version')->nullable();
            $table->string('step', 32);
            $table->string('from_state', 24)->nullable();
            $table->string('to_state', 24)->nullable();
            $table->jsonb('with')->default('{}');
            $table->text('note')->nullable();
            $table->foreignId('by_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();
            $table->index(['decision_id', 'id']);
            $table->index('by_id');
        });
        self::keep('strategy_decision_steps');

        Schema::create('strategy_outcomes', static function (Blueprint $table): void {
            self::ofADecision($table);
            $table->unsignedBigInteger('decision_version_id');
            $table->jsonb('measure');
            $table->date('days_from');
            $table->date('days_to');
            $table->jsonb('before')->nullable();
            $table->jsonb('after');
            $table->decimal('expected', 24, 6);
            $table->decimal('variance', 24, 6);
            $table->decimal('off_percent', 12, 2)->nullable();
            $table->string('outcome', 16);
            $table->jsonb('beside')->default('[]');
            $table->jsonb('could_not_say')->default('[]');
            $table->text('note')->nullable();
            $table->foreignId('told_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();
            $table->unique('decision_version_id');
            $table->unique(['id', 'legal_entity_id']);
            $table->index('told_by');
            $table->foreign(['decision_version_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_decision_versions')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE strategy_outcomes ADD CONSTRAINT strategy_outcomes_outcome CHECK (outcome IN ('as_expected', 'better', 'worse'))");
        self::keep('strategy_outcomes');

        Schema::create('strategy_lessons', static function (Blueprint $table): void {
            self::ofADecision($table);
            $table->string('kind', 24);
            $table->text('text');
            $table->string('language', 2);
            $table->string('state', 16)->default('proposed');
            $table->foreignId('written_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();
            $table->index(['legal_entity_id', 'state', 'kind']);
            $table->index('decision_id');
            $table->index('written_by');
            $table->index('reviewed_by');
        });
        DB::statement("ALTER TABLE strategy_lessons ADD CONSTRAINT strategy_lessons_state CHECK (state IN ('proposed', 'approved', 'retired'))");

        Schema::create('strategy_recommendation_marks', static function (Blueprint $table): void {
            self::ofASession($table);
            $table->string('kind', 24);
            $table->string('mark', 16);
            $table->text('because')->nullable();
            $table->foreignId('by_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('taken_back_at')->nullable();
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();
            $table->index(['legal_entity_id', 'kind']);
            $table->index('by_id');
        });
        DB::statement("ALTER TABLE strategy_recommendation_marks ADD CONSTRAINT strategy_recommendation_marks_mark CHECK (mark IN ('wrong', 'irrelevant', 'useful', 'incomplete'))");
        DB::statement('CREATE UNIQUE INDEX strategy_recommendation_marks_one_each ON strategy_recommendation_marks (session_id, by_id) WHERE taken_back_at IS NULL');

        Schema::create('strategy_calibrations', static function (Blueprint $table): void {
            self::ofACompany($table);
            $table->string('kind', 24);
            $table->string('state', 16)->default('suggested');
            $table->jsonb('counts');
            $table->jsonb('mark_ids');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();
            $table->index(['legal_entity_id', 'state']);
            $table->index('reviewed_by');
        });
        DB::statement("ALTER TABLE strategy_calibrations ADD CONSTRAINT strategy_calibrations_state CHECK (state IN ('suggested', 'in_force', 'dismissed', 'ended'))");
        DB::statement("CREATE UNIQUE INDEX strategy_calibrations_one_of_each ON strategy_calibrations (legal_entity_id, kind) WHERE state IN ('suggested', 'in_force')");

        Schema::create('strategy_inbox_marks', static function (Blueprint $table): void {
            self::ofACompany($table);
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('kind', 64);
            $table->unsignedBigInteger('record_id');
            $table->timestampTz('seen_at')->nullable();
            $table->date('put_off_until')->nullable();
            $table->string('severity', 16);
            $table->text('note')->nullable();
            $table->timestampsTz();
            $table->unique(['legal_entity_id', 'user_id', 'kind', 'record_id']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::table('strategy_decision_versions', static fn (Blueprint $table) => $table->dropForeign('strategy_decision_versions_session'));

        foreach (['inbox_marks', 'calibrations', 'recommendation_marks', 'lessons', 'outcomes', 'decision_steps', 'board_words', 'board_results', 'board_voices', 'board_sessions', 'decision_versions', 'decisions'] as $table) {
            Schema::dropIfExists('strategy_'.$table);
        }

        DB::unprepared('DROP FUNCTION IF EXISTS premier_strategy_decision_is_kept()');
    }

    private static function ofACompany(Blueprint $table): void
    {
        $table->id();
        $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
    }

    private static function ofADecision(Blueprint $table): void
    {
        self::ofACompany($table);
        $table->unsignedBigInteger('decision_id');
        $table->index('legal_entity_id');
        $table->foreign(['decision_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_decisions')->restrictOnDelete();
    }

    private static function ofASession(Blueprint $table): void
    {
        self::ofACompany($table);
        $table->unsignedBigInteger('session_id');
        $table->index('legal_entity_id');
        $table->foreign(['session_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_board_sessions')->restrictOnDelete();
    }

    private static function keep(string $table): void
    {
        DB::unprepared("CREATE TRIGGER {$table}_are_kept BEFORE UPDATE ON {$table} FOR EACH ROW EXECUTE FUNCTION premier_strategy_row_is_kept()");
    }
};
