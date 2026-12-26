<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What an order was for, each time somebody gave it another direction; what was asked and answered on the way and
 * what was handed over; who looks at the result; and the views somebody keeps of an office.
 */
return new class extends Migration
{
    /** Kinds of older work that are only ever opened for somebody. An employee is somebody from here on. */
    private const NAMES_SOMEBODY = 'tasks_a_corrective_action_names_somebody';

    public function up(): void
    {
        Schema::table('workforce_orders', static function (Blueprint $table): void {
            $table->foreignId('reviewer_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('reviewer_deployment_id')->nullable();
            $table->unsignedBigInteger('department_id')->nullable();
            // The day it is promised for, in the zone it was promised in. `due_at` is where that day ends.
            $table->date('due_on')->nullable();
            $table->string('due_zone', 64)->nullable();
            // What it was given for, where a rule or an alert gave it: the same matter is not taken up twice.
            $table->string('about', 120)->nullable();
            // A question nobody answered or an approval nobody gave. It stays through a pause and a new plan.
            $table->string('awaits', 12)->nullable();
            // Its title and purpose as the search reads them.
            $table->text('found_by')->default('');
            foreach (['reviewer_user_id', 'reviewer_deployment_id', 'department_id'] as $points) {
                $table->index($points);
            }
            $table->index(['office_id', 'about']);
            $table->foreign(['reviewer_deployment_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_deployments')->restrictOnDelete();
            $table->foreign(['department_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_departments')->restrictOnDelete();
        });
        DB::statement('CREATE INDEX workforce_orders_found_by_likeness ON workforce_orders USING gin (found_by gin_trgm_ops)');
        // A person works by no version. An employee does, always.
        DB::statement('ALTER TABLE workforce_orders DROP CONSTRAINT workforce_orders_works_by_a_version');
        DB::statement("ALTER TABLE workforce_orders
            ADD CONSTRAINT workforce_orders_works_by_a_version CHECK (stage NOT IN ('running', 'stopping') OR deployment_id IS NULL OR version_id IS NOT NULL),
            ADD CONSTRAINT workforce_orders_awaits_known CHECK (awaits IN ('answer', 'approval')),
            ADD CONSTRAINT workforce_orders_goes_on_with_nothing_open CHECK (awaits IS NULL OR stage NOT IN ('queued', 'waiting', 'retry_scheduled', 'running', 'in_review', 'completed')),
            ADD CONSTRAINT workforce_orders_one_reviewer CHECK (num_nonnulls(reviewer_user_id, reviewer_deployment_id) <= 1),
            ADD CONSTRAINT workforce_orders_not_its_own_reviewer CHECK (reviewer_deployment_id <> deployment_id),
            ADD CONSTRAINT workforce_orders_a_day_in_a_zone CHECK (num_nonnulls(due_on, due_zone, due_at) IN (0, 3))");

        Schema::create('workforce_order_aims', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->unsignedInteger('number');
            $table->text('purpose');
            $table->jsonb('input')->default('{}');
            $table->jsonb('expects')->default('{}');
            $table->jsonb('sources')->default('[]');
            $table->jsonb('limits')->default('{}');
            $table->char('input_digest', 64);
            $table->date('due_on')->nullable();
            $table->text('why')->nullable();
            $table->foreignId('by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('by_deployment_id')->nullable();
            $table->timestampTz('created_at');
            $table->unique(['order_id', 'number']);
            foreach (['office_id', 'by_user_id', 'by_deployment_id'] as $points) {
                $table->index($points);
            }
            $table->foreign(['order_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_orders')->restrictOnDelete();
            $table->foreign(['by_deployment_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_deployments')->restrictOnDelete();
        });

        Schema::create('workforce_order_notes', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->string('kind', 12);
            $table->text('said');
            // What was still open when it was handed over.
            $table->text('open')->nullable();
            $table->foreignId('by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('by_deployment_id')->nullable();
            $table->timestampTz('created_at');
            $table->index(['order_id', 'id']);
            foreach (['office_id', 'by_user_id', 'by_deployment_id'] as $points) {
                $table->index($points);
            }
            $table->foreign(['order_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_orders')->restrictOnDelete();
            $table->foreign(['by_deployment_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_deployments')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE workforce_order_notes
            ADD CONSTRAINT workforce_order_notes_kind_known CHECK (kind IN ('question', 'answer', 'handover', 'reason', 'done')),
            ADD CONSTRAINT workforce_order_notes_said CHECK (btrim(said) <> ''),
            ADD CONSTRAINT workforce_order_notes_by_one CHECK (num_nonnulls(by_user_id, by_deployment_id) <= 1)");

        foreach (['workforce_order_aims', 'workforce_order_notes'] as $kept) {
            DB::unprepared("CREATE TRIGGER {$kept}_are_kept BEFORE UPDATE OR DELETE ON {$kept} FOR EACH ROW EXECUTE FUNCTION premier_workforce_row_is_kept();");
        }

        Schema::create('workforce_saved_views', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('page', 60);
            $table->jsonb('view')->default('{}');
            $table->timestampsTz();
            $table->unique(['office_id', 'user_id', 'name']);
            $table->index('user_id');
        });

        $this->someoneHasIt('num_nonnulls(assigned_to, assigned_deployment_id) = 1');
    }

    public function down(): void
    {
        // The release before asks for a person. That is whoever answers for what the employee does.
        DB::statement("UPDATE tasks SET assigned_to = its.person, assigned_by = coalesce(tasks.assigned_by, its.person), assigned_at = coalesce(tasks.assigned_at, now()), assigned_deployment_id = NULL
            FROM (SELECT t.id, coalesce((SELECT coalesce(o.responsible_user_id, o.on_behalf_of) FROM workforce_orders o WHERE o.task_id = t.id LIMIT 1), t.assigned_by, d.responsible_user_id, t.created_by) AS person
                FROM tasks t JOIN workforce_deployments d ON d.id = t.assigned_deployment_id) its
            WHERE its.id = tasks.id AND its.person IS NOT NULL AND tasks.kind NOT LIKE 'workforce.%' AND tasks.scope_kind <> 'office'");
        $this->someoneHasIt('assigned_to IS NOT NULL');

        foreach (['workforce_saved_views', 'workforce_order_notes', 'workforce_order_aims'] as $table) {
            Schema::dropIfExists($table);
        }

        DB::table('workforce_orders')->whereIn('stage', ['running', 'stopping'])->whereNull('version_id')->update(['stage' => 'queued']);
        DB::statement('ALTER TABLE workforce_orders DROP CONSTRAINT workforce_orders_works_by_a_version, DROP CONSTRAINT workforce_orders_one_reviewer, DROP CONSTRAINT workforce_orders_awaits_known, DROP CONSTRAINT workforce_orders_goes_on_with_nothing_open,
            DROP CONSTRAINT workforce_orders_not_its_own_reviewer, DROP CONSTRAINT workforce_orders_a_day_in_a_zone');
        DB::statement("ALTER TABLE workforce_orders ADD CONSTRAINT workforce_orders_works_by_a_version CHECK (stage NOT IN ('running', 'stopping') OR (deployment_id IS NOT NULL AND version_id IS NOT NULL))");
        Schema::table('workforce_orders', static function (Blueprint $table): void {
            $table->dropForeign(['reviewer_deployment_id', 'office_id']);
            $table->dropForeign(['department_id', 'office_id']);
            $table->dropConstrainedForeignId('reviewer_user_id');
            $table->dropIndex(['office_id', 'about']);
            $table->dropColumn(['reviewer_deployment_id', 'department_id', 'due_on', 'due_zone', 'about', 'awaits', 'found_by']);
        });
    }

    /** The kinds stand in the rule itself, and stay the ones they are there. */
    private function theirKinds(): string
    {
        $rule = (string) DB::selectOne('SELECT pg_get_constraintdef(oid) AS rule FROM pg_constraint WHERE conname = ?', [self::NAMES_SOMEBODY])->rule;
        preg_match_all("/'([a-z_]+)'/", $rule, $kinds);

        return "tasks.kind IN ('".implode("', '", array_unique($kinds[1]))."')";
    }

    private function someoneHasIt(string $rule): void
    {
        $kinds = str_replace('tasks.', '', $this->theirKinds());
        DB::statement('ALTER TABLE tasks DROP CONSTRAINT '.self::NAMES_SOMEBODY);
        DB::statement('ALTER TABLE tasks ADD CONSTRAINT '.self::NAMES_SOMEBODY." CHECK (NOT ({$kinds}) OR {$rule})");
    }
};
