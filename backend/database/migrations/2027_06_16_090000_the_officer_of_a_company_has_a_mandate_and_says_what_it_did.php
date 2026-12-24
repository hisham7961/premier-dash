<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What the strategy officer of a company may do by itself, and what it did.
 *
 * A mandate that was approved is never changed, a new one takes its place. A run is one day of the company, and
 * its steps say what was done, what was not and why.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('strategy_companies', static function (Blueprint $table): void {
            // A pause may end by itself. What was stopped begins again only with a mandate that is approved anew.
            $table->timestampTz('paused_until')->nullable();
            $table->boolean('is_stopped')->default(false);
        });
        DB::statement('ALTER TABLE strategy_companies ADD CONSTRAINT strategy_companies_stopped_is_paused CHECK (NOT is_stopped OR (is_paused AND paused_until IS NULL))');

        Schema::create('strategy_officer_mandates', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('state', 16)->default('proposed');
            $table->jsonb('terms');
            $table->text('because');
            $table->date('until')->nullable();
            $table->foreignId('responsible_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('proposed_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('ended_at')->nullable();
            $table->foreignId('ended_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampsTz();

            $table->unique(['legal_entity_id', 'version']);
            $table->unique(['id', 'legal_entity_id']);
            foreach (['responsible_id', 'proposed_by', 'approval_id', 'decided_by', 'ended_by'] as $of) {
                $table->index($of);
            }
        });
        DB::statement("ALTER TABLE strategy_officer_mandates ADD CONSTRAINT strategy_officer_mandates_state CHECK (state IN ('proposed', 'in_force', 'refused', 'withdrawn', 'replaced', 'laid_down'))");
        DB::statement("ALTER TABLE strategy_officer_mandates ADD CONSTRAINT strategy_officer_mandates_approved CHECK (state NOT IN ('in_force', 'replaced', 'laid_down') OR (approval_id IS NOT NULL AND decided_at IS NOT NULL))");
        DB::statement("CREATE UNIQUE INDEX strategy_officer_mandates_one_in_force ON strategy_officer_mandates (legal_entity_id) WHERE state = 'in_force'");
        DB::statement("CREATE UNIQUE INDEX strategy_officer_mandates_one_proposed ON strategy_officer_mandates (legal_entity_id) WHERE state = 'proposed'");
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION premier_strategy_mandate_is_kept() RETURNS trigger AS $$
            BEGIN
                IF (OLD.legal_entity_id, OLD.version, OLD.terms, OLD.because, OLD.until, OLD.responsible_id, OLD.proposed_by)
                    IS DISTINCT FROM (NEW.legal_entity_id, NEW.version, NEW.terms, NEW.because, NEW.until, NEW.responsible_id, NEW.proposed_by) THEN
                    RAISE EXCEPTION 'What a mandate says is never changed, a new one takes its place.';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER strategy_officer_mandates_are_kept BEFORE UPDATE ON strategy_officer_mandates FOR EACH ROW EXECUTE FUNCTION premier_strategy_mandate_is_kept();
        SQL);

        Schema::create('strategy_officer_runs', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('mandate_id')->nullable();
            $table->date('on_day');
            $table->string('state', 16)->default('open');
            $table->timestampTz('ended_at')->nullable();
            $table->foreignId('stopped_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampsTz();

            $table->unique(['legal_entity_id', 'on_day']);
            $table->unique(['id', 'legal_entity_id']);
            $table->foreign(['mandate_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_officer_mandates')->restrictOnDelete();
            $table->index('mandate_id');
            $table->index('stopped_by');
        });
        DB::statement("ALTER TABLE strategy_officer_runs ADD CONSTRAINT strategy_officer_runs_state CHECK (state IN ('open', 'ended', 'stopped') AND (state = 'open') = (ended_at IS NULL))");
        DB::statement("CREATE UNIQUE INDEX strategy_officer_runs_one_open ON strategy_officer_runs (legal_entity_id) WHERE state = 'open'");

        Schema::create('strategy_officer_steps', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('run_id');
            $table->string('part', 64);
            $table->string('slot', 96);
            $table->string('duty', 32);
            $table->string('queue', 16);
            $table->string('state', 24);
            $table->string('why', 96)->nullable();
            $table->date('due_on');
            $table->unsignedSmallInteger('weight');
            $table->unsignedSmallInteger('takes')->default(0);
            $table->jsonb('did')->default('[]');
            $table->jsonb('could_not')->default('[]');
            $table->jsonb('counts')->default('{}');
            $table->jsonb('needs')->default('[]');
            $table->timestampTz('begun_at')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->foreignId('answered_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('answered_at')->nullable();
            $table->timestampsTz();

            $table->unique(['legal_entity_id', 'part', 'slot']);
            $table->foreign(['run_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_officer_runs')->restrictOnDelete();
            $table->index(['run_id', 'state']);
            $table->index('answered_by');
        });
        DB::statement("ALTER TABLE strategy_officer_steps ADD CONSTRAINT strategy_officer_steps_state CHECK (state IN ('waiting', 'waits_for_a_yes', 'at_work', 'done', 'nothing', 'partly', 'refused', 'failed', 'left_out'))");
        // One company is worked for by one worker at a time, whatever the queue holds.
        DB::statement("CREATE UNIQUE INDEX strategy_officer_steps_one_at_work ON strategy_officer_steps (legal_entity_id) WHERE state = 'at_work'");
    }

    public function down(): void
    {
        Schema::dropIfExists('strategy_officer_steps');
        Schema::dropIfExists('strategy_officer_runs');
        Schema::dropIfExists('strategy_officer_mandates');
        DB::unprepared('DROP FUNCTION IF EXISTS premier_strategy_mandate_is_kept()');
        DB::statement('ALTER TABLE strategy_companies DROP CONSTRAINT IF EXISTS strategy_companies_stopped_is_paused');
        Schema::table('strategy_companies', static fn (Blueprint $table) => $table->dropColumn(['paused_until', 'is_stopped']));
    }
};
