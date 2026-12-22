<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Work\TaskBoard;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\LegalObligation;
use App\Models\LegalRisk;
use App\Models\Scopes\TaskScope;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The task half of §7's workflow primitive: who is doing something about a duty, and how far along.
 *
 * The obligation says what the law asks and when. A task says who is on it. Keeping those apart is
 * the point of this file, and the first group of tests is about the one thing that would destroy it:
 * a statutory deadline copied onto a task. `tasks` has no `due_on` column, and the tests below hold
 * both halves of why — that the column does not exist, and that the date a task reports therefore
 * follows the obligation whenever an authority moves it.
 *
 * The rest holds the writer. Every state `tasks` can be in is described by a CHECK constraint, and
 * several of those describe pairs — done implies a person and a moment, blocked implies a reason, an
 * assignment implies an assigner. `TaskBoard` is the only writer so those pairs are written once; the
 * last group reaches past it with raw inserts to confirm the database refuses them anyway, because a
 * guard nobody has watched fail is a guard nobody knows works.
 */
final class TaskBoardTest extends TestCase
{
    use RefreshDatabase;

    // ---------------------------------------------------------------------------------------
    // The statutory date is not here, and that is the design
    // ---------------------------------------------------------------------------------------

    #[Test]
    public function a_task_stores_no_statutory_date_of_its_own(): void
    {
        // The structural half of the promise. A later migration adding `due_on` to this table would
        // be a reasonable-looking convenience that reintroduces exactly the drift the design avoids,
        // and this is the line that says so before the data does.
        self::assertFalse(Schema::hasColumn('tasks', 'due_on'));
        self::assertFalse(Schema::hasColumn('tasks', 'due_at'));
        self::assertFalse(Schema::hasColumn('tasks', 'deadline'));
        self::assertFalse(Schema::hasColumn('tasks', 'due_rule_version_id'));

        // What it does have is the team's own target, which is a different claim entirely.
        self::assertTrue(Schema::hasColumn('tasks', 'target_on'));
    }

    #[Test]
    public function the_statutory_date_is_read_through_the_subject(): void
    {
        [$obligation, $task] = $this->taskOnAnObligation(['due_on' => '2027-01-28']);

        self::assertSame('2027-01-28', $task->statutoryDueOn());
        self::assertSame('2027-01-28', $obligation->due_on?->toDateString());
    }

    #[Test]
    public function moving_the_obligations_deadline_moves_what_the_task_reports(): void
    {
        // The test this whole step exists for. An authority extends a filing deadline, the nightly
        // run re-dates the obligation, and nothing touches the task at all. If the date had been
        // copied onto the task, this is where somebody files against a stale screen.
        [$obligation, $task] = $this->taskOnAnObligation(['due_on' => '2027-01-28']);

        self::assertSame('2027-01-28', $task->statutoryDueOn());

        LegalObligation::query()->withoutLegalEntityScope()
            ->whereKey($obligation->id)
            ->update(['due_on' => '2027-02-28']);

        $task->unsetRelation('subject')->refresh();

        self::assertSame('2027-02-28', $task->statutoryDueOn(), 'The task must report the obligation\'s '
            .'current statutory date, not one frozen at the moment the task was opened.');
    }

    #[Test]
    public function a_target_after_the_statutory_date_is_reported_rather_than_refused(): void
    {
        [, $task] = $this->taskOnAnObligation(['due_on' => '2027-01-28']);

        [$task, $problems] = $this->board()->setTarget($task, '2027-02-10');

        self::assertSame([], $problems, 'Somebody chose that target for a reason. Refusing the write '
            .'would lose the reason along with the target.');
        self::assertTrue($task?->targetMissesTheDeadline());
    }

    #[Test]
    public function a_target_on_or_before_the_deadline_is_not_a_miss(): void
    {
        [, $task] = $this->taskOnAnObligation(['due_on' => '2027-01-28']);

        [$onTheDay] = $this->board()->setTarget($task, '2027-01-28');
        self::assertFalse($onTheDay?->targetMissesTheDeadline());

        [$early] = $this->board()->setTarget($task, '2027-01-20');
        self::assertFalse($early?->targetMissesTheDeadline());
    }

    #[Test]
    public function a_subject_with_no_deadline_says_so_rather_than_reading_as_today(): void
    {
        [, $task] = $this->taskOnAnObligation();

        self::assertNull($task->statutoryDueOn());
        self::assertSame(Task::DEADLINE_UNDATED, $task->deadlineAbsence());
        self::assertFalse($task->targetMissesTheDeadline(), 'With no statutory date there is nothing to '
            .'miss. A missing date must not read as an immediate one.');
    }

