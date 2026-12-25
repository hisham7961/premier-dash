<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A piece of work can be given to an employee, and can be of an office. It stays the same piece of work on the same
 * board. Work of one company stays filed under that company; only work of a group is filed under its office.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', static function (Blueprint $table): void {
            $table->foreignId('workforce_office_id')->nullable()->constrained('workforce_offices')->restrictOnDelete();
            $table->unsignedBigInteger('assigned_deployment_id')->nullable();
            $table->unsignedBigInteger('completed_by_deployment_id')->nullable();
            foreach (['workforce_office_id', 'assigned_deployment_id', 'completed_by_deployment_id'] as $points) {
                $table->index($points);
            }
            $table->foreign(['assigned_deployment_id', 'workforce_office_id'])->references(['id', 'office_id'])->on('workforce_deployments')->restrictOnDelete();
            $table->foreign(['completed_by_deployment_id', 'workforce_office_id'])->references(['id', 'office_id'])->on('workforce_deployments')->restrictOnDelete();
        });

        $this->hold('tasks_origin_known', "origin IN ('person', 'schedule', 'officer', 'workforce')");
        $this->hold('tasks_scope_kind_known', "scope_kind IN ('global', 'company', 'legal_entity', 'office')");
        $this->hold('tasks_done_is_attributed', "state <> 'done' OR (completed_at IS NOT NULL AND num_nonnulls(completed_by, completed_by_deployment_id) = 1)");
        $this->hold('tasks_only_done_is_completed', "state = 'done' OR (completed_at IS NULL AND completed_by IS NULL AND completed_by_deployment_id IS NULL)");
        DB::statement("ALTER TABLE tasks
            ADD CONSTRAINT tasks_office_scope_agrees CHECK (scope_kind <> 'office' OR (workforce_office_id IS NOT NULL AND company_id IS NULL AND legal_entity_id IS NULL)),
            ADD CONSTRAINT tasks_an_employee_works_in_an_office CHECK (workforce_office_id IS NOT NULL OR num_nonnulls(assigned_deployment_id, completed_by_deployment_id) = 0),
            ADD CONSTRAINT tasks_given_to_one CHECK (num_nonnulls(assigned_to, assigned_deployment_id) <= 1),
            ADD CONSTRAINT tasks_given_to_an_employee_by_somebody CHECK (assigned_deployment_id IS NULL OR assigned_at IS NOT NULL)");
    }

    public function down(): void
    {
        // What the release before has no word for: work of a group, and work that came out of the workforce.
        DB::table('tasks')->where('scope_kind', 'office')->orWhere('kind', 'like', 'workforce.%')->delete();
        // An employee closed it on somebody's behalf. Who that was stands with whoever gave the work or wrote it down.
        DB::statement('UPDATE tasks SET completed_by = coalesce(assigned_by, created_by), completed_by_deployment_id = NULL WHERE completed_by_deployment_id IS NOT NULL AND coalesce(assigned_by, created_by) IS NOT NULL');
        DB::statement("UPDATE tasks SET state = 'open', completed_at = NULL, completed_by_deployment_id = NULL WHERE completed_by_deployment_id IS NOT NULL");
        DB::statement("UPDATE tasks SET origin = 'schedule' WHERE origin = 'workforce'");

        DB::statement('ALTER TABLE tasks DROP CONSTRAINT tasks_office_scope_agrees, DROP CONSTRAINT tasks_an_employee_works_in_an_office,
            DROP CONSTRAINT tasks_given_to_one, DROP CONSTRAINT tasks_given_to_an_employee_by_somebody');
        $this->hold('tasks_origin_known', "origin IN ('person', 'schedule', 'officer')");
        $this->hold('tasks_scope_kind_known', "scope_kind IN ('global', 'company', 'legal_entity')");
        $this->hold('tasks_done_is_attributed', "state <> 'done' OR (completed_at IS NOT NULL AND completed_by IS NOT NULL)");
        $this->hold('tasks_only_done_is_completed', "state = 'done' OR (completed_at IS NULL AND completed_by IS NULL)");
        Schema::table('tasks', static function (Blueprint $table): void {
            $table->dropForeign(['assigned_deployment_id', 'workforce_office_id']);
            $table->dropForeign(['completed_by_deployment_id', 'workforce_office_id']);
            $table->dropConstrainedForeignId('workforce_office_id');
            $table->dropColumn(['assigned_deployment_id', 'completed_by_deployment_id']);
        });
    }

    private function hold(string $name, string $that): void
    {
        DB::statement("ALTER TABLE tasks DROP CONSTRAINT {$name}");
        DB::statement("ALTER TABLE tasks ADD CONSTRAINT {$name} CHECK ({$that})");
    }
};
