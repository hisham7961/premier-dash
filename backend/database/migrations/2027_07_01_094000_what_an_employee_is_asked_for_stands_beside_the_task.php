<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What only the workforce needs to know of a piece of work, one row for one task: for whom it is done, why, under
 * which limits, how far it has come and what has to be finished before it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workforce_orders', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            // One task has one order. Not a foreign key: while an older release runs, work it cannot open waits in
            // `tasks_set_aside`, and comes back from there with the number it had.
            $table->unsignedBigInteger('task_id')->unique();
            // The number of a project. Its table comes with the piece that keeps projects, and so does the key.
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->unsignedSmallInteger('depth')->default(0);
            $table->string('kind', 16);
            $table->foreignId('asked_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('asked_by_deployment_id')->nullable();
            // The person whose rights are asked at every step. There is no work on nobody's behalf.
            $table->foreignId('on_behalf_of')->constrained('users')->restrictOnDelete();
            $table->foreignId('responsible_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('deployment_id')->nullable();
            // The version it was begun with. Today's restrictions hold beside it.
            $table->unsignedBigInteger('version_id')->nullable();
            $table->text('purpose');
            $table->string('skill_key', 80)->nullable();
            $table->string('playbook_key', 80)->nullable();
            $table->jsonb('input')->default('{}');
            $table->jsonb('expects')->default('{}');
            $table->string('priority', 8)->default('normal');
            $table->timestampTz('due_at')->nullable();
            $table->string('risk', 12)->default('routine');
            $table->string('stage', 16)->default('requested');
            $table->string('stage_reason', 80)->nullable();
            $table->text('stage_note')->nullable();
            $table->timestampTz('stage_at')->nullable();
            // The plan is written anew when somebody gives another direction.
            $table->unsignedInteger('plan_version')->default(1);
            $table->char('input_digest', 64)->nullable();
            $table->jsonb('sources')->default('[]');
            $table->jsonb('limits')->default('{}');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestampTz('retry_at')->nullable();
            $table->text('expected_outcome')->nullable();
            $table->date('look_on')->nullable();
            $table->jsonb('needs')->default('[]');
            $table->string('dedupe_key', 190)->nullable();
            // Which schedule or which thing that was heard it came from.
            $table->string('came_from', 12)->nullable();
            $table->unsignedBigInteger('came_from_id')->nullable();
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestampsTz();

            $table->unique(['id', 'office_id']);
            $table->unique(['office_id', 'dedupe_key']);
            $table->index(['office_id', 'stage', 'due_at']);
            $table->index(['deployment_id', 'stage']);
            foreach (['project_id', 'parent_id', 'asked_by_user_id', 'asked_by_deployment_id', 'on_behalf_of', 'responsible_user_id', 'version_id'] as $points) {
                $table->index($points);
            }
            $table->foreign(['parent_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_orders')->restrictOnDelete();
            $table->foreign(['asked_by_deployment_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_deployments')->restrictOnDelete();
            $table->foreign(['deployment_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_deployments')->restrictOnDelete();
            $table->foreign(['version_id', 'deployment_id'])->references(['id', 'deployment_id'])->on('workforce_deployment_versions')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE workforce_orders
            ADD CONSTRAINT workforce_orders_kind_known CHECK (kind IN ('direct', 'delegated', 'collaborative', 'scheduled', 'event', 'review', 'approval', 'self_initiated', 'follow_up')),
            ADD CONSTRAINT workforce_orders_stage_known CHECK (stage IN ('requested', 'draft', 'planned', 'queued', 'waiting', 'retry_scheduled', 'reopened', 'running', 'in_review', 'stopping',
                'needs_answer', 'needs_approval', 'blocked', 'paused', 'failed', 'completed', 'closed', 'cancelled')),
            ADD CONSTRAINT workforce_orders_priority_known CHECK (priority IN ('low', 'normal', 'high', 'urgent')),
            ADD CONSTRAINT workforce_orders_risk_known CHECK (risk IN ('routine', 'moderate', 'sensitive')),
            ADD CONSTRAINT workforce_orders_asked_by_one CHECK (num_nonnulls(asked_by_user_id, asked_by_deployment_id) <= 1),
            ADD CONSTRAINT workforce_orders_somebody_or_something_asked CHECK (kind IN ('scheduled', 'event') OR num_nonnulls(asked_by_user_id, asked_by_deployment_id) = 1),
            ADD CONSTRAINT workforce_orders_an_employee_asks_within_something CHECK (asked_by_deployment_id IS NULL OR parent_id IS NOT NULL OR came_from_id IS NOT NULL),
            ADD CONSTRAINT workforce_orders_origin_is_whole CHECK (came_from IN ('schedule', 'heard') AND came_from_id IS NOT NULL OR (came_from IS NULL AND came_from_id IS NULL)),
            ADD CONSTRAINT workforce_orders_depth_from_its_parent CHECK ((parent_id IS NULL) = (depth = 0)),
            ADD CONSTRAINT workforce_orders_not_under_itself CHECK (parent_id <> id),
            ADD CONSTRAINT workforce_orders_purpose_is_said CHECK (btrim(purpose) <> ''),
            ADD CONSTRAINT workforce_orders_works_by_a_version CHECK (stage NOT IN ('running', 'stopping') OR (deployment_id IS NOT NULL AND version_id IS NOT NULL)),
            ADD CONSTRAINT workforce_orders_a_halt_says_why CHECK (stage NOT IN ('needs_answer', 'needs_approval', 'blocked', 'paused', 'failed', 'cancelled', 'retry_scheduled') OR stage_reason IS NOT NULL),
            ADD CONSTRAINT workforce_orders_again_at_a_moment CHECK (stage <> 'retry_scheduled' OR retry_at IS NOT NULL)");

        Schema::create('workforce_order_needs', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('needs_order_id');
            $table->string('kind', 12)->default('finished');
            $table->timestampsTz();
            $table->unique(['order_id', 'needs_order_id']);
            $table->index('office_id');
            $table->index('needs_order_id');
            $table->foreign(['order_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_orders')->restrictOnDelete();
            $table->foreign(['needs_order_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_orders')->restrictOnDelete();
        });
        // `finished`: it begins after the other is done. `result`: it is besides given what the other made.
        DB::statement("ALTER TABLE workforce_order_needs
            ADD CONSTRAINT workforce_order_needs_kind_known CHECK (kind IN ('finished', 'result')),
            ADD CONSTRAINT workforce_order_needs_not_itself CHECK (order_id <> needs_order_id)");
    }

    public function down(): void
    {
        Schema::dropIfExists('workforce_order_needs');
        Schema::dropIfExists('workforce_orders');
    }
};
