<?php

declare(strict_types=1);

use App\Models\Task;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a closing asks somebody of the business for is work on their list, and what an adviser from
 * outside asks for can say which closing it is for.
 *
 * Whoever was asked is on the work and not on the entry as well, so that handing the work on changes
 * one thing. A request names its closing by number and is not deleted with it: it is between the
 * business and its adviser, and the closing only waits for it. Who said that it waits is kept beside
 * it, because a tie the adviser made is not one the business takes back.
 */
return new class extends Migration
{
    private const ADDED = [Task::CLOSING_INFORMATION];

    public function up(): void
    {
        $this->tasks(Task::KINDS, Task::PLURAL_KINDS, Task::MUST_BE_ASSIGNED);

        Schema::table('legal_advice_requests', function (Blueprint $table): void {
            $table->foreignId('closing_period_id')->nullable()->constrained('legal_closing_periods')->nullOnDelete();
            $table->foreignId('closing_tied_by')->nullable()->constrained('users')->nullOnDelete();
            $table->index(['closing_period_id', 'state']);
        });
    }

    public function down(): void
    {
        Schema::table('legal_advice_requests', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('closing_tied_by');
            $table->dropConstrainedForeignId('closing_period_id');
        });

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