    #[Test]
    public function a_subject_this_caller_cannot_read_is_reported_as_out_of_reach(): void
    {
        // The case that would otherwise be a false clean bill. `LegalEntityScope` fails closed for a
        // caller with no resolved reader, so the subject relation answers null — and a null read as
        // "no deadline" turns a filing due next week into a task with nothing to miss.
        [, $task] = $this->taskOnAnObligation(['due_on' => '2027-01-28']);

        self::assertSame('2027-01-28', $task->statutoryDueOn());

        // What a queue worker is: no signed-in caller, so the scope resolves to nothing and fails
        // closed. The task row is still readable — the worker was handed its id — but its subject
        // is not.
        app(LegalEntityContext::class)->resolve(null);
        $task->unsetRelation('subject');

        self::assertNull($task->statutoryDueOn(), 'The date genuinely cannot be read from here.');
        self::assertSame(
            Task::DEADLINE_OUT_OF_REACH,
            $task->deadlineAbsence(),
            'And the absence must name itself, so a screen cannot print "on schedule" over a gap.',
        );
        self::assertNotSame(Task::DEADLINE_UNDATED, $task->deadlineAbsence());
    }

    #[Test]
    public function a_task_about_nothing_in_particular_has_no_deadline_to_miss(): void
    {
        $task = new Task(['subject_type' => null, 'subject_id' => null]);

        self::assertSame(Task::DEADLINE_NONE, $task->deadlineAbsence());
    }

    // ---------------------------------------------------------------------------------------
    // Opening a task
    // ---------------------------------------------------------------------------------------

    #[Test]
    public function opening_the_same_kind_twice_against_a_subject_returns_the_first_task(): void
    {
        // A nightly run over obligations calls this every night. Without the idempotency the first
        // task is buried under a week of duplicates by the following Monday.
        [$obligation] = $this->anObligation();

        [$first, $firstProblems] = $this->board()
            ->openFor($obligation, Task::OBLIGATION_FILING, ['title' => 'File the Q4 return']);
        [$second, $secondProblems] = $this->board()
            ->openFor($obligation, Task::OBLIGATION_FILING, ['title' => 'File the Q4 return']);

        self::assertSame([], $firstProblems);
        self::assertSame([], $secondProblems);
        self::assertSame($first?->id, $second?->id);
        self::assertSame(1, $this->taskCount());
    }

    #[Test]
    public function the_nightly_run_opens_one_task_even_though_it_can_see_none(): void
    {
        // The case the lift in `openFor` exists for, and the one the other idempotency test cannot
        // reach: a scheduled run has no signed-in caller, so `TaskScope` fails closed and a scoped
        // lookup would find nothing to return. Without the lift the second call collides with
        // `tasks_one_live_per_subject_and_kind` and the nightly job dies on an exception instead of
        // finding the task it opened yesterday.
        [$connection, $company] = $this->seedCompanies();
        unset($connection);

        $entity = $this->linkedEntity($company, 'Premier Holding');
        $obligation = $this->obligationFor($entity);

        // No reader at all. This is a queue worker.
        app(CompanyContext::class)->resolve(null);
        app(LegalEntityContext::class)->resolve(null);

        self::assertSame(0, Task::query()->count(), 'It can see nothing, which is the point.');

        [$first, $firstProblems] = $this->board()
            ->openFor($obligation, Task::OBLIGATION_FILING, ['title' => 'File the Q4 return']);
        [$second, $secondProblems] = $this->board()
            ->openFor($obligation, Task::OBLIGATION_FILING, ['title' => 'File the Q4 return']);

        self::assertSame([], $firstProblems);
        self::assertSame([], $secondProblems, 'The second night must find yesterday\'s task, not fail.');
        self::assertSame($first?->id, $second?->id);
        self::assertSame(1, $this->taskCount());
    }

    #[Test]
    public function a_different_kind_against_the_same_subject_is_a_different_task(): void
    {
        [$obligation] = $this->anObligation();

        $this->board()->openFor($obligation, Task::OBLIGATION_FILING, ['title' => 'File it']);
        $this->board()->openFor($obligation, Task::OBLIGATION_EVIDENCE, ['title' => 'Attach the receipt']);

        self::assertSame(2, $this->taskCount());
    }

    #[Test]
    public function a_settled_task_does_not_stand_in_the_way_of_fresh_work(): void
    {
        // Idempotency is over the LIVE tasks only. Next quarter's filing is new work, and the record
        // of last quarter's must survive it.
        [$obligation] = $this->anObligation();
        $actor = $this->userWith([], [], true);

        [$first] = $this->board()->openFor($obligation, Task::OBLIGATION_FILING, ['title' => 'File Q4']);
        $this->board()->move($first, Task::DONE, $actor);

        [$second] = $this->board()->openFor($obligation, Task::OBLIGATION_FILING, ['title' => 'File Q1']);

        self::assertNotSame($first?->id, $second?->id);
        self::assertSame(2, $this->taskCount());
    }

    #[Test]
    public function an_unknown_kind_is_refused(): void
    {
        [$obligation] = $this->anObligation();

        [$task, $problems] = $this->board()->openFor($obligation, 'file_the_thing', ['title' => 'x']);

        self::assertNull($task);
        self::assertSame(['unknown_kind:file_the_thing'], $problems);
    }

