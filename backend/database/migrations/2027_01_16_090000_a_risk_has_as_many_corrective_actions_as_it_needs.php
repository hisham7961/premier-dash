<?php

declare(strict_types=1);

use App\Models\Task;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Corrective actions on a risk, as tasks — V4 §21 R21.11.
 *
 * *"Record corrective actions for each risk as tasks, each with a named responsible user, and show
 * the open actions and their assignees on the risk."*
 *
 * ## Why this is not a new table
 *
 * The requirement's acceptance note asks for "a risk-action child table", and it was written when
 * nothing in the schema could assign work to anybody. `tasks` now can: a polymorphic subject, an
 * assignee with the assignment attributed to whoever made it, a state machine with declared
 * transitions, a scope derived from the subject rather than passed in, and a target date kept
 * separate from the statutory one. A second table would be a second copy of all of that, and §2 is
 * explicit that V4 adds no parallel system. So the kind is added to the engine that exists.
 *
 * ## The one thing that had to change in it
 *
 * `tasks_one_live_per_subject_and_kind` allows one live task per subject per kind, and that index
 * is load-bearing: the thing that opens obligation tasks is a nightly run, and without it a week of
 * duplicates would bury the first. A risk is the other case. *"Amend and refile the return"*, *"pay
 * the assessed penalty"* and *"change the approval step that let it through"* are three corrective
 * actions on one risk, all live at once, each with a different person responsible — and collapsing
 * them to one would make R21.11's "actions" singular, which is not what a remediation plan is.
 *
 * So the index now excludes this one kind, and the reason it is safe to exclude is that nothing
 * opens a corrective action on a schedule: a person writes each one, deliberately, and two actions
 * reading alike is a thing their author can see and this cannot. Every other kind keeps the
 * guarantee exactly as it was.
 */
return new class extends Migration
{
    private const KINDS = [
        'obligation_filing', 'obligation_evidence', 'obligation_review',
        'source_review', 'rule_review', 'registration_renewal', 'general',
        Task::RISK_CORRECTIVE_ACTION,
    ];

    public function up(): void
    {
        DB::statement('ALTER TABLE tasks DROP CONSTRAINT tasks_kind_known');
        DB::statement(sprintf(
            'ALTER TABLE tasks ADD CONSTRAINT tasks_kind_known CHECK (kind IN (%s))',
            self::quoted(self::KINDS),
        ));

        DB::statement('DROP INDEX tasks_one_live_per_subject_and_kind');
        DB::statement(sprintf(<<<'SQL'
            CREATE UNIQUE INDEX tasks_one_live_per_subject_and_kind
                ON tasks (subject_type, subject_id, kind)
             WHERE subject_type IS NOT NULL
               AND state IN ('open', 'in_progress', 'blocked')
               AND kind <> %s
        SQL, "'".Task::RISK_CORRECTIVE_ACTION."'"));

        /*
         * R21.11's own clause: *"each with a named responsible user"*. For every other kind an
         * unassigned task is a legitimate state — a nightly run opens the work before anybody has
         * decided who does it. A corrective action is the opposite: it is written by a person as
         * part of a remediation plan, and one with nobody named is a plan that says something will
         * be done by no one.
         *
         * At the schema rather than only in the engine, because the engine is one caller and the
         * column is forever. `tasks_assignment_is_attributed` already requires that an assignee
         * comes with an assigner and a date, so this one clause is enough to make all three.
         */
        DB::statement(<<<SQL
            ALTER TABLE tasks ADD CONSTRAINT tasks_a_corrective_action_names_somebody
            CHECK (kind <> '{$this->kind()}' OR assigned_to IS NOT NULL)
        SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE tasks DROP CONSTRAINT IF EXISTS tasks_a_corrective_action_names_somebody');

        // Several of them may stand under one risk, which is what the older index does not allow.
        DB::table('tasks')->where('kind', Task::RISK_CORRECTIVE_ACTION)->delete();

        DB::statement('DROP INDEX IF EXISTS tasks_one_live_per_subject_and_kind');
        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX tasks_one_live_per_subject_and_kind
                ON tasks (subject_type, subject_id, kind)
             WHERE subject_type IS NOT NULL
               AND state IN ('open', 'in_progress', 'blocked')
        SQL);

        DB::statement('ALTER TABLE tasks DROP CONSTRAINT IF EXISTS tasks_kind_known');
        DB::statement(sprintf(
            'ALTER TABLE tasks ADD CONSTRAINT tasks_kind_known CHECK (kind IN (%s))',
            self::quoted(array_values(array_filter(
                self::KINDS,
                static fn (string $kind): bool => $kind !== Task::RISK_CORRECTIVE_ACTION,
            ))),
        ));
    }

    private function kind(): string
    {
        return Task::RISK_CORRECTIVE_ACTION;
    }

    /** @param  list<string>  $values */
    private static function quoted(array $values): string
    {
        return implode(', ', array_map(static fn (string $value): string => "'".$value."'", $values));
    }
};
