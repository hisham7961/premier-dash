<?php

declare(strict_types=1);

use App\Models\Task;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * What a report of harm asks to be done, and what a product's papers ask for in one market.
 *
 * Only a recall could have work on it before. Each may have as many things to do as it needs, and each
 * of them names who does it.
 */
return new class extends Migration
{
    private const ADDED = [Task::REPORT_ACTION, Task::PRODUCT_FILE_ACTION];

    public function up(): void
    {
        $this->tasks(Task::KINDS, Task::PLURAL_KINDS, Task::MUST_BE_ASSIGNED);
    }

    public function down(): void
    {
        DB::table('tasks')->whereIn('kind', self::ADDED)->delete();

        $without = static fn (array $kinds): array => array_values(array_diff($kinds, self::ADDED));
        $this->tasks($without(Task::KINDS), $without(Task::PLURAL_KINDS), $without(Task::MUST_BE_ASSIGNED));
    }

    /**
     * Read from the model and not listed, so that whichever migration on this table runs last says the
     * same thing.
     *
     * @param  list<string>  $kinds
     * @param  list<string>  $plural
     * @param  list<string>  $assigned
     */
    private function tasks(array $kinds, array $plural, array $assigned): void
    {
        $quoted = static fn (array $values): string => implode(', ', array_map(static fn (string $value): string => "'{$value}'", $values));

        DB::statement('ALTER TABLE tasks DROP CONSTRAINT IF EXISTS tasks_kind_known');
        DB::statement("ALTER TABLE tasks ADD CONSTRAINT tasks_kind_known CHECK (kind IN ({$quoted($kinds)}))");

        DB::statement('ALTER TABLE tasks DROP CONSTRAINT IF EXISTS tasks_a_corrective_action_names_somebody');
        DB::statement("ALTER TABLE tasks ADD CONSTRAINT tasks_a_corrective_action_names_somebody
            CHECK (kind NOT IN ({$quoted($assigned)}) OR assigned_to IS NOT NULL)");

        DB::statement('DROP INDEX IF EXISTS tasks_one_live_per_subject_and_kind');
        DB::statement("CREATE UNIQUE INDEX tasks_one_live_per_subject_and_kind
            ON tasks (subject_type, subject_id, kind)
            WHERE subject_type IS NOT NULL
              AND state IN ('open', 'in_progress', 'blocked')
              AND kind NOT IN ({$quoted($plural)})");
    }
};