    #[Test]
    public function a_blank_title_is_refused(): void
    {
        [$obligation] = $this->anObligation();

        [$task, $problems] = $this->board()
            ->openFor($obligation, Task::OBLIGATION_FILING, ['title' => '   ']);

        self::assertNull($task);
        self::assertSame(['title_is_blank'], $problems);
    }

    #[Test]
    public function a_subject_with_no_scope_rule_is_refused_rather_than_defaulted(): void
    {
        // A task that fell back to `global` because nobody had written its scope rule would be
        // visible to every reader of the centre. Refusing is the only safe default.
        $jurisdiction = $this->jurisdiction();

        [$task, $problems] = $this->board()
            ->openFor($jurisdiction, Task::GENERAL, ['title' => 'Review the emirate list']);

        self::assertNull($task);
        self::assertSame(['no_scope_rule_for_subject:'.$jurisdiction->getMorphClass()], $problems);
    }

    #[Test]
    public function the_scope_is_taken_from_the_subject_and_not_from_the_caller(): void
    {
        // The same reasoning as the deadline: a scope a caller passed in is a scope that can disagree
        // with the subject's, and the disagreement decides who can see the row.
        [$obligation, $entity] = $this->anObligation();

        [$task, $problems] = $this->board()->openFor($obligation, Task::OBLIGATION_FILING, [
            'title' => 'File it',
            'scope_kind' => Task::SCOPE_GLOBAL,
            'legal_entity_id' => 999_999,
            'jurisdiction_id' => 999_999,
            'company_id' => 999_999,
        ]);

        self::assertSame([], $problems);
        self::assertSame(Task::SCOPE_LEGAL_ENTITY, $task?->scope_kind);
        self::assertSame((int) $entity->id, (int) $task?->legal_entity_id);
        self::assertSame((int) $obligation->jurisdiction_id, (int) $task?->jurisdiction_id);
        self::assertNull($task?->company_id);
    }

    // ---------------------------------------------------------------------------------------
    // Who can see it
    // ---------------------------------------------------------------------------------------

    #[Test]
    public function a_task_is_invisible_to_a_reader_of_another_legal_entity(): void
    {
        [$connection, $first, $second] = $this->seedCompanies();
        unset($connection);

        $mine = $this->linkedEntity($first, 'Mine');
        $theirs = $this->linkedEntity($second, 'Theirs');

        $this->board()->openFor($this->obligationFor($mine), Task::OBLIGATION_FILING, ['title' => 'Mine']);
        $this->board()->openFor($this->obligationFor($theirs), Task::OBLIGATION_FILING, ['title' => 'Theirs']);

        self::assertSame(2, $this->taskCount(), 'Both tasks exist in the table; what follows is '
            .'about who can see them.');

        $reader = $this->userWith([], [(int) $first->id]);
        $this->resolveFor($reader, [(int) $first->id]);

        $visible = Task::query()->get();

        self::assertCount(1, $visible);
        self::assertSame('Mine', (string) $visible->first()?->title);
    }

    #[Test]
    public function a_reader_entitled_to_no_legal_entity_sees_no_legal_entity_task(): void
    {
        // Fails closed. An empty entitlement set must add no branch at all rather than match
        // everything, which is how `ApprovalScope` behaves and why `TaskScope` mirrors it exactly.
        [$connection, $first, $second] = $this->seedCompanies();
        unset($connection);

        $entity = $this->linkedEntity($first, 'Mine');
        $this->board()->openFor($this->obligationFor($entity), Task::OBLIGATION_FILING, ['title' => 'Mine']);

        $outsider = $this->userWith([], [(int) $second->id]);
        $this->resolveFor($outsider, [(int) $second->id]);

        self::assertSame(0, Task::query()->count());
    }

    #[Test]
    public function the_scope_fails_closed_before_it_is_resolved_and_opens_only_when_lifted(): void
    {
        // Two facts in one test because they are the same fact. `CompanyContext` starts scoped to
        // nothing rather than unscoped, so a caller that never resolved a reader — a queue worker, a
        // scheduled command — sees NO legal-entity task at all. That is the safe default and the
        // reason `TaskBoard::openFor` lifts the scope explicitly for its idempotency lookup instead
        // of assuming a scheduled run can see what it is about to duplicate.
        [$connection, $first, $second] = $this->seedCompanies();
        unset($connection);

        $this->board()->openFor(
            $this->obligationFor($this->linkedEntity($first, 'Mine')),
            Task::OBLIGATION_FILING,
            ['title' => 'Mine'],
        );
        $this->board()->openFor(
            $this->obligationFor($this->linkedEntity($second, 'Theirs')),
            Task::OBLIGATION_FILING,
            ['title' => 'Theirs'],
        );

        self::assertFalse(
            app(CompanyContext::class)->isUnscoped(),
            'A context nobody resolved is scoped to nothing, not unscoped.',
        );
        self::assertSame(0, Task::query()->count(), 'Fails closed.');

        $seen = app(CompanyContext::class)->runUnscoped(static fn (): int => Task::query()->count());

        self::assertSame(2, $seen, 'A deliberate lift sees everything, which is what the scheduled '
            .'evaluation needs and why the lift has to be deliberate.');
    }

