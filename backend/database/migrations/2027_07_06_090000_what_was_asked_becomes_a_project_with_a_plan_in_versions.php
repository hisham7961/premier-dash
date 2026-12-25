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
        Schema::create('workforce_projects', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->string('title', 255);
            // In the words of whoever asked. What was understood of them stands in the plan.
            $table->text('request');
            $table->string('language', 2)->default('ar');
            $table->string('playbook_key', 80)->nullable();
            $table->string('state', 12)->default('planning');
            $table->string('why', 80)->nullable();
            $table->text('note')->nullable();
            $table->timestampTz('state_at');
            $table->string('priority', 10)->default('normal');
            $table->string('risk', 10)->default('routine');
            $table->string('decides', 10)->default('none');
            $table->date('due_on')->nullable();
            $table->text('expected_outcome')->nullable();
            $table->date('look_on')->nullable();
            $table->unsignedBigInteger('chief_id')->nullable();
            $table->foreignId('asked_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('responsible_user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('plan_id')->nullable();
            // The one piece of work all the parts stand under. What comes out of it is the joined result.
            $table->unsignedBigInteger('whole_id')->nullable();
            $table->unsignedBigInteger('result_id')->nullable();
            $table->string('verdict', 10)->nullable();
            $table->text('verdict_note')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at')->nullable();
            // Where the decision went on: a question on the board, a request at the gate, work. Kept there and named here.
            $table->jsonb('led_to')->default('[]');
            $table->string('outcome', 12)->nullable();
            $table->text('outcome_note')->nullable();
            $table->foreignId('outcome_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('outcome_at')->nullable();
            $table->string('came_from', 40)->nullable();
            $table->unsignedBigInteger('came_from_id')->nullable();
            $table->char('dedupe_key', 64)->nullable();
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestampsTz();

            $table->unique(['id', 'office_id']);
            $table->unique(['office_id', 'dedupe_key']);
            $table->index(['office_id', 'state', 'id']);
            foreach (['chief_id', 'asked_by', 'responsible_user_id', 'plan_id', 'whole_id', 'result_id', 'decided_by', 'outcome_by'] as $points) {
                $table->index($points);
            }
            $table->foreign(['chief_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_deployments')->restrictOnDelete();
            $table->foreign(['whole_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_orders')->restrictOnDelete();
            $table->foreign(['result_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_deliverables')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE workforce_projects
            ADD CONSTRAINT workforce_projects_state_known CHECK (state IN ('planning', 'proposed', 'running', 'stuck', 'to_decide', 'completed', 'refused', 'cancelled')),
            ADD CONSTRAINT workforce_projects_decides_known CHECK (decides IN ('none', 'person', 'strategic', 'legal')),
            ADD CONSTRAINT workforce_projects_says_why CHECK (state NOT IN ('stuck', 'refused', 'cancelled') OR why IS NOT NULL),
            ADD CONSTRAINT workforce_projects_works_on_its_whole CHECK (state NOT IN ('running', 'stuck', 'to_decide', 'completed') OR whole_id IS NOT NULL),
            ADD CONSTRAINT workforce_projects_ends_with_a_result CHECK (state NOT IN ('to_decide', 'completed') OR result_id IS NOT NULL),
            ADD CONSTRAINT workforce_projects_verdict_known CHECK (verdict IS NULL OR (verdict IN ('accepted', 'refused') AND decided_at IS NOT NULL)),
            ADD CONSTRAINT workforce_projects_outcome_known CHECK (outcome IS NULL OR (outcome IN ('came_true', 'partly', 'did_not', 'cannot_say') AND outcome_by IS NOT NULL AND outcome_at IS NOT NULL))");

        Schema::create('workforce_plans', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->unsignedBigInteger('project_id');
            $table->unsignedInteger('number');
            $table->string('state', 10)->default('asks');
            $table->string('made_by', 10)->default('rules');
            $table->string('model', 160)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            // Why there is another one, in the words of whoever wanted it.
            $table->text('because')->nullable();
            // What was understood, the steps with who does each, what is asked, what stands in the way, what it will not do.
            $table->jsonb('content');
            $table->char('digest', 64);
            $table->string('accepted_as', 10)->nullable();
            $table->foreignId('accepted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('accepted_at')->nullable();
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
            $table->timestampsTz();

            $table->unique(['id', 'office_id']);
            $table->unique(['id', 'project_id']);
            $table->unique(['project_id', 'number']);
            foreach (['office_id', 'user_id', 'accepted_by', 'approval_id'] as $points) {
                $table->index($points);
            }
            $table->foreign(['project_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_projects')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE workforce_plans
            ADD CONSTRAINT workforce_plans_state_known CHECK (state IN ('asks', 'proposed', 'accepted', 'replaced', 'refused')),
            ADD CONSTRAINT workforce_plans_made_by_known CHECK (made_by IN ('playbook', 'rules', 'model', 'person')),
            ADD CONSTRAINT workforce_plans_accepted_by_somebody CHECK (state <> 'accepted' OR (accepted_at IS NOT NULL AND accepted_as IN ('person', 'policy', 'approval') AND (accepted_as = 'policy' OR accepted_by IS NOT NULL)))");
        DB::statement('ALTER TABLE workforce_projects ADD CONSTRAINT workforce_projects_plan_is_its_own FOREIGN KEY (plan_id, id) REFERENCES workforce_plans (id, project_id) DEFERRABLE INITIALLY DEFERRED');
        DB::unprepared("CREATE OR REPLACE FUNCTION premier_workforce_plan_is_kept() RETURNS trigger LANGUAGE plpgsql AS \$\$
            BEGIN
                IF TG_OP = 'DELETE' OR (OLD.content, OLD.digest, OLD.project_id, OLD.office_id, OLD.number) IS DISTINCT FROM (NEW.content, NEW.digest, NEW.project_id, NEW.office_id, NEW.number) THEN
                    RAISE EXCEPTION 'A version of a plan is kept as it was made';
                END IF;
                RETURN NEW;
            END \$\$;
            CREATE TRIGGER workforce_plans_are_kept BEFORE UPDATE OR DELETE ON workforce_plans FOR EACH ROW EXECUTE FUNCTION premier_workforce_plan_is_kept();");

        Schema::create('workforce_plan_steps', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('plan_id');
            $table->string('key', 60);
            // Of what it is, who has it and what it rests on. The same in the next version, and its work is kept.
            $table->char('digest', 64);
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedInteger('kept_from')->nullable();
            // The rest goes on without it, and the result says so.
            $table->string('left_out', 80)->nullable();
            $table->timestampTz('left_out_at')->nullable();
            $table->foreignId('left_out_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampsTz();

            $table->unique(['plan_id', 'key']);
            $table->unique(['plan_id', 'order_id']);
            foreach (['office_id', 'project_id', 'order_id', 'left_out_by'] as $points) {
                $table->index($points);
            }
            $table->foreign(['plan_id', 'project_id'])->references(['id', 'project_id'])->on('workforce_plans')->restrictOnDelete();
            $table->foreign(['project_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_projects')->restrictOnDelete();
            $table->foreign(['order_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_orders')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE workforce_plan_steps ADD CONSTRAINT workforce_plan_steps_left_out_at_a_time CHECK ((left_out IS NULL) = (left_out_at IS NULL))');

        // No project stood anywhere before this table did, so a number that is there names nothing.
        DB::table('workforce_orders')->whereNotNull('project_id')->update(['project_id' => null]);
        DB::statement('ALTER TABLE workforce_orders ADD CONSTRAINT workforce_orders_project_is_of_the_office FOREIGN KEY (project_id, office_id) REFERENCES workforce_projects (id, office_id)');

        // What it goes on without is still named beside it, and holds it up no longer.
        DB::statement('ALTER TABLE workforce_order_needs DROP CONSTRAINT IF EXISTS workforce_order_needs_kind_known');
        DB::statement("ALTER TABLE workforce_order_needs ADD CONSTRAINT workforce_order_needs_kind_known CHECK (kind IN ('finished', 'result', 'without'))");
    }

    public function down(): void
    {
        DB::table('workforce_order_needs')->where('kind', 'without')->delete();
        DB::statement('ALTER TABLE workforce_order_needs DROP CONSTRAINT IF EXISTS workforce_order_needs_kind_known');
        DB::statement("ALTER TABLE workforce_order_needs ADD CONSTRAINT workforce_order_needs_kind_known CHECK (kind IN ('finished', 'result'))");

        DB::statement('ALTER TABLE workforce_orders DROP CONSTRAINT IF EXISTS workforce_orders_project_is_of_the_office');

        DB::statement('ALTER TABLE workforce_projects DROP CONSTRAINT IF EXISTS workforce_projects_plan_is_its_own');

        foreach (['workforce_plan_steps', 'workforce_plans', 'workforce_projects'] as $table) {
            Schema::dropIfExists($table);
        }

        DB::unprepared('DROP FUNCTION IF EXISTS premier_workforce_plan_is_kept()');
    }
};
