<?php

declare(strict_types=1);

use App\Models\Task;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Reviewing a compliance requirement or record is a task like any other.
 *
 * One more word in the closed list of kinds, so a review has an owner and a target on the task
 * board that already exists instead of a second list of work beside it.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->allow(Task::KINDS);
    }

    public function down(): void
    {
        DB::table('tasks')->where('kind', Task::COMPLIANCE_REVIEW)->delete();
        $this->allow(array_values(array_diff(Task::KINDS, [Task::COMPLIANCE_REVIEW])));
    }

    /** @param  list<string>  $kinds */
    private function allow(array $kinds): void
    {
        DB::statement('ALTER TABLE tasks DROP CONSTRAINT IF EXISTS tasks_kind_known');
        DB::statement('ALTER TABLE tasks ADD CONSTRAINT tasks_kind_known CHECK (kind IN ('
            .implode(', ', array_map(static fn (string $kind): string => "'".$kind."'", $kinds)).'))');
    }
};