    // ---------------------------------------------------------------------------------------
    // Assignment, state and progress
    // ---------------------------------------------------------------------------------------

    #[Test]
    public function assigning_records_the_assignee_the_assigner_and_the_moment(): void
    {
        [, $task] = $this->taskOnAnObligation();
        $this->seedPermissions();
        $worker = $this->userWith([Permissions::LEGAL_VIEW], [(int) Company::query()->orderBy('id')->value('id')]);
        $manager = $this->userWith([], [], true);

        [$assigned, $problems] = $this->board()->assign($task, $worker, $manager);

        self::assertSame([], $problems);
        self::assertSame((int) $worker->id, (int) $assigned?->assigned_to);
        self::assertSame((int) $manager->id, (int) $assigned?->assigned_by);
        self::assertNotNull($assigned?->assigned_at);
    }

    #[Test]
    public function a_settled_task_cannot_be_assigned(): void
    {
        [, $task] = $this->taskOnAnObligation();
        $actor = $this->userWith([], [], true);

        $this->board()->move($task, Task::DONE, $actor);

        [, $problems] = $this->board()->assign($task, $this->userWith([]), $actor);

        self::assertSame(['already_done'], $problems);
    }

    #[Test]
    public function an_unknown_state_is_refused(): void
    {
        [, $task] = $this->taskOnAnObligation();

        [$moved, $problems] = $this->board()->move($task, 'nearly');

        self::assertNull($moved);
        self::assertSame(['unknown_state:nearly'], $problems);
    }

    #[Test]
    public function blocking_without_a_reason_is_refused(): void
    {
        [, $task] = $this->taskOnAnObligation();

        [, $problems] = $this->board()->move($task, Task::BLOCKED, null, '   ');

        self::assertSame(['blocked_states_no_reason'], $problems);
    }

    #[Test]
    public function finishing_without_a_person_is_refused(): void
    {
        [, $task] = $this->taskOnAnObligation();

        [, $problems] = $this->board()->move($task, Task::DONE);

        self::assertSame(['done_names_nobody'], $problems);
    }

    #[Test]
    public function finishing_records_the_person_the_moment_and_a_hundred_per_cent(): void
    {
        [, $task] = $this->taskOnAnObligation();
        $actor = $this->userWith([], [], true);

        $this->board()->recordProgress($task, 40);
        [$done, $problems] = $this->board()->move($task, Task::DONE, $actor);

        self::assertSame([], $problems);
        self::assertSame(Task::DONE, (string) $done?->state);
        self::assertSame((int) $actor->id, (int) $done?->completed_by);
        self::assertNotNull($done?->completed_at);
        self::assertSame(100, (int) $done?->progress_percent);
    }

    #[Test]
    public function moving_out_of_blocked_clears_the_reason(): void
    {
        [, $task] = $this->taskOnAnObligation();

        $this->board()->move($task, Task::BLOCKED, null, 'Waiting on the authority portal');
        self::assertSame('Waiting on the authority portal', (string) $task->blocked_reason);

        [$moved] = $this->board()->move($task, Task::IN_PROGRESS);

        self::assertSame(Task::IN_PROGRESS, (string) $moved?->state);
        self::assertNull($moved?->blocked_reason, 'A stale reason on an unblocked task reads as still '
            .'blocked to anybody scanning the column.');
    }

    #[Test]
    public function cancelling_settles_a_task_for_good(): void
    {
        [, $task] = $this->taskOnAnObligation();

        [$cancelled] = $this->board()->move($task, Task::CANCELLED);
        self::assertTrue($cancelled?->isSettled());

        [, $problems] = $this->board()->move($task, Task::OPEN);
        self::assertSame(['already_cancelled'], $problems);
    }

    #[Test]
    public function progress_on_a_live_task_is_capped_below_complete(): void
    {
        [, $task] = $this->taskOnAnObligation();

        [$recorded, $problems] = $this->board()->recordProgress($task, 100, 'Submitted, awaiting receipt');

        self::assertSame([], $problems);
        self::assertSame(99, (int) $recorded?->progress_percent, 'An open task reading 100% is the kind '
            .'of almost-true a reader rounds up to finished.');
    }

    #[Test]
    public function progress_outside_the_range_is_refused(): void
    {
        [, $task] = $this->taskOnAnObligation();

        [, $low] = $this->board()->recordProgress($task, -1);
        [, $high] = $this->board()->recordProgress($task, 101);

        self::assertSame(['progress_is_not_a_percentage'], $low);
        self::assertSame(['progress_is_not_a_percentage'], $high);
    }

