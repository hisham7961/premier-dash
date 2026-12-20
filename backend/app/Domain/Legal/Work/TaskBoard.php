<?php

declare(strict_types=1);

namespace App\Domain\Legal\Work;

use App\Models\LegalObligation;
use App\Models\Scopes\TaskScope;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * The only thing that writes a task.
 *
 * `ObligationRegistry` is the only writer of an obligation for the same reason: the CHECK constraints
 * on `tasks` describe states that are only reachable together — done implies a moment and a person,
 * blocked implies a reason, an assignment implies an assigner and a time — and code that sets one
 * half and forgets the other meets PostgreSQL rather than a validation message. Keeping the writes in
 * one place means those pairings are written once.
 *
 * Every method answers `[$thing, $problems]`, like the rest of the legal domain: a caller checks the
 * problems rather than catching an exception, and a refusal names itself.
 *
 * ## What this will not do
 *
 * **It will not copy a statutory deadline onto a task.** `Task` has no `due_on` and this does not
 * invent one. The date is read through the subject, always.
 *
 * **It will not reopen a settled task.** Done and cancelled are the end: §9's history of what was
 * decided under the rules of the day survives a change in the law only if the record of the work
 * does too. New work is a new task, which is also how `Approval` treats a decided row.
 */
final class TaskBoard
{
    /**
     * Open a task against a subject, or return the one that is already open for it.
     *
     * Idempotent per (subject, kind), because the thing that will call this most is a scheduled run
     * over obligations, and a nightly job that opened a second "file the return" task every night
     * would bury the first under a week of duplicates.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: ?Task, 1: list<string>}
     */
    public function openFor(Model $subject, string $kind, array $attributes, ?User $by = null): array
    {
        if (! in_array($kind, Task::KINDS, true)) {
            return [null, ['unknown_kind:'.$kind]];
        }

        $title = trim((string) ($attributes['title'] ?? ''));

        if ($title === '') {
            return [null, ['title_is_blank']];
        }

        [$scopeKind, $scope, $scopeProblems] = $this->scopeOf($subject);

        if ($scopeProblems !== []) {
            return [null, $scopeProblems];
        }

        return DB::transaction(function () use ($subject, $kind, $attributes, $by, $title, $scopeKind, $scope): array {
            // `TaskScope` is lifted for this one lookup, and the reason it is safe to lift is the
            // reason `scopeOf()` exists: a task's scope is DERIVED from its subject, never passed in.
            // So every live task on this subject carries this subject's own scope, and a caller
            // holding the subject is by construction entitled to them. The lift cannot cross a
            // boundary because there is no boundary between a subject and its own tasks.
            //
            // Without the lift this query would answer nothing for a scheduled run — `TaskScope`
            // fails closed for a caller with no resolved reader — and the insert below would then
            // collide with `tasks_one_live_per_subject_and_kind` instead of returning the task that
            // already exists. The index is still the guarantee; this is what makes the common case
            // an answer rather than an exception.
            //
            // `TaskBoardTest::the_scope_is_taken_from_the_subject_and_not_from_the_caller` is what
            // holds the premise this rests on.
            $existing = Task::query()
                ->withoutGlobalScope(TaskScope::class)
                ->forSubject($subject)
                ->where('kind', $kind)
                ->whereIn('state', Task::LIVE)
                ->lockForUpdate()
                ->first();

            if ($existing instanceof Task) {
                return [$existing, []];
            }

            /** @var Task $task */
            $task = Task::query()->create([
                'kind' => $kind,
                'subject_type' => $subject->getMorphClass(),
                'subject_id' => $subject->getKey(),
                'scope_kind' => $scopeKind,
                'company_id' => $scope['company_id'] ?? null,
                'legal_entity_id' => $scope['legal_entity_id'] ?? null,
                'jurisdiction_id' => $scope['jurisdiction_id'] ?? null,
                'title' => mb_substr($title, 0, 255),
                'detail' => $attributes['detail'] ?? null,
                'state' => Task::OPEN,
                'target_on' => $attributes['target_on'] ?? null,
                'created_by' => $by?->id,
            ]);

            return [$task, []];
        });
    }

