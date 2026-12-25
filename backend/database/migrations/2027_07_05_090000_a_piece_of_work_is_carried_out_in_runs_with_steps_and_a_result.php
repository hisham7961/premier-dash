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
        Schema::create('workforce_runs', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->unsignedInteger('number');
            $table->string('state', 10)->default('queued');
            $table->unsignedBigInteger('deployment_id');
            $table->unsignedBigInteger('version_id')->nullable();
            $table->foreignId('on_behalf_of')->constrained('users')->restrictOnDelete();
            $table->unsignedSmallInteger('attempt')->default(0);
            $table->unsignedInteger('plan_version')->default(1);
            $table->char('input_digest', 64)->nullable();
            // The way it is done, in the version it was begun with.
            $table->string('method_key', 80)->nullable();
            $table->unsignedSmallInteger('method_version')->nullable();
            // What it asked and was told on the way, by the name of the field.
            $table->jsonb('asks')->nullable();
            $table->jsonb('said')->default('{}');
            // Whoever holds the lease writes, and nobody else. Past its moment another may take the run up.
            $table->uuid('lease')->nullable();
            $table->timestampTz('lease_until')->nullable();
            $table->timestampTz('heard_at')->nullable();
            $table->unsignedSmallInteger('taken_up')->default(0);
            $table->timestampTz('queued_at');
            $table->timestampTz('not_before')->nullable();
            $table->timestampTz('began_at')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->unsignedInteger('seconds')->default(0);
            $table->string('step', 80)->nullable();
            $table->unsignedSmallInteger('steps_done')->default(0);
            $table->unsignedSmallInteger('steps_known')->nullable();
            $table->string('stop_why', 80)->nullable();
            $table->string('outcome', 16)->nullable();
            $table->string('why', 80)->nullable();
            // What its purse had when it was closed. Null is not known, which is not nought.
            $table->decimal('cost', 18, 6)->nullable();
            $table->char('cost_currency', 3)->nullable();
            $table->unsignedInteger('tokens')->nullable();
            $table->unsignedInteger('pages')->nullable();
            $table->timestampsTz();

            $table->unique(['id', 'office_id']);
            $table->unique(['order_id', 'number']);
            $table->index(['state', 'not_before']);
            $table->index(['office_id', 'state']);
            foreach (['deployment_id', 'version_id', 'on_behalf_of'] as $points) {
                $table->index($points);
            }
            $table->foreign(['order_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_orders')->restrictOnDelete();
            $table->foreign(['deployment_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_deployments')->restrictOnDelete();
            $table->foreign(['version_id', 'deployment_id'])->references(['id', 'deployment_id'])->on('workforce_deployment_versions')->restrictOnDelete();
        });
        DB::statement("CREATE UNIQUE INDEX workforce_runs_one_alive_for_an_order ON workforce_runs (order_id) WHERE state <> 'ended'");
        DB::statement("ALTER TABLE workforce_runs
            ADD CONSTRAINT workforce_runs_state_known CHECK (state IN ('queued', 'running', 'stopping', 'ended')),
            ADD CONSTRAINT workforce_runs_outcome_known CHECK (outcome IN ('completed', 'in_review', 'needs_answer', 'needs_approval', 'retry', 'blocked', 'failed', 'cancelled', 'stopped')),
            ADD CONSTRAINT workforce_runs_ends_with_an_outcome CHECK ((state = 'ended') = (outcome IS NOT NULL) AND (state = 'ended') = (ended_at IS NOT NULL)),
            ADD CONSTRAINT workforce_runs_says_why CHECK (outcome IS NULL OR outcome = 'completed' OR why IS NOT NULL),
            ADD CONSTRAINT workforce_runs_works_under_a_lease CHECK ((state IN ('running', 'stopping')) = (lease IS NOT NULL) AND (lease IS NULL) = (lease_until IS NULL)),
            ADD CONSTRAINT workforce_runs_works_by_a_version CHECK (state NOT IN ('running', 'stopping') OR version_id IS NOT NULL),
            ADD CONSTRAINT workforce_runs_no_more_than_known CHECK (steps_known IS NULL OR steps_done <= steps_known),
            ADD CONSTRAINT workforce_runs_money_has_a_currency CHECK ((cost IS NULL) = (cost_currency IS NULL))");

        Schema::create('workforce_run_steps', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->unsignedBigInteger('run_id');
            $table->unsignedSmallInteger('position');
            $table->string('key', 80);
            $table->string('kind', 10);
            $table->jsonb('title');
            $table->string('skill_key', 80)->nullable();
            $table->unsignedSmallInteger('skill_version')->nullable();
            // Whether the rest can be told without it.
            $table->boolean('may_be_missing')->default(false);
            $table->string('state', 10)->default('waiting');
            $table->string('why', 80)->nullable();
            $table->jsonb('input')->default('{}');
            // Of everything it rests on. Another one, and it is worked out again.
            $table->char('digest', 64)->nullable();
            // What the skill gave back, as it was, and which rights its reader needs for that.
            $table->jsonb('result')->nullable();
            $table->jsonb('rests_on')->default('[]');
            $table->unsignedBigInteger('kept_from')->nullable();
            $table->unsignedSmallInteger('tries')->default(0);
            $table->timestampTz('began_at')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->decimal('cost', 18, 6)->nullable();
            $table->char('cost_currency', 3)->nullable();
            $table->unsignedInteger('tokens')->nullable();
            $table->unsignedInteger('pages')->nullable();
            $table->timestampsTz();

            $table->unique(['id', 'office_id']);
            $table->unique(['run_id', 'position']);
            $table->unique(['run_id', 'key']);
            $table->index('office_id');
            $table->index('kept_from');
            $table->foreign(['run_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_runs')->restrictOnDelete();
            $table->foreign(['kept_from', 'office_id'])->references(['id', 'office_id'])->on('workforce_run_steps')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE workforce_run_steps
            ADD CONSTRAINT workforce_run_steps_kind_known CHECK (kind IN ('ready', 'recall', 'gather', 'skill', 'words', 'result', 'check')),
            ADD CONSTRAINT workforce_run_steps_state_known CHECK (state IN ('waiting', 'running', 'done', 'kept', 'skipped', 'asks', 'refused', 'failed', 'stopped', 'unclear')),
            ADD CONSTRAINT workforce_run_steps_says_why CHECK (state NOT IN ('skipped', 'asks', 'refused', 'failed', 'stopped', 'unclear') OR why IS NOT NULL),
            ADD CONSTRAINT workforce_run_steps_a_skill_is_named CHECK ((kind = 'skill') = (skill_key IS NOT NULL)),
            ADD CONSTRAINT workforce_run_steps_done_has_a_result CHECK (kind <> 'skill' OR state NOT IN ('done', 'kept') OR result IS NOT NULL),
            ADD CONSTRAINT workforce_run_steps_kept_from_somewhere CHECK ((state = 'kept') = (kept_from IS NOT NULL)),
            ADD CONSTRAINT workforce_run_steps_money_has_a_currency CHECK ((cost IS NULL) = (cost_currency IS NULL))");

        Schema::create('workforce_deliverables', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->unsignedBigInteger('order_id');
            // Null where it was joined out of other results and no run made it.
            $table->unsignedBigInteger('run_id')->nullable()->unique();
            $table->unsignedInteger('number');
            $table->string('form', 16)->default('answer');
            $table->jsonb('content');
            $table->char('digest', 64);
            $table->string('state', 10)->default('made');
            $table->string('why', 80)->nullable();
            $table->text('note')->nullable();
            $table->unsignedInteger('plan_version');
            $table->char('input_digest', 64)->nullable();
            $table->jsonb('needs')->default('[]');
            $table->unsignedBigInteger('deployment_id')->nullable();
            $table->unsignedBigInteger('version_id')->nullable();
            // Who has to look at it: the strictest word of its skills, its risk and the gates.
            $table->string('review', 10)->default('none');
            // A number of the piece that keeps reviews. Its table comes with that piece.
            $table->unsignedBigInteger('review_id')->nullable();
            $table->jsonb('checks')->default('[]');
            $table->timestampTz('checked_at')->nullable();
            $table->string('model', 160)->nullable();
            $table->timestampTz('settled_at')->nullable();
            $table->foreignId('settled_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('settled_by_deployment_id')->nullable();
            $table->timestampsTz();

            $table->unique(['id', 'office_id']);
            $table->unique(['order_id', 'number']);
            $table->index(['office_id', 'state', 'id']);
            foreach (['deployment_id', 'version_id', 'review_id', 'settled_by_user_id', 'settled_by_deployment_id'] as $points) {
                $table->index($points);
            }
            $table->foreign(['order_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_orders')->restrictOnDelete();
            $table->foreign(['run_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_runs')->restrictOnDelete();
            $table->foreign(['deployment_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_deployments')->restrictOnDelete();
            $table->foreign(['settled_by_deployment_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_deployments')->restrictOnDelete();
            $table->foreign(['version_id', 'deployment_id'])->references(['id', 'deployment_id'])->on('workforce_deployment_versions')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE workforce_deliverables
            ADD CONSTRAINT workforce_deliverables_form_known CHECK (form IN ('answer', 'report', 'table', 'draft', 'list', 'decision_paper')),
            ADD CONSTRAINT workforce_deliverables_state_known CHECK (state IN ('made', 'in_review', 'passed', 'sent_back', 'refused', 'kept_back')),
            ADD CONSTRAINT workforce_deliverables_review_known CHECK (review IN ('none', 'checks', 'person', 'qualified')),
            ADD CONSTRAINT workforce_deliverables_says_why CHECK (state NOT IN ('sent_back', 'refused', 'kept_back') OR why IS NOT NULL),
            ADD CONSTRAINT workforce_deliverables_checked_before_it_counts CHECK (state <> 'passed' OR (checked_at IS NOT NULL AND settled_at IS NOT NULL)),
            ADD CONSTRAINT workforce_deliverables_settled_by_one CHECK (num_nonnulls(settled_by_user_id, settled_by_deployment_id) <= 1)");
        // What was handed over stays what it was. Only how it was received is written afterwards.
        DB::unprepared("CREATE OR REPLACE FUNCTION premier_workforce_result_is_kept() RETURNS trigger LANGUAGE plpgsql AS \$\$
            BEGIN
                IF TG_OP = 'DELETE' OR (OLD.content, OLD.digest, OLD.order_id, OLD.office_id, OLD.number, OLD.plan_version, OLD.needs, OLD.form) IS DISTINCT FROM (NEW.content, NEW.digest, NEW.order_id, NEW.office_id, NEW.number, NEW.plan_version, NEW.needs, NEW.form)
                    OR OLD.run_id IS DISTINCT FROM NEW.run_id THEN
                    RAISE EXCEPTION 'A result of the workforce is kept as it was handed over';
                END IF;
                RETURN NEW;
            END \$\$;
            CREATE TRIGGER workforce_deliverables_are_kept BEFORE UPDATE OR DELETE ON workforce_deliverables FOR EACH ROW EXECUTE FUNCTION premier_workforce_result_is_kept();");
    }

    public function down(): void
    {
        foreach (['workforce_deliverables', 'workforce_run_steps', 'workforce_runs'] as $table) {
            Schema::dropIfExists($table);
        }

        DB::unprepared('DROP FUNCTION IF EXISTS premier_workforce_result_is_kept()');
    }
};