    #[Test]
    public function a_target_that_is_not_a_date_is_refused(): void
    {
        [, $task] = $this->taskOnAnObligation();

        [, $problems] = $this->board()->setTarget($task, 'next quarter');

        self::assertSame(['not_a_date:target_on'], $problems);
    }

    #[Test]
    public function a_target_can_be_cleared(): void
    {
        [, $task] = $this->taskOnAnObligation();

        $this->board()->setTarget($task, '2027-01-20');
        [$cleared, $problems] = $this->board()->setTarget($task, null);

        self::assertSame([], $problems);
        self::assertNull($cleared?->target_on);
    }

    // ---------------------------------------------------------------------------------------
    // What the database refuses on its own
    // ---------------------------------------------------------------------------------------

    #[Test]
    public function the_database_refuses_a_finished_task_with_nobody_who_finished_it(): void
    {
        self::assertStringContainsString(
            'tasks_done_is_attributed',
            $this->refusalFor(['state' => Task::DONE]),
        );
    }

    #[Test]
    public function the_database_refuses_a_completed_moment_on_a_task_that_is_not_done(): void
    {
        self::assertStringContainsString(
            'tasks_only_done_is_completed',
            $this->refusalFor(['state' => Task::OPEN, 'completed_at' => now()]),
        );
    }

    #[Test]
    public function the_database_refuses_a_blocked_task_with_no_reason(): void
    {
        self::assertStringContainsString(
            'tasks_blocked_states_its_reason',
            $this->refusalFor(['state' => Task::BLOCKED]),
        );

        self::assertStringContainsString(
            'tasks_blocked_states_its_reason',
            $this->refusalFor(['state' => Task::BLOCKED, 'blocked_reason' => '   ']),
        );
    }

    #[Test]
    public function the_database_refuses_an_assignment_with_no_assigner(): void
    {
        $worker = $this->userWith([]);

        self::assertStringContainsString(
            'tasks_assignment_is_attributed',
            $this->refusalFor(['assigned_to' => $worker->id]),
        );
    }

    #[Test]
    public function the_database_refuses_a_scope_that_names_nobody_to_scope_to(): void
    {
        self::assertStringContainsString(
            'tasks_company_scope_agrees',
            $this->refusalFor(['scope_kind' => Task::SCOPE_COMPANY]),
        );

        self::assertStringContainsString(
            'tasks_legal_entity_scope_agrees',
            $this->refusalFor(['scope_kind' => Task::SCOPE_LEGAL_ENTITY]),
        );
    }

    #[Test]
    public function the_database_refuses_a_global_task_that_names_somebody(): void
    {
        [$connection, $first] = $this->seedCompanies();
        unset($connection);

        self::assertStringContainsString(
            'tasks_global_scope_names_nobody',
            $this->refusalFor(['scope_kind' => Task::SCOPE_GLOBAL, 'company_id' => $first->id]),
        );
    }

    #[Test]
    public function the_database_refuses_a_half_written_subject(): void
    {
        self::assertStringContainsString(
            'tasks_subject_is_whole',
            $this->refusalFor(['subject_type' => 'legal_obligation']),
        );

        self::assertStringContainsString(
            'tasks_subject_is_whole',
            $this->refusalFor(['subject_id' => 7]),
        );
    }

    #[Test]
    public function the_database_refuses_a_blank_title_an_unknown_kind_and_an_unknown_state(): void
    {
        self::assertStringContainsString('tasks_title_is_not_blank', $this->refusalFor(['title' => '  ']));
        self::assertStringContainsString('tasks_kind_known', $this->refusalFor(['kind' => 'invent_one']));
        self::assertStringContainsString('tasks_state_known', $this->refusalFor(['state' => 'nearly']));
        self::assertStringContainsString(
            'tasks_scope_kind_known',
            $this->refusalFor(['scope_kind' => 'everyone']),
        );
    }

    #[Test]
    public function the_uniqueness_index_is_partial_on_the_live_states_and_on_a_stated_subject(): void
    {
        // Pinned rather than described. Both halves of the predicate are load-bearing and neither is
        // visible from the behaviour of a single insert: without the state half the platform stops
        // working in its second quarter, and without the subject half two unrelated general tasks
        // collide. A later migration rebuilding this index without them would pass every other test
        // in this file.
        $definition = (string) DB::table('pg_indexes')
            ->where('tablename', 'tasks')
            ->where('indexname', 'tasks_one_live_per_subject_and_kind')
            ->value('indexdef');

        self::assertStringContainsString('UNIQUE', $definition);
        self::assertStringContainsString('subject_type IS NOT NULL', $definition);
        self::assertStringContainsString("'open'", $definition);
        self::assertStringContainsString("'in_progress'", $definition);
        self::assertStringContainsString("'blocked'", $definition);
        self::assertStringNotContainsString("'done'", $definition);
        self::assertStringNotContainsString("'cancelled'", $definition);
    }