    /**
     * Assign a task to somebody, recording who assigned it and when.
     *
     * All three together, because `tasks_assignment_is_attributed` requires it: an assignment with no
     * assigner is a task that appeared on somebody's list with nobody accountable for putting it
     * there.
     *
     * `$by` is required rather than nullable, and that is the whole point of the signature. Defaulting
     * it to `$to` would have recorded somebody as having assigned work to themselves whenever a caller
     * passed nobody — a scheduled run, most likely — and a false attribution is worse than a missing
     * one. Self-assignment is real and is written as `assign($task, $user, $user)`, by a caller that
     * means it.
     *
     * @return array{0: ?Task, 1: list<string>}
     */
    public function assign(Task $task, User $to, User $by): array
    {
        if ($task->isSettled()) {
            return [$task, ['already_'.(string) $task->state]];
        }

        $task->forceFill([
            'assigned_to' => $to->id,
            'assigned_by' => $by->id,
            'assigned_at' => now(),
        ]);
        $task->save();

        return [$task, []];
    }

    /**
     * Move a task's state, with whatever that state insists on.
     *
     * `blocked` needs a reason and `done` needs a moment and a person — both are CHECK constraints,
     * and both are stated here with a named problem rather than left to the database.
     *
     * @return array{0: ?Task, 1: list<string>}
     */
    public function move(Task $task, string $state, ?User $by = null, ?string $reason = null): array
    {
        if (! in_array($state, Task::STATES, true)) {
            return [null, ['unknown_state:'.$state]];
        }

        if ($task->isSettled()) {
            // Done and cancelled are the end. A reopened task would lose the record of the work that
            // was finished under the rules of the day, which §9 asks be preserved.
            return [$task, ['already_'.(string) $task->state]];
        }

        if ($state === Task::BLOCKED && trim((string) $reason) === '') {
            return [$task, ['blocked_states_no_reason']];
        }

        if ($state === Task::DONE && ! $by instanceof User) {
            return [$task, ['done_names_nobody']];
        }

        $task->forceFill([
            'state' => $state,
            'blocked_reason' => $state === Task::BLOCKED ? trim((string) $reason) : null,
            'completed_at' => $state === Task::DONE ? now() : null,
            'completed_by' => $state === Task::DONE ? $by?->id : null,
            // A task that is finished is a hundred per cent done, whatever the last note said.
            'progress_percent' => $state === Task::DONE ? 100 : $task->progress_percent,
        ]);
        $task->save();

        return [$task, []];
    }

    /**
     * Record progress without moving the state.
     *
     * A percentage is a claim about work, not about compliance, and nothing downstream reads it as
     * evidence. It is capped at 99 for a task that is not done: a task reading 100% while still open
     * is the kind of almost-true that a reader rounds up.
     *
     * @return array{0: ?Task, 1: list<string>}
     */
    public function recordProgress(Task $task, ?int $percent, ?string $note = null): array
    {
        if ($task->isSettled()) {
            return [$task, ['already_'.(string) $task->state]];
        }

        if ($percent !== null && ($percent < 0 || $percent > 100)) {
            return [$task, ['progress_is_not_a_percentage']];
        }

        $task->forceFill([
            'progress_percent' => $percent === null ? $task->progress_percent : min($percent, 99),
            'progress_note' => $note ?? $task->progress_note,
        ]);
        $task->save();

        return [$task, []];
    }

    /**
     * Set the team's own target date, which is never a statutory deadline.
     *
     * Accepted even where it falls after the subject's statutory date: somebody chose that target for
     * a reason, and the reason may be that the deadline moved. {@see Task::targetMissesTheDeadline()}
     * is how a screen says so.
     *
     * @return array{0: ?Task, 1: list<string>}
     */
    public function setTarget(Task $task, ?string $targetOn): array
    {
        if ($task->isSettled()) {
            return [$task, ['already_'.(string) $task->state]];
        }

        if ($targetOn !== null && ! $this->isDate($targetOn)) {
            return [$task, ['not_a_date:target_on']];
        }

        $task->forceFill(['target_on' => $targetOn]);
        $task->save();

        return [$task, []];
    }

    /**
     * Which of the three scopes a subject puts a task in.
     *
     * An obligation is always legal-entity scoped, because an obligation is. Anything else is global
     * for now and will name its own scope when V5 gives it one — refused rather than guessed, because
     * a task that defaulted to `global` would be visible to every reader of the centre.
     *
     * @return array{0: string, 1: array<string, int|null>, 2: list<string>}
     */
    private function scopeOf(Model $subject): array
    {
        if ($subject instanceof LegalObligation) {
            return [
                Task::SCOPE_LEGAL_ENTITY,
                [
                    'legal_entity_id' => (int) $subject->legal_entity_id,
                    'jurisdiction_id' => (int) $subject->jurisdiction_id,
                ],
                [],
            ];
        }

        return ['', [], ['no_scope_rule_for_subject:'.$subject->getMorphClass()]];
    }

    private function isDate(string $value): bool
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 && strtotime($value) !== false;
    }
}
