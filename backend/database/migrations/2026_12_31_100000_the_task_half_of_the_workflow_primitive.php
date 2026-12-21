<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The other half of §7's workflow primitive: who is doing something about it, and how far they got.
 *
 * `approvals` records that somebody decided. This records that somebody is *working*. M1 built the
 * first and deliberately left the second until it had a caller, which §9's obligations now are.
 *
 * ## Shaped like `approvals`, because it is the same primitive
 *
 * Polymorphic subject, `scope_kind` with the three nullable scope columns behind CHECK constraints,
 * and a scope class that branches on the kind rather than coalescing a null. §9's obligations are the
 * only caller today and every task M3b creates is legal-entity scoped, but a filing, a document or a
 * correspondence thread in V5 hangs a task off itself without a second table — which the mandate's
 * "no duplicate systems" requires and a `legal_obligation_tasks` table would have prevented.
 *
 * ## There is no `due_on` here, and that is the point
 *
 * A statutory deadline belongs to the obligation, which derives it from a reviewed `due_date` rule
 * and records the rule version it came from. Copying that date onto a task creates two dates that
 * can disagree — and when an authority moves a deadline, the nightly run re-dates the obligation
 * while the task keeps the old date. Somebody then files late against a screen that says they are
 * early. No column, no drift: the statutory date is read through the subject, every time.
 *
 * What a task may carry is `target_on`: the team's own internal target, which is a different thing
 * and is named as one. A draft wanted a week before the filing is a real working date; it is not a
 * deadline and nothing presents it as one. Where it falls after the subject's statutory date, that
 * is a planning error worth showing rather than a constraint to enforce here — the database cannot
 * see the subject's date, and a trigger that joined to find it would make every task write depend on
 * the shape of every possible subject table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tasks', function (Blueprint $table): void {
            $table->id();

            // What kind of work this is. A closed vocabulary in `Task::KINDS`, checked below, because
            // free text here is how "file the return" and "filing" become two kinds nothing can group.
            $table->string('kind', 48);

            // What the work is about. Polymorphic like `approvals`, so V5's filings and documents
            // need no second table.
            $table->string('subject_type', 96)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();

            // Who it affects, and under whose law. Mirrors `approvals` exactly, including the
            // delete rules and the reasons for them.
            $table->string('scope_kind', 16);
            $table->foreignId('company_id')->nullable()->constrained('companies')->cascadeOnDelete();
            $table->foreignId('legal_entity_id')->nullable()->constrained('legal_entities')->cascadeOnDelete();
            $table->foreignId('jurisdiction_id')->nullable()->constrained('jurisdictions')->nullOnDelete();

            $table->string('title', 255);
            $table->text('detail')->nullable();

            // Assignment. `nullOnDelete` rather than a cascade: a task whose assignee left is still a
            // task, and deleting the work because an employee did would lose the record of what was
            // owed. The same argument `approvals` makes about its actor keys.
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('assigned_at')->nullable();

            $table->string('state', 16)->default('open');

            // The team's own target, never a statutory deadline. See the class docblock.
            $table->date('target_on')->nullable();

            // Why it is not moving. Required by CHECK while the state is `blocked`, for the same
            // reason a closed obligation must state its reason: "blocked" with no cause is a status
            // that reads as progress.
            $table->text('blocked_reason')->nullable();

            $table->unsignedTinyInteger('progress_percent')->nullable();
            $table->text('progress_note')->nullable();

            $table->timestampTz('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['subject_type', 'subject_id'], 'tasks_by_subject');
            $table->index(['state', 'target_on'], 'tasks_by_state');
            $table->index(['assigned_to', 'state'], 'tasks_by_assignee');
            $table->index('legal_entity_id', 'tasks_by_legal_entity');
        });

        // One live task per subject per kind, guaranteed here rather than by a lock-and-check.
        //
        // The caller that will open most of these is a nightly scan, and a nightly scan that opened a
        // second "file the return" task every night would bury the first under a week of duplicates by
        // the following Monday. `TaskBoard::openFor` checks before inserting, but a check is only as
        // good as what the checking query can see: `TaskScope` fails closed for a caller with no
        // resolved reader, which is exactly what a scheduled run is. So the guarantee belongs where no
        // scope applies.
        //
        // Partial on the live states, because settling a task has to free the subject for the next
        // quarter's work — and partial on a stated subject, because a task about nothing in particular
        // is not a duplicate of another one.
        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX tasks_one_live_per_subject_and_kind
                ON tasks (subject_type, subject_id, kind)
             WHERE subject_type IS NOT NULL
               AND state IN ('open', 'in_progress', 'blocked')
        SQL);

        $kinds = $this->quoted([
            'obligation_filing', 'obligation_evidence', 'obligation_review',
            'source_review', 'rule_review', 'registration_renewal', 'general',
        ]);

        DB::statement("ALTER TABLE tasks ADD CONSTRAINT tasks_kind_known CHECK (kind IN ({$kinds}))");

        $states = $this->quoted(['open', 'in_progress', 'blocked', 'done', 'cancelled']);

        DB::statement("ALTER TABLE tasks ADD CONSTRAINT tasks_state_known CHECK (state IN ({$states}))");

        $scopes = $this->quoted(['global', 'company', 'legal_entity']);

        DB::statement("ALTER TABLE tasks ADD CONSTRAINT tasks_scope_kind_known CHECK (scope_kind IN ({$scopes}))");

        // The three CHECKs that make the nullable scope columns safe. `ApprovalScope`'s docblock
        // explains why: the kind says which column carries the scope and the database guarantees that
        // column is present whenever the kind names it, so the scope branches on the kind rather than
        // coalescing a null. A row cannot be company-scoped and name no company.
        $this->check('tasks_company_scope_agrees', <<<'SQL'
            scope_kind <> 'company' OR company_id IS NOT NULL
        SQL);

        $this->check('tasks_legal_entity_scope_agrees', <<<'SQL'
            scope_kind <> 'legal_entity' OR legal_entity_id IS NOT NULL
        SQL);

        $this->check('tasks_global_scope_names_nobody', <<<'SQL'
            scope_kind <> 'global' OR (company_id IS NULL AND legal_entity_id IS NULL)
        SQL);

        // A blocked task that does not say why is a status that reads as progress.
        $this->check('tasks_blocked_states_its_reason', <<<'SQL'
            state <> 'blocked' OR (blocked_reason IS NOT NULL AND btrim(blocked_reason) <> '')
        SQL);

        // Done means finished, and finished has a moment and a person. Without this, a task could
        // read `done` with nobody having finished it, which is the compliance claim §9 is about in
        // miniature.
        $this->check('tasks_done_is_attributed', <<<'SQL'
            state <> 'done' OR (completed_at IS NOT NULL AND completed_by IS NOT NULL)
        SQL);

        // An unfinished task has not been completed. The reverse of the rule above, and the one that
        // stops a reopened task keeping its old completion.
        $this->check('tasks_only_done_is_completed', <<<'SQL'
            state = 'done' OR (completed_at IS NULL AND completed_by IS NULL)
        SQL);

        // An assignment is to somebody, by somebody, at a moment — or it is not an assignment.
        $this->check('tasks_assignment_is_attributed', <<<'SQL'
            assigned_to IS NULL OR (assigned_by IS NOT NULL AND assigned_at IS NOT NULL)
        SQL);

        $this->check('tasks_progress_is_a_percentage', <<<'SQL'
            progress_percent IS NULL OR (progress_percent >= 0 AND progress_percent <= 100)
        SQL);

        // A subject is a type and an id together. Half of one points at nothing.
        $this->check('tasks_subject_is_whole', <<<'SQL'
            (subject_type IS NULL AND subject_id IS NULL) OR (subject_type IS NOT NULL AND subject_id IS NOT NULL)
        SQL);

        $this->check('tasks_title_is_not_blank', <<<'SQL'
            btrim(title) <> ''
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('tasks');
    }

    /** @param  list<string>  $values */
    private function quoted(array $values): string
    {
        return implode(', ', array_map(static fn (string $v): string => "'".$v."'", $values));
    }

    private function check(string $name, string $expression): void
    {
        DB::statement(sprintf(
            'ALTER TABLE tasks ADD CONSTRAINT %s CHECK (%s)',
            $name,
            trim(preg_replace('/\s+/', ' ', $expression) ?? $expression),
        ));
    }
};
