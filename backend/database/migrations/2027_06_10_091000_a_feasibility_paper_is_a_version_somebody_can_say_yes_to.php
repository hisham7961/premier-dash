<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The feasibility papers of an opportunity, the steps it takes and their approval, the figures that came in
 * against what was agreed, and what somebody concluded from them.
 *
 * A version of a paper, and a review, is never changed. A step is changed once, by its answer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('strategy_papers', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('opportunity_id');
            $table->unsignedSmallInteger('round');
            $table->string('name', 200);
            $table->unsignedInteger('newest_version')->default(0);
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();

            $table->unique(['id', 'legal_entity_id']);
            $table->foreign(['opportunity_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_opportunities')->restrictOnDelete();
            $table->index(['opportunity_id', 'round']);
            $table->index('legal_entity_id');
            $table->index('started_by');
        });

        Schema::create('strategy_paper_versions', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('strategy_paper_id');
            $table->unsignedInteger('version');
            $table->string('language', 2);
            $table->jsonb('content');
            $table->jsonb('figures')->default('{}');
            $table->jsonb('gaps')->default('[]');
            $table->jsonb('verdict');
            $table->jsonb('law')->nullable();
            $table->string('engine_version', 16)->nullable();
            $table->unsignedBigInteger('profile_version_id')->nullable();
            $table->char('digest', 64);
            $table->foreignId('made_by')->constrained('users')->restrictOnDelete();
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();

            $table->unique(['strategy_paper_id', 'version']);
            $table->unique(['id', 'legal_entity_id']);
            $table->foreign(['strategy_paper_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_papers')->restrictOnDelete();
            $table->foreign(['profile_version_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_profile_versions')->restrictOnDelete();
            $table->index('legal_entity_id');
            $table->index('profile_version_id');
            $table->index('made_by');
        });

        DB::unprepared('CREATE TRIGGER strategy_paper_versions_are_kept BEFORE UPDATE ON strategy_paper_versions FOR EACH ROW EXECUTE FUNCTION premier_strategy_row_is_kept()');

        Schema::create('strategy_opportunity_moves', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('opportunity_id');
            $table->unsignedSmallInteger('round');
            $table->string('kind', 16);
            $table->string('from_stage', 24)->nullable();
            $table->string('to_stage', 24);
            $table->string('state', 16);
            $table->text('because')->nullable();
            $table->jsonb('said')->nullable();
            $table->unsignedBigInteger('sign_id')->nullable();
            $table->foreignId('person_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_on')->nullable();
            $table->decimal('budget', 20, 3)->nullable();
            $table->char('currency', 3)->nullable();
            $table->boolean('is_outside')->default(false);
            $table->unsignedBigInteger('paper_version_id')->nullable();
            $table->unsignedBigInteger('evidence_id')->nullable();
            $table->jsonb('asked')->nullable();
            $table->char('digest', 64)->nullable();
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
            $table->foreignId('made_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();

            $table->foreign(['opportunity_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_opportunities')->restrictOnDelete();
            $table->foreign(['paper_version_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_paper_versions')->restrictOnDelete();
            $table->foreign('sign_id')->references('id')->on('strategy_opportunity_signs')->restrictOnDelete();
            $table->foreign('evidence_id')->references('id')->on('strategy_evidence')->restrictOnDelete();
            $table->index(['opportunity_id', 'id']);
            $table->index(['legal_entity_id', 'created_at']);

            foreach (['person_id', 'paper_version_id', 'sign_id', 'evidence_id', 'approval_id', 'made_by', 'decided_by'] as $column) {
                $table->index($column);
            }
        });

        DB::statement("ALTER TABLE strategy_opportunity_moves ADD CONSTRAINT strategy_opportunity_moves_state CHECK (state IN ('made', 'waiting', 'approved', 'refused', 'withdrawn'))");
        DB::statement('ALTER TABLE strategy_opportunity_moves ADD CONSTRAINT strategy_opportunity_moves_money CHECK ((budget IS NULL) = (currency IS NULL) AND budget >= 0)');
        // Two answers waited for at once would each be given to something the other may change.
        DB::statement("CREATE UNIQUE INDEX strategy_opportunity_moves_one_waits ON strategy_opportunity_moves (opportunity_id) WHERE state = 'waiting'");
        // Somebody who left is taken out of the row by the database itself; nothing else of an answered step moves.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION premier_opportunity_move_is_kept() RETURNS trigger AS $$
            BEGIN
                IF OLD.state <> 'waiting' AND (to_jsonb(NEW) - 'person_id' - 'made_by' - 'decided_by') IS DISTINCT FROM (to_jsonb(OLD) - 'person_id' - 'made_by' - 'decided_by') THEN
                    RAISE EXCEPTION 'a step that was made or answered is not changed: write a new one' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER strategy_opportunity_moves_are_kept BEFORE UPDATE ON strategy_opportunity_moves
                FOR EACH ROW EXECUTE FUNCTION premier_opportunity_move_is_kept();
        SQL);

        Schema::create('strategy_opportunity_readings', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('opportunity_id');
            $table->unsignedSmallInteger('round');
            $table->unsignedBigInteger('paper_version_id');
            $table->string('measure', 40);
            $table->date('days_from');
            $table->date('days_to');
            $table->jsonb('actual');
            $table->jsonb('agreed');
            $table->jsonb('variance')->nullable();
            $table->string('state', 16);
            $table->text('note')->nullable();
            $table->unsignedBigInteger('evidence_id')->nullable();
            $table->foreignId('read_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('read_at');
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();

            $table->unique(['opportunity_id', 'round', 'measure', 'days_to']);
            $table->foreign(['opportunity_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_opportunities')->restrictOnDelete();
            $table->foreign(['paper_version_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_paper_versions')->restrictOnDelete();
            $table->foreign('evidence_id')->references('id')->on('strategy_evidence')->restrictOnDelete();
            $table->index(['legal_entity_id', 'read_at']);
            $table->index('paper_version_id');
            $table->index('evidence_id');
            $table->index('read_by');
        });

        DB::statement("ALTER TABLE strategy_opportunity_readings ADD CONSTRAINT strategy_opportunity_readings_state CHECK (state IN ('within', 'better', 'worse', 'not_known'))");

        Schema::create('strategy_opportunity_reviews', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('opportunity_id');
            $table->unsignedSmallInteger('round');
            $table->string('kind', 16);
            $table->date('on_day');
            $table->jsonb('stood');
            $table->jsonb('reasons')->default('[]');
            $table->string('chosen', 24)->nullable();
            $table->string('outcome', 16)->nullable();
            $table->text('lesson')->nullable();
            $table->string('language', 2);
            $table->jsonb('about')->default('[]');
            $table->date('next_review_on')->nullable();
            $table->foreignId('written_by')->constrained('users')->restrictOnDelete();
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();

            $table->foreign(['opportunity_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_opportunities')->restrictOnDelete();
            $table->index(['opportunity_id', 'id']);
            $table->index('legal_entity_id');
            $table->index('written_by');
        });

        DB::unprepared('CREATE TRIGGER strategy_opportunity_reviews_are_kept BEFORE UPDATE ON strategy_opportunity_reviews FOR EACH ROW EXECUTE FUNCTION premier_strategy_row_is_kept()');
    }

    public function down(): void
    {
        foreach (['strategy_opportunity_reviews', 'strategy_opportunity_readings', 'strategy_opportunity_moves', 'strategy_paper_versions', 'strategy_papers'] as $table) {
            Schema::dropIfExists($table);
        }

        DB::unprepared('DROP FUNCTION IF EXISTS premier_opportunity_move_is_kept()');
    }
};