    #[Test]
    public function the_database_refuses_a_second_live_task_on_the_same_subject_and_kind(): void
    {
        // `TaskBoard` checks before inserting, but a check is only as good as what the checking query
        // can see. This is the guarantee underneath it, and it holds for a caller that never went
        // through the board at all.
        [$obligation, $task] = $this->taskOnAnObligation();

        $message = $this->refusalFor([
            'subject_type' => (string) $task->subject_type,
            'subject_id' => $obligation->id,
            'kind' => Task::OBLIGATION_FILING,
            'scope_kind' => Task::SCOPE_LEGAL_ENTITY,
            'legal_entity_id' => $obligation->legal_entity_id,
            'title' => 'File the Q4 return, again',
        ]);

        self::assertStringContainsString('tasks_one_live_per_subject_and_kind', $message);
    }

    #[Test]
    public function the_index_lets_a_settled_task_be_followed_by_a_new_one(): void
    {
        // Partial on the live states, because next quarter's filing is new work and the record of
        // last quarter's has to survive it. A plain unique index would have made that impossible —
        // and would have been the kind of correct-looking constraint that quietly stops the platform
        // working in the second quarter it runs.
        [$obligation, $task] = $this->taskOnAnObligation();

        $this->board()->move($task, Task::CANCELLED);

        DB::table('tasks')->insert([
            'subject_type' => (string) $task->subject_type,
            'subject_id' => $obligation->id,
            'kind' => Task::OBLIGATION_FILING,
            'scope_kind' => Task::SCOPE_LEGAL_ENTITY,
            'legal_entity_id' => $obligation->legal_entity_id,
            'title' => 'File the Q1 return',
            'state' => Task::OPEN,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        self::assertSame(2, $this->taskCount());
    }

    #[Test]
    public function the_index_does_not_treat_two_subjectless_tasks_as_duplicates(): void
    {
        // A task about nothing in particular is not a duplicate of another one, which is why the
        // index is partial on a stated subject as well as on the live states.
        foreach (['Read the new circular', 'Read the other new circular'] as $title) {
            DB::table('tasks')->insert([
                'kind' => Task::GENERAL,
                'scope_kind' => Task::SCOPE_GLOBAL,
                'title' => $title,
                'state' => Task::OPEN,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        self::assertSame(2, $this->taskCount());
    }

    #[Test]
    public function the_database_refuses_a_progress_figure_outside_the_range(): void
    {
        self::assertStringContainsString(
            'tasks_progress_is_a_percentage',
            $this->refusalFor(['progress_percent' => 101]),
        );
    }

    // ---------------------------------------------------------------------------------------
    // Fixture
    // ---------------------------------------------------------------------------------------

    #[Test]
    public function a_corrective_action_is_refused_by_the_board_itself_when_nobody_is_named(): void
    {
        /*
         * R21.11, at the engine rather than only at the request. Three walls stand between an
         * unnamed corrective action and the database, and this is the middle one: the controller's
         * `required` rule catches a request, `tasks_a_corrective_action_names_somebody` catches
         * anything that reaches the insert, and this catches every caller in between — a job, a
         * command, a future surface. Negative check 166 is why it is written: removing the guard
         * left the API tests green, because the request rule answered first.
         */
        [$risk] = $this->aRisk();

        [$task, $problems] = $this->board()->openFor($risk, Task::RISK_CORRECTIVE_ACTION, [
            'title' => 'Amend and refile the return',
        ]);

        self::assertNull($task);
        self::assertSame(['this_kind_names_somebody:risk_corrective_action'], $problems);
        self::assertSame(0, $this->taskCount());
    }

    #[Test]
    public function a_corrective_action_is_assigned_in_the_same_write_that_opens_it(): void
    {
        // A CHECK cannot be deferred in PostgreSQL, so a row that exists unassigned for the length
        // of a transaction does not exist at all. All three attribution columns land together.
        [$risk, , $user] = $this->aRisk();

        [$task, $problems] = $this->board()->openCorrectiveAction(
            $risk,
            ['title' => 'Amend and refile the return'],
            $user,
            $user,
        );

        self::assertSame([], $problems);
        self::assertSame((int) $user->id, (int) $task?->assigned_to);
        self::assertSame((int) $user->id, (int) $task?->assigned_by);
        self::assertNotNull($task?->assigned_at);
    }

    #[Test]
    public function a_risk_may_hold_several_live_corrective_actions_and_one_filing_task(): void
    {
        /*
         * The index still guarantees what it guaranteed. Only the one kind nothing opens on a
         * schedule is exempt, so a second corrective action is a second row while a second task of
         * any other kind is still the first one handed back.
         */
        [$risk, , $user] = $this->aRisk();

        foreach (['Amend the return', 'Pay the penalty'] as $title) {
            [$task, $problems] = $this->board()->openCorrectiveAction($risk, ['title' => $title], $user, $user);

            self::assertSame([], $problems);
            self::assertInstanceOf(Task::class, $task);
        }

        self::assertSame(2, $this->taskCount());

        // And the general kind on the same subject is still idempotent.
        [$first] = $this->board()->openFor($risk, Task::GENERAL, ['title' => 'Look into it']);
        [$second] = $this->board()->openFor($risk, Task::GENERAL, ['title' => 'Look into it again']);

        self::assertSame((int) $first?->id, (int) $second?->id);
        self::assertSame(3, $this->taskCount());
    }

    #[Test]
    public function a_task_on_a_risk_reads_the_risks_statutory_deadline_through_the_subject(): void
    {
        // `Task` has no `due_on` and this does not invent one. The date is read through the
        // subject, so a deadline that moves moves everywhere at once.
        [$risk, , $user] = $this->aRisk(['statutory_deadline' => '2027-01-31']);

        [$task] = $this->board()->openCorrectiveAction($risk, ['title' => 'Amend the return'], $user, $user);

        self::assertSame('2027-01-31', $task?->statutoryDueOn());
        self::assertNull($task?->deadlineAbsence());

        $risk->forceFill(['statutory_deadline' => null])->save();

        $fresh = $task?->fresh();
        $fresh?->setRelation('subject', $risk->fresh());

        self::assertNull($fresh?->statutoryDueOn());
        self::assertSame(Task::DEADLINE_UNDATED, $fresh?->deadlineAbsence());
    }

    /**
     * A risk in a resolved scope, with the reader who may work on it.
     *
     * @param  array<string, mixed>  $overrides
     * @return array{0: LegalRisk, 1: LegalEntity, 2: User}
     */
    private function aRisk(array $overrides = []): array
    {
        [$connection, $company] = $this->seedCompanies();
        unset($connection);

        $entity = $this->linkedEntity($company, 'Premier Holding');

        /** @var LegalRisk $risk */
        $risk = LegalRisk::query()->withoutLegalEntityScope()->create($overrides + [
            'legal_entity_id' => $entity->id,
            'jurisdiction_id' => $this->jurisdiction()->id,
            'title' => 'The quarterly return was filed late',
            'title_ar' => 'قُدِّم الإقرار الربع سنوي متأخراً',
            'description' => 'The return was filed after the statutory date.',
            'description_ar' => 'قُدِّم الإقرار بعد الموعد النظامي.',
            'severity' => 'high',
            'likelihood' => 'likely',
            'provenance' => 'observed',
            'determination' => 'possible',
            'remediation_state' => 'open',
            'detected_on' => '2026-11-01',
            'recorded_at' => now(),
        ]);

        $this->seedPermissions();
        $user = $this->userWith([Permissions::LEGAL_VIEW], [(int) $company->id]);
        $this->resolveFor($user, [(int) $company->id]);

        return [$risk, $entity, $user];
    }

    private function board(): TaskBoard
    {
        return app(TaskBoard::class);
    }

    /**
     * A row the database is happy with, so an override is the only thing under test.
     *
     * @return array<string, mixed>
     */
    private function validRow(): array
    {
        return [
            'kind' => Task::GENERAL,
            'scope_kind' => Task::SCOPE_GLOBAL,
            'title' => 'A task',
            'state' => Task::OPEN,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    /**
     * Insert a row past `TaskBoard` and return the refusal, or fail if there was none.
     *
     * The failure is raised after the catch, never inside the `try`. PHPUnit signals a failed
     * assertion by throwing, so a `self::fail()` in the `try` would be caught by the `catch` below
     * and then asserted against — which passes, because the failure message contains the constraint
     * name it was complaining about. That mistake made two earlier negative checks pass with the
     * constraint dropped.
     *
     * PostgreSQL aborts the enclosing transaction at the first refused statement, so each attempt
     * gets its own savepoint and `RefreshDatabase` keeps working afterwards.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function refusalFor(array $overrides): string
    {
        $message = null;

        DB::beginTransaction();

        try {
            DB::table('tasks')->insert($overrides + $this->validRow());
        } catch (\Throwable $e) {
            $message = $e->getMessage();
        } finally {
            DB::rollBack();
        }

        self::assertNotNull(
            $message,
            'The database accepted a row it should have refused: '.json_encode($overrides),
        );

        return (string) $message;
    }

    /**
     * An obligation and the legal entity it belongs to, with a reader who holds both.
     *
     * The reader is resolved because that is the state every caller of `Task::statutoryDueOn()` is
     * actually in. Building the rows with no reader and then reading the date would exercise the
     * out-of-reach path by accident and prove nothing about the one that matters; that path has a
     * test of its own below.
     *
     * @param  array<string, mixed>  $overrides
     * @return array{0: LegalObligation, 1: LegalEntity}
     */
    private function anObligation(array $overrides = []): array
    {
        [$connection, $company] = $this->seedCompanies();
        unset($connection);

        $entity = $this->linkedEntity($company, 'Premier Holding');
        $obligation = $this->obligationFor($entity, $overrides);

        $this->resolveFor($this->userWith([], [(int) $company->id]), [(int) $company->id]);

        return [$obligation, $entity];
    }

    /**
     * An obligation with a filing task already open against it.
     *
     * @param  array<string, mixed>  $overrides
     * @return array{0: LegalObligation, 1: Task}
     */
    private function taskOnAnObligation(array $overrides = []): array
    {
        [$obligation] = $this->anObligation($overrides);

        [$task, $problems] = $this->board()
            ->openFor($obligation, Task::OBLIGATION_FILING, ['title' => 'File the Q4 return']);

        self::assertSame([], $problems);
        self::assertInstanceOf(Task::class, $task);

        return [$obligation, $task];
    }

    /** @param  array<string, mixed>  $overrides */
    private function obligationFor(LegalEntity $entity, array $overrides = []): LegalObligation
    {
        // `legal_obligations_due_date_names_its_rule`, added in M3b step 1: a deadline names the rule
        // version that states it, so a fixture that wants a date has to supply one.
        if (array_key_exists('due_on', $overrides) && $overrides['due_on'] !== null) {
            $overrides['due_rule_version_id'] ??= $this->aRuleVersion();
            $overrides['due_timezone'] ??= 'Asia/Dubai';
        }

        /** @var LegalObligation $obligation */
        $obligation = LegalObligation::query()->withoutLegalEntityScope()->create($overrides + [
            'legal_entity_id' => $entity->id,
            'jurisdiction_id' => $this->jurisdiction()->id,
            'obligation_key' => 'value_added_tax:vat.return',
            'topic' => 'value_added_tax',
            'recurrence' => 'periodic',
            'period_key' => '2026-Q4',
            'period_start' => '2026-10-01',
            'period_end' => '2026-12-31',
            'trigger_key' => '',
            'origin' => LegalObligation::MANUAL,
            'manual_provenance' => 'Recorded by hand for a task-board test.',
            'applicability' => 'yes',
            'applicability_reason' => [],
            'compliance_status' => LegalObligation::PENDING,
            'lifecycle_state' => LegalObligation::DRAFT,
            'determined_at' => now(),
        ]);

        return $obligation;
    }

    private function linkedEntity(Company $company, string $name): LegalEntity
    {
        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => $name,
            'country_code' => (string) ($company->country_code ?: 'AE'),
        ]);

        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'company_id' => $company->id,
            'odoo_connection_id' => $company->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED,
            'verified_by' => $this->userWith([], [], true)->id,
            'verified_at' => now(),
        ]);

        return $entity;
    }

    private function jurisdiction(): Jurisdiction
    {
        /** @var Jurisdiction $jurisdiction */
        $jurisdiction = Jurisdiction::query()->firstOrCreate(
            ['code' => 'AE'],
            [
                'level' => 'country',
                'country_code' => 'AE',
                'name' => 'United Arab Emirates',
                'name_ar' => 'الإمارات العربية المتحدة',
                'timezone' => 'Asia/Dubai',
                'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
            ],
        );

        return $jurisdiction;
    }

    /**
     * How many tasks are in the table, past the scope.
     *
     * `TaskScope` fails closed for a caller with no resolved reader, which is every test here that
     * has not deliberately resolved one. A bare `count()` would answer zero and a test asserting
     * "one task exists" would pass for the wrong reason — or, worse, a test asserting "no duplicate
     * was created" would pass whatever the writer did.
     */
    private function taskCount(): int
    {
        return Task::query()->withoutGlobalScope(TaskScope::class)->count();
    }

    /** A draft rule version, for an obligation that needs a date to name its rule. */
    private function aRuleVersion(): int
    {
        $packId = DB::table('country_packs')->insertGetId([
            'jurisdiction_id' => $this->jurisdiction()->id,
            'topic' => 'value_added_tax',
            'code' => 'AE.vat',
            'title' => 'Value added tax',
            'title_ar' => 'ضريبة القيمة المضافة',
            'test_only' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $packVersionId = DB::table('country_pack_versions')->insertGetId([
            'country_pack_id' => $packId,
            'version_label' => '2026.01',
            'status' => 'draft',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $ruleId = DB::table('legal_rules')->insertGetId([
            'country_pack_id' => $packId,
            'key' => 'vat.return.due',
            'kind' => 'due_date',
            'title' => 'When the return is due',
            'title_ar' => 'موعد استحقاق الإقرار',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return (int) DB::table('legal_rule_versions')->insertGetId([
            'legal_rule_id' => $ruleId,
            'country_pack_version_id' => $packVersionId,
            'version_label' => '2026.01',
            'status' => 'draft',
            'expression' => json_encode(['always' => true]),
            'expression_digest' => hash('sha256', 'task-board-fixture'),
            'inputs' => json_encode([]),
            'outcome' => json_encode(['anchor' => 'period_end', 'offset_days' => 28]),
            'provenance' => 'human',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** @param  list<int>|null  $companyIds */
    private function resolveFor(User $user, ?array $companyIds = null): void
    {
        app(CompanyContext::class)->resolve($user, $companyIds);
        app(LegalEntityContext::class)->resolve($user);
    }
}
