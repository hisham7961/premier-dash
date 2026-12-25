<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What stands over the work of an office beside the terms of an employee: what was stopped, what is forbidden or
 * wants a yes, and what was lent for one purpose and some days. All three are only ended, never deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workforce_holds', static function (Blueprint $table): void {
            $table->id();
            // Empty for the one hold that stands over every office.
            $table->foreignId('office_id')->nullable()->constrained('workforce_offices')->restrictOnDelete();
            $table->string('scope', 12);
            $table->string('kind', 8)->default('pause');
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('deployment_id')->nullable();
            $table->unsignedBigInteger('department_id')->nullable();
            // The number of a schedule. Its table comes with the piece that keeps schedules.
            $table->unsignedBigInteger('schedule_id')->nullable();
            $table->text('why');
            // Nobody where the platform did it by a rule.
            $table->foreignId('asked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('asked_at');
            // The numbers of the orders that were running when it was asked for.
            $table->jsonb('ran')->default('[]');
            // When nothing of it ran any more.
            $table->timestampTz('confirmed_at')->nullable();
            $table->foreignId('lifted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('lifted_at')->nullable();
            $table->text('lifted_why')->nullable();
            $table->timestampsTz();

            $table->unique(['id', 'office_id']);
            $table->index(['office_id', 'lifted_at']);
            foreach (['order_id', 'deployment_id', 'department_id', 'asked_by', 'lifted_by'] as $points) {
                $table->index($points);
            }
            $table->foreign(['order_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_orders')->restrictOnDelete();
            $table->foreign(['deployment_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_deployments')->restrictOnDelete();
            $table->foreign(['department_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_departments')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE workforce_holds
            ADD CONSTRAINT workforce_holds_scope_known CHECK (scope IN ('run', 'employee', 'department', 'schedule', 'office', 'budget', 'everything')),
            ADD CONSTRAINT workforce_holds_kind_known CHECK (kind IN ('pause', 'stop')),
            ADD CONSTRAINT workforce_holds_whose_it_is CHECK ((scope = 'everything') = (office_id IS NULL)),
            ADD CONSTRAINT workforce_holds_names_what_it_stops CHECK ((scope = 'run') = (order_id IS NOT NULL) AND (scope = 'employee') = (deployment_id IS NOT NULL)
                AND (scope = 'department') = (department_id IS NOT NULL) AND (scope = 'schedule') = (schedule_id IS NOT NULL)),
            ADD CONSTRAINT workforce_holds_says_why CHECK (btrim(why) <> ''),
            ADD CONSTRAINT workforce_holds_lifted_after CHECK (lifted_at >= asked_at AND confirmed_at >= asked_at)");
        DB::statement('CREATE UNIQUE INDEX workforce_holds_one_at_a_time ON workforce_holds
            (coalesce(office_id, 0), scope, coalesce(order_id, deployment_id, department_id, schedule_id, 0)) WHERE lifted_at IS NULL');

        Schema::create('workforce_policies', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            // One act of `Governance\Acts`, `spend`, or none where it is about data alone.
            $table->string('act', 32)->nullable();
            // From this class of data on.
            $table->string('data', 16)->nullable();
            $table->unsignedBigInteger('department_id')->nullable();
            $table->string('rule', 8);
            $table->text('because');
            $table->foreignId('set_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('set_at');
            $table->foreignId('ended_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('ended_at')->nullable();
            $table->text('ended_because')->nullable();
            $table->timestampsTz();

            $table->index(['office_id', 'ended_at']);
            foreach (['department_id', 'set_by', 'ended_by'] as $points) {
                $table->index($points);
            }
            $table->foreign(['department_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_departments')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE workforce_policies
            ADD CONSTRAINT workforce_policies_rule_known CHECK (rule IN ('forbid', 'approve')),
            ADD CONSTRAINT workforce_policies_data_known CHECK (data IN ('public', 'internal', 'confidential', 'restricted')),
            ADD CONSTRAINT workforce_policies_about_something CHECK (num_nonnulls(act, data) >= 1),
            ADD CONSTRAINT workforce_policies_money_is_forbidden_or_not CHECK (act IS DISTINCT FROM 'spend' OR (rule = 'forbid' AND data IS NULL)),
            ADD CONSTRAINT workforce_policies_says_why CHECK (btrim(because) <> ''),
            ADD CONSTRAINT workforce_policies_ended_by_somebody CHECK (num_nonnulls(ended_by, ended_at, ended_because) IN (0, 3))");
        DB::statement("CREATE UNIQUE INDEX workforce_policies_one_of_a_kind ON workforce_policies (office_id, coalesce(act, ''), coalesce(data, ''), coalesce(department_id, 0)) WHERE ended_at IS NULL");

        Schema::create('workforce_grants', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->unsignedBigInteger('deployment_id');
            // For one piece of work, or for all it does until it ends.
            $table->unsignedBigInteger('order_id')->nullable();
            $table->jsonb('permissions');
            // For these acts alone. None named means whatever its terms let it do.
            $table->jsonb('acts')->default('[]');
            $table->text('purpose');
            $table->text('because');
            $table->string('state', 12)->default('asked');
            $table->timestampTz('ends_at');
            $table->foreignId('asked_by')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('asked_by_deployment_id')->nullable();
            $table->timestampTz('asked_at');
            // Whoever gave it. It is never more than this person holds, on every day it is used.
            $table->foreignId('given_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('given_at')->nullable();
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
            $table->foreignId('ended_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('ended_at')->nullable();
            $table->text('ended_because')->nullable();
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestampsTz();

            $table->unique(['id', 'office_id']);
            $table->index(['office_id', 'state', 'ends_at']);
            $table->index(['deployment_id', 'state']);
            foreach (['order_id', 'asked_by', 'asked_by_deployment_id', 'given_by', 'approval_id', 'ended_by'] as $points) {
                $table->index($points);
            }
            $table->foreign(['deployment_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_deployments')->restrictOnDelete();
            $table->foreign(['asked_by_deployment_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_deployments')->restrictOnDelete();
            $table->foreign(['order_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_orders')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE workforce_grants
            ADD CONSTRAINT workforce_grants_state_known CHECK (state IN ('asked', 'in_force', 'refused', 'withdrawn', 'taken_back')),
            ADD CONSTRAINT workforce_grants_of_something CHECK (jsonb_typeof(permissions) = 'array' AND jsonb_array_length(permissions) > 0),
            ADD CONSTRAINT workforce_grants_says_what_for CHECK (btrim(purpose) <> '' AND btrim(because) <> ''),
            ADD CONSTRAINT workforce_grants_given_by_another CHECK (given_by <> asked_by),
            ADD CONSTRAINT workforce_grants_in_force_was_given CHECK (state NOT IN ('in_force', 'taken_back') OR (given_by IS NOT NULL AND given_at IS NOT NULL AND approval_id IS NOT NULL)),
            ADD CONSTRAINT workforce_grants_ends CHECK (ends_at > asked_at)");

        // Whatever rests already has its hold from the day it was put to rest.
        DB::statement("INSERT INTO workforce_holds (office_id, scope, kind, why, asked_by, asked_at, created_at, updated_at)
            SELECT id, 'office', CASE state WHEN 'stopped' THEN 'stop' ELSE 'pause' END, coalesce(nullif(btrim(state_reason), ''), '-'), state_by, coalesce(state_at, now()), now(), now()
            FROM workforce_offices WHERE state IN ('paused', 'stopped')");
        DB::statement("INSERT INTO workforce_holds (office_id, scope, deployment_id, why, asked_at, created_at, updated_at)
            SELECT office_id, 'employee', id, coalesce(nullif(btrim(state_reason), ''), '-'), coalesce(state_at, now()), now(), now()
            FROM workforce_deployments WHERE state = 'suspended'");
    }

    public function down(): void
    {
        foreach (['workforce_grants', 'workforce_policies', 'workforce_holds'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
