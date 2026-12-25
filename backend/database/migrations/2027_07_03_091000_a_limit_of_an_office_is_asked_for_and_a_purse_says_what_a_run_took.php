<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How much an office, a department, a role, an employee or a project may spend, version after version; what one run
 * may take and took; how a group divides what it spent; and results that need not be paid for twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workforce_budgets', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('scope', 12);
            $table->unsignedBigInteger('department_id')->nullable();
            $table->unsignedBigInteger('deployment_id')->nullable();
            // Its table comes with the piece that keeps projects.
            $table->unsignedBigInteger('project_id')->nullable();
            // The template an employee was made of: whoever does that work here, now or later.
            $table->string('role', 80)->nullable();
            // One provider alone, or all of them.
            $table->string('provider', 48)->nullable();
            $table->char('currency', 3);
            $table->decimal('month_money', 20, 6);
            $table->decimal('day_money', 20, 6)->nullable();
            $table->decimal('run_money', 20, 6)->nullable();
            // What providers charge in, at the rate of the day it was asked for.
            $table->decimal('month_usd', 12, 6);
            $table->decimal('day_usd', 12, 6)->nullable();
            $table->decimal('run_usd', 12, 6)->nullable();
            $table->date('rate_on')->nullable();
            // Units by window: {"tokens": {"month": 1}, "calls": {"day": 1}, "pages": {"run": 1}, "seconds": {"run": 1}, "at_once": 1}
            $table->jsonb('limits')->default('{}');
            $table->jsonb('paid_sources')->default('[]');
            $table->string('when_near', 12)->default('go_on');
            $table->date('until')->nullable();
            $table->string('because', 1000)->nullable();
            $table->string('state', 12)->default('waiting');
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
            $table->foreignId('asked_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->foreignId('ended_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('ended_at')->nullable();
            $table->timestampsTz();

            $table->unique(['id', 'office_id']);
            $table->index(['office_id', 'state']);
            foreach (['department_id', 'deployment_id', 'project_id', 'approval_id', 'asked_by', 'decided_by', 'ended_by'] as $points) {
                $table->index($points);
            }
            $table->foreign(['department_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_departments')->restrictOnDelete();
            $table->foreign(['deployment_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_deployments')->restrictOnDelete();
        });

        DB::statement(<<<'SQL'
            alter table workforce_budgets
                add constraint workforce_budgets_scope_known check (scope in ('office', 'department', 'role', 'deployment', 'project')),
                add constraint workforce_budgets_names_what_it_is_for check (
                    num_nonnulls(department_id, role, deployment_id, project_id) = (case when scope = 'office' then 0 else 1 end)
                    and (scope <> 'department' or department_id is not null) and (scope <> 'role' or role is not null)
                    and (scope <> 'deployment' or deployment_id is not null) and (scope <> 'project' or project_id is not null)),
                add constraint workforce_budgets_state_known check (state in ('waiting', 'in_force', 'refused', 'withdrawn', 'replaced', 'ended')),
                add constraint workforce_budgets_when_near_known check (when_near in ('go_on', 'urgent_only')),
                add constraint workforce_budgets_holds_by_a_yes check (state not in ('in_force', 'replaced', 'ended') or (approval_id is not null and decided_by is not null and decided_at is not null)),
                add constraint workforce_budgets_not_below_nothing check (month_money >= 0 and coalesce(day_money, 0) >= 0 and coalesce(run_money, 0) >= 0 and month_usd >= 0 and coalesce(day_usd, 0) >= 0 and coalesce(run_usd, 0) >= 0)
            SQL);
        // One holds and one waits for the same thing, whoever asks at the same moment.
        foreach (['in_force', 'waiting'] as $state) {
            DB::statement("create unique index workforce_budgets_one_{$state} on workforce_budgets (office_id, scope, coalesce(department_id, 0), coalesce(deployment_id, 0), coalesce(project_id, 0), coalesce(role, ''), coalesce(provider, '')) where state = '{$state}'");
        }

        Schema::create('workforce_purses', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            // Its table comes with the piece that carries work out. A run that is taken up again keeps its purse.
            $table->unsignedBigInteger('run_id')->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('deployment_id')->nullable();
            $table->unsignedBigInteger('department_id')->nullable();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->string('role', 80)->nullable();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            // What it may take, as it stood when it was opened. Null in a field: no limit was set.
            $table->jsonb('most')->default('{}');
            $table->unsignedInteger('pages')->default(0);
            $table->unsignedInteger('searches')->default(0);
            // Of the times it was open before; the one under way is counted from `opened_at`.
            $table->unsignedInteger('seconds')->default(0);
            $table->unsignedSmallInteger('opened_times')->default(1);
            $table->timestampTz('opened_at');
            $table->timestampTz('heard_at');
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();

            $table->unique(['id', 'office_id']);
            $table->index(['office_id', 'opened_at']);
            foreach (['order_id', 'deployment_id', 'department_id', 'project_id', 'user_id'] as $points) {
                $table->index($points);
            }
            $table->foreign(['order_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_orders')->restrictOnDelete();
            $table->foreign(['deployment_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_deployments')->restrictOnDelete();
            $table->foreign(['department_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_departments')->restrictOnDelete();
        });
        DB::statement('create unique index workforce_purses_one_for_a_run on workforce_purses (office_id, run_id) where run_id is not null');

        Schema::create('workforce_cost_shares', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('how', 12);
            // Parts by the number of the company: {"12": 3, "15": 1}
            $table->jsonb('parts')->default('{}');
            $table->date('from_on');
            $table->string('because', 1000);
            $table->foreignId('decided_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at');

            $table->unique(['office_id', 'version']);
            $table->index('decided_by');
        });
        DB::statement("alter table workforce_cost_shares add constraint workforce_cost_shares_how_known check (how in ('undivided', 'equal', 'by_parts')), add constraint workforce_cost_shares_parts_where_they_count check ((how = 'by_parts') = (parts <> '{}'::jsonb)), add constraint workforce_cost_shares_say_why check (btrim(because) <> '')");

        Schema::create('workforce_kept_results', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->string('skill_key', 80);
            $table->unsignedInteger('skill_version');
            // Of the input, whose rights it was worked out with and what the figures stood on.
            $table->char('digest', 64);
            $table->jsonb('result');
            // What whoever is given it has to hold, asked each time.
            $table->jsonb('rests_on')->default('[]');
            $table->unsignedInteger('used_again')->default(0);
            $table->timestampTz('made_at');
            $table->timestampTz('good_until');
            $table->timestampsTz();

            $table->unique(['office_id', 'skill_key', 'skill_version', 'digest']);
            $table->index('good_until');
        });
    }

    public function down(): void
    {
        foreach (['workforce_kept_results', 'workforce_cost_shares', 'workforce_purses', 'workforce_budgets'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
