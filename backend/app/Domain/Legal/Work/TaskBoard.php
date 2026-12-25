<?php

declare(strict_types=1);

namespace App\Domain\Legal\Work;

use App\Domain\Legal\Closing\ClosingDuties;
use App\Domain\Legal\EntityBooks;
use App\Domain\Support\HeldRow;
use App\Models\ClosingBlocker;
use App\Models\Company;
use App\Models\ComplianceRecord;
use App\Models\ComplianceRequirement;
use App\Models\LegalAdviceRequest;
use App\Models\LegalAdviceReview;
use App\Models\LegalAuditRemediationRequest;
use App\Models\LegalCorrespondence;
use App\Models\LegalDocument;
use App\Models\LegalEntityRegistration;
use App\Models\LegalGuardrailDecision;
use App\Models\LegalLifecycleStage;
use App\Models\LegalObligation;
use App\Models\LegalOfficerProposal;
use App\Models\LegalOutwardAttempt;
use App\Models\LegalRisk;
use App\Models\LegalRuleVersion;
use App\Models\LegalSourceChange;
use App\Models\LegalSourceVersion;
use App\Models\LegalStandingTask;
use App\Models\ProductAdverseEvent;
use App\Models\ProductComplianceProfile;
use App\Models\ProductRecall;
use App\Models\Scopes\TaskScope;
use App\Models\Task;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Throwable;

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
     * `$assignTo` assigns in the same INSERT rather than in a second write, and it exists because
     * one kind is required by the database to name somebody —
     * `tasks_a_corrective_action_names_somebody`. A CHECK in PostgreSQL cannot be deferred, so
     * open-then-assign fails on the insert however tight the transaction around it is. The
     * attribution rule is unchanged: all three assignment columns are written together or none is,
     * which is what `tasks_assignment_is_attributed` requires. Reassigning later is still
     * {@see self::assign()}.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: ?Task, 1: list<string>}
     */
    public function openFor(
        Model $subject,
        string $kind,
        array $attributes,
        ?User $by = null,
        User|Assignee|null $assignTo = null,
    ): array {
        $assignTo = Assignee::of($assignTo);
        $registered = self::subjects()->kind($kind);

        if ($registered === null && ! in_array($kind, Task::KINDS, true)) {
            return [null, ['unknown_kind:'.$kind]];
        }

        if (! self::subjects()->goTogether($kind, $subject)) {
            return [null, ['this_kind_is_about_something_else:'.$kind]];
        }

        $title = trim((string) ($attributes['title'] ?? '')) ?: trim((string) (self::subjects()->ruleFor($subject)?->title($subject)['en'] ?? ''));
        $isPlural = $registered === null ? in_array($kind, Task::PLURAL_KINDS, true) : $registered->severalAtOnce;

        if ($title === '') {
            return [null, ['title_is_blank']];
        }

        [$scopeKind, $scope, $scopeProblems] = $this->scopeOf($subject);

        if ($scopeProblems !== []) {
            return [null, $scopeProblems];
        }

        if ($assignTo === null && ($registered === null ? in_array($kind, Task::MUST_BE_ASSIGNED, true) : $registered->namesSomebody)) {
            // Named here rather than left to the constraint, so a caller that forgot reads why.
            return [null, ['this_kind_names_somebody:'.$kind]];
        }

        $problems = match (true) {
            $assignTo === null => [],
            $assignTo->employee !== null => self::employees()->problems($assignTo->employee, $scope['legal_entity_id'] ?? null, $scope['company_id'] ?? null, $kind),
            default => WorkHolder::problems(
                $assignTo->person,
                $scope['legal_entity_id'] ?? null,
                $scope['company_id'] ?? null,
                // An adviser holds the verdict they were asked for, and nothing else under that name.
                $kind === Task::ADVISER_REVIEW && ! $subject instanceof LegalAdviceReview ? null : $kind,
                $subject,
            ) ?: self::against($subject, $assignTo->person),
        };

        if ($problems !== []) {
            return [null, $problems];
        }

        $open = fn (): array => DB::transaction(function () use ($subject, $kind, $attributes, $by, $assignTo, $title, $scopeKind, $scope, $registered, $isPlural): array {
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
            /*
             * Not for a kind a subject may hold several of. The lookup exists because a nightly run
             * would otherwise open a second "file the return" every night; nothing opens a
             * corrective action on a schedule, and returning the first one would silently refuse a
             * second step of a remediation plan — the caller would read a task back and never learn
             * that what it asked for was not written.
             */
            if (! $isPlural && ($existing = self::liveOn($subject, $kind)) !== null) {
                return [$existing, []];
            }

            /** @var Task $task */
            $task = Task::query()->create([
                'kind' => $kind,
                'one_of_several' => $registered !== null && $isPlural,
                'subject_type' => $subject->getMorphClass(),
                'subject_id' => $subject->getKey(),
                'scope_kind' => $scopeKind,
                'company_id' => $scope['company_id'] ?? null,
                'legal_entity_id' => $scope['legal_entity_id'] ?? null,
                'jurisdiction_id' => $scope['jurisdiction_id'] ?? null,
                'workforce_office_id' => $scope['workforce_office_id'] ?? $assignTo?->employee?->office_id,
                'title' => mb_substr($title, 0, 255),
                'detail' => $attributes['detail'] ?? null,
                'state' => Task::OPEN,
                'target_on' => $attributes['target_on'] ?? null,
                'created_by' => $by?->id,
                // Said by the caller where it is not a person at a screen. Nobody named means a schedule.
                'origin' => $attributes['origin'] ?? ($by === null ? Task::BY_A_SCHEDULE : Task::BY_A_PERSON),
                'legal_officer_run_id' => $attributes['legal_officer_run_id'] ?? null,

                // All three or none: an assignment with no assigner is work that appeared on
                // somebody's list with nobody accountable for putting it there.
                'assigned_to' => $assignTo?->person?->id,
                'assigned_deployment_id' => $assignTo?->employee?->id,
                'assigned_by' => $assignTo === null ? null : $by?->id,
                'assigned_at' => $assignTo === null ? null : now(),
            ]);

            return [$task, []];
        });

        try {
            return $open();
        } catch (UniqueConstraintViolationException) {
            // Opened by somebody else between the look and the writing. The second look finds theirs.
            return $open();
        }
    }

    /** The piece of work of this kind that stands on the subject and is not finished. */
    private static function liveOn(Model $subject, string $kind): ?Task
    {
        return Task::query()
            ->withoutGlobalScope(TaskScope::class)
            ->forSubject($subject)
            ->where('kind', $kind)
            ->whereIn('state', Task::LIVE)
            ->lockForUpdate()
            ->first();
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
     * means it. Only an employee hands work on to another with no person named: the order beside the task says who
     * did, and on whose behalf.
     *
     * @return array{0: ?Task, 1: list<string>}
     */
    public function assign(Task $task, User|Assignee $to, ?User $by): array
    {
        return $this->onTheRowAsItIs($task, fn (): array => $this->assignHeld($task, Assignee::of($to), $by), $by);
    }

    /** @return array{0: ?Task, 1: list<string>} */
    private function assignHeld(Task $task, Assignee $to, ?User $by): array
    {
        if ($task->isSettled()) {
            return [$task, ['already_'.(string) $task->state]];
        }

        // One adviser was asked, under one engagement. Another is asked afresh.
        if ((string) $task->kind === Task::ADVISER_REVIEW) {
            return [$task, ['this_stays_with_the_adviser']];
        }

        if ($by === null && ($to->person !== null || $task->workforce_office_id === null)) {
            return [$task, ['somebody_has_to_give_it']];
        }

        // Asked of the person being named. A task on the list of somebody who cannot open what it is
        // about is a task nobody is doing.
        $problems = self::keepsFrom($task, $to);

        if ($problems !== []) {
            return [$task, $problems];
        }

        $task->forceFill([
            'assigned_to' => $to->person?->id,
            'assigned_deployment_id' => $to->employee?->id,
            'workforce_office_id' => $to->employee === null ? $task->workforce_office_id : $to->employee->office_id,
            'assigned_by' => $by?->id,
            'assigned_at' => now(),
        ]);
        $task->save();

        return [$task, []];
    }

    /**
     * What keeps this person from having a piece of work that stands on the board. The list of who could have
     * it and the handing on ask the same, so nobody is offered who would then be refused.
     *
     * @return list<string>
     */
    public static function keepsFrom(Task $task, User|Assignee $who): array
    {
        ['person' => $person, 'employee' => $employee] = get_object_vars(Assignee::of($who));

        if ($employee !== null) {
            return $task->workforce_office_id !== null && (int) $task->workforce_office_id !== (int) $employee->office_id
                ? ['the_employee_works_in_another_office']
                : self::employees()->problems($employee, $task->legal_entity_id === null ? null : (int) $task->legal_entity_id, $task->company_id === null ? null : (int) $task->company_id, (string) $task->kind);
        }

        return WorkHolder::problems(
            $person,
            $task->legal_entity_id === null ? null : (int) $task->legal_entity_id,
            $task->company_id === null ? null : (int) $task->company_id,
            (string) $task->kind,
            // Whoever hands it on may not open it themselves, and the person named is asked all the same.
            $task->subject ?? ($task->subject_type === null || self::subjects()->kind((string) $task->kind) === null ? null : $task->subject()->withoutGlobalScopes()->first()),
        ) ?: self::against(self::askedForIn($task), $person);
    }

    /**
     * One step of a risk's remediation plan, opened and assigned in a single act — R21.11.
     *
     * *"Record corrective actions for each risk as tasks, each with a named responsible user."* The
     * two halves are one act here rather than two calls, because they are one fact: a corrective
     * action with nobody named is a plan that says something will be done by no one, and a caller
     * that opened one and then failed to assign it would have written exactly that. The database
     * refuses it too — `tasks_a_corrective_action_names_somebody` — so this is the named refusal in
     * front of a constraint, the house pattern throughout this module.
     *
     * Several may be live on one risk at once, which is why `Task::RISK_CORRECTIVE_ACTION` is
     * excluded from the one-live-per-subject index. *"Amend and refile the return"*, *"pay the
     * assessed penalty"* and *"change the approval step that let it through"* are three actions on
     * one risk, each with a different person responsible.
     *
     * The target date is the team's own, never the law's: {@see Task::statutoryDueOn()} reads the
     * risk's statutory deadline through the subject, so a deadline that moves moves everywhere at
     * once instead of leaving a stale copy on each action.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: ?Task, 1: list<string>}
     */
    public function openCorrectiveAction(LegalRisk $risk, array $attributes, User $to, User $by): array
    {
        if ($risk->isClosed()) {
            /*
             * A closed risk takes no new work. Not a database rule — the tasks table cannot see a
             * risk's remediation state — but the alternative is a corrective action opened against
             * something already accepted or withdrawn, which would sit on somebody's list for ever
             * with nothing on the risk explaining why.
             */
            return [null, ['the_risk_is_closed:'.(string) $risk->remediation_state]];
        }

        // Assigned in the same INSERT, not in a second write. `tasks_a_corrective_action_names_somebody`
        // is a CHECK, and PostgreSQL cannot defer one, so a row that exists unassigned for the
        // length of a transaction does not exist at all — it fails on the way in.
        return $this->openFor($risk, Task::RISK_CORRECTIVE_ACTION, $attributes, $by, $to);
    }

    /**
     * Move a task's state, with whatever that state insists on.
     *
     * `blocked` needs a reason and `done` needs a moment and a person — both are CHECK constraints,
     * and both are stated here with a named problem rather than left to the database. Some kinds
     * also need `$evidence`: a `note` of what was done, or the `document_id` of what shows it.
     *
     * @param  array{note?: ?string, document_id?: ?int}  $evidence
     * @return array{0: ?Task, 1: list<string>}
     */
    public function move(Task $task, string $state, User|Assignee|null $by = null, ?string $reason = null, array $evidence = []): array
    {
        if (! in_array($state, Task::STATES, true)) {
            return [null, ['unknown_state:'.$state]];
        }

        return $this->onTheRowAsItIs($task, fn (): array => $this->moveHeld($task, $state, Assignee::of($by), $reason, $evidence), Assignee::of($by)?->person);
    }

    /** From now on whoever keeps this office hears of the work. Whose it is does not change by it. */
    public function standsIn(Task $task, int $office): void
    {
        $this->onTheRowAsItIs($task, static function () use ($task, $office): array {
            $task->forceFill(['workforce_office_id' => $office])->save();

            return [$task, []];
        });
    }

    /**
     * Take up a finished or cancelled piece of work again, where its kind lets that be done. What was finished under
     * the rules of a day is not opened again: that is new work.
     *
     * @return array{0: ?Task, 1: list<string>}
     */
    public function reopen(Task $task, ?User $by): array
    {
        return $this->onTheRowAsItIs($task, static function () use ($task): array {
            if (! $task->isSettled()) {
                return [$task, []];
            }

            if (self::subjects()->kind((string) $task->kind)?->opensAgain !== true) {
                return [$task, ['this_work_stays_finished']];
            }

            $task->forceFill([
                'state' => Task::OPEN, 'completed_at' => null, 'completed_by' => null, 'completed_by_deployment_id' => null,
                'completion_note' => null, 'completion_document_id' => null, 'progress_percent' => null,
            ])->save();

            return [$task, []];
        }, $by);
    }

    /**
     * One change of a task, made on what the task says now and by one person at a time. Finished meanwhile, it
     * is finished, and whoever still saw it open is told so.
     *
     * @param  Closure(): array{0: ?Task, 1: list<string>}  $change
     * @return array{0: ?Task, 1: list<string>}
     */
    private function onTheRowAsItIs(Task $task, Closure $change, ?User $by = null): array
    {
        return DB::transaction(function () use ($task, $change, $by): array {
            self::aboutToChange($task);
            HeldRow::now($task);
            $done = [$task, []];
            $refused = $this->together($task, static function () use ($task, $change, $by, &$done): array {
                $done = $change();

                // Whoever gave it to an employee hears of it here, whichever page it was changed on, and may have a
                // reason why it cannot be. Then nothing of the change stays.
                return $done[1] === [] && $task->workforce_office_id !== null ? self::employees()->changed($task, $by) : [];
            });

            return $refused === [] ? $done : [$task, $refused];
        });
    }

    /**
     * Several changes of one task as one: all of them are made on the row as it stands, or none is.
     *
     * Whoever calls asks its questions again inside, because the row can have been handed on since it was looked
     * up, and writes the trail there.
     *
     * @param  Closure(Task): list<string>  $changes  what stands in the way, or nothing
     * @return list<string>
     */
    public function together(Task $task, Closure $changes): array
    {
        DB::beginTransaction();

        try {
            self::aboutToChange($task);
            HeldRow::now($task);
            $problems = $changes($task);
        } catch (Throwable $failed) {
            DB::rollBack();

            throw $failed;
        }

        if ($problems === []) {
            DB::commit();
        } else {
            DB::rollBack();
            $task->refresh();
        }

        return $problems;
    }

    private static function aboutToChange(Task $task): void
    {
        if ($task->workforce_office_id !== null) {
            self::employees()->aboutToChange($task);
        }
    }

    /**
     * @param  array{note?: ?string, document_id?: ?int}  $evidence
     * @return array{0: ?Task, 1: list<string>}
     */
    private function moveHeld(Task $task, string $state, ?Assignee $by, ?string $reason, array $evidence): array
    {

        if ($task->isSettled()) {
            // Done and cancelled are the end. A reopened task would lose the record of the work that
            // was finished under the rules of the day, which §9 asks be preserved.
            return [$task, ['already_'.(string) $task->state]];
        }

        if ($state === Task::BLOCKED && trim((string) $reason) === '') {
            return [$task, ['blocked_states_no_reason']];
        }

        if ($state === Task::DONE && $by === null) {
            return [$task, ['done_names_nobody']];
        }

        $note = trim((string) ($evidence['note'] ?? ''));
        $documentId = $evidence['document_id'] ?? null;

        if ($state !== Task::DONE && ($note !== '' || $documentId !== null)) {
            return [$task, ['evidence_is_for_finished_work']];
        }

        if ($documentId !== null && ! LegalDocument::query()
            ->whereKey($documentId)
            ->where('legal_entity_id', $task->legal_entity_id)
            ->exists()) {
            return [$task, ['unknown:completion_document']];
        }

        if ($state === Task::DONE && $note === '' && $documentId === null
            && self::closesOnEvidence($task)) {
            return [$task, ['this_kind_closes_on_evidence:'.(string) $task->kind]];
        }

        // Ticked off by hand, it would leave a changed text undecided and on nobody's list.
        if ($state === Task::DONE && $task->subject instanceof LegalSourceChange && $task->subject->isOpen()) {
            return [$task, ['the_text_is_not_decided_yet']];
        }

        // Nor is a text compared with its original by saying that it was.
        if ($state === Task::DONE && $task->subject instanceof LegalSourceVersion
            && LegalSourceVersion::query()->whereKey($task->subject->id)->notVerified()->exists()) {
            return [$task, ['the_text_is_not_compared_yet']];
        }

        // The same for what passes between a business and its adviser, and for what a closing asks for:
        // the answer is what ends it.
        if (in_array($state, Task::SETTLED, true)
            && ((($task->subject instanceof LegalAdviceReview || $task->subject instanceof LegalAdviceRequest) && $task->subject->isOpen())
                || self::askedForIn($task)?->isOpen() === true)) {
            return [$task, ['this_ends_with_its_answer']];
        }

        $task->forceFill([
            'state' => $state,
            'completion_note' => $note === '' ? null : mb_substr($note, 0, 2000),
            'completion_document_id' => $documentId,
            'blocked_reason' => $state === Task::BLOCKED ? trim((string) $reason) : null,
            'completed_at' => $state === Task::DONE ? now() : null,
            'completed_by' => $state === Task::DONE ? $by?->person?->id : null,
            'completed_by_deployment_id' => $state === Task::DONE ? $by?->employee?->id : null,
            // A task that is finished is a hundred per cent done, whatever the last note said.
            'progress_percent' => $state === Task::DONE ? 100 : $task->progress_percent,
        ]);

        $task->save();
        $this->tellTheRequest($task);

        return [$task, []];
    }

    /**
     * A request to put right what an audit found stands where its task stands.
     *
     * Written here and nowhere else, so nobody can mark the one done and leave the other open. By
     * the id the task was opened on, because a run on a schedule may not read the row.
     */
    private function tellTheRequest(Task $task): void
    {
        // The subject and not the kind: anybody who may open work on an obligation may give it any
        // kind, and the obligation's id would then name somebody else's request.
        if ((string) $task->subject_type !== (new LegalAuditRemediationRequest)->getMorphClass()) {
            return;
        }

        DB::table('legal_audit_remediation_requests')->where('legal_entity_id', $task->legal_entity_id)->where('id', $task->subject_id)->update([
            'state' => match ((string) $task->state) {
                Task::OPEN => LegalAuditRemediationRequest::REQUESTED,
                Task::DONE => LegalAuditRemediationRequest::DONE,
                Task::CANCELLED => LegalAuditRemediationRequest::DECLINED,
                default => LegalAuditRemediationRequest::IN_PROGRESS,
            },
            'updated_at' => now(),
        ]);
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
        return $this->onTheRowAsItIs($task, fn (): array => $this->progressHeld($task, $percent, $note));
    }

    /** @return array{0: ?Task, 1: list<string>} */
    private function progressHeld(Task $task, ?int $percent, ?string $note): array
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
        return $this->onTheRowAsItIs($task, fn (): array => $this->targetHeld($task, $targetOn));
    }

    /** The same work under another title, where what it is for was changed. @return array{0: ?Task, 1: list<string>} */
    public function rename(Task $task, string $title): array
    {
        return $this->onTheRowAsItIs($task, static function () use ($task, $title): array {
            if ($task->isSettled() || trim($title) === '') {
                return [$task, [$task->isSettled() ? 'already_'.(string) $task->state : 'missing:title']];
            }

            $task->forceFill(['title' => mb_substr(trim($title), 0, 255)])->save();

            return [$task, []];
        });
    }

    /** @return array{0: ?Task, 1: list<string>} */
    private function targetHeld(Task $task, ?string $targetOn): array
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
     * What a closing asked for, where that is what this work is. Read past the companies being looked at:
     * whoever may see the work may open that company, and is not always looking at it.
     */
    private static function askedForIn(Task $task): ?ClosingBlocker
    {
        return (string) $task->subject_type === (new ClosingBlocker)->getMorphClass()
            ? ClosingBlocker::query()->withoutCompanyScope()->with(['period' => static fn (BelongsTo $period): BelongsTo => $period->withoutCompanyScope()])->find($task->subject_id)
            : null;
    }

    /**
     * What the thing itself has against this person having it, beyond what any such work takes.
     *
     * Answering for a closing is work on it, and whoever reviews or approves the period does none of that.
     * Whether they may open it at all is asked before: {@see WorkIsAbout}.
     *
     * @return list<string>
     */
    private static function against(?Model $subject, User $person): array
    {
        $period = $subject instanceof ClosingBlocker ? $subject->period : null;

        return array_values(array_filter([$period === null ? null : ClosingDuties::whyNotAsk($period, $person)]));
    }

    /**
     * Which of the three scopes a subject puts a task in.
     *
     * An obligation is always legal-entity scoped, because an obligation is, and what an audit found
     * in a company's books is that company's. Anything else is refused rather than guessed, because a
     * task that defaulted to `global` would be visible to every reader of the centre.
     *
     * @return array{0: string, 1: array<string, int|null>, 2: list<string>}
     */
    private function scopeOf(Model $subject): array
    {
        $rule = self::subjects()->ruleFor($subject);

        if ($rule !== null) {
            $whose = array_intersect_key($rule->scope($subject), array_flip(['company_id', 'legal_entity_id', 'jurisdiction_id', 'workforce_office_id']));

            return match (true) {
                ($whose['company_id'] ?? null) !== null => [Task::SCOPE_COMPANY, $whose, []],
                ($whose['legal_entity_id'] ?? null) !== null => [Task::SCOPE_LEGAL_ENTITY, $whose, []],
                ($whose['workforce_office_id'] ?? null) !== null => [Task::SCOPE_OFFICE, $whose, []],
                default => ['', [], ['the_subject_names_nobody_it_belongs_to']],
            };
        }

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

        if ($subject instanceof LegalRisk) {
            return [
                Task::SCOPE_LEGAL_ENTITY,
                [
                    'legal_entity_id' => (int) $subject->legal_entity_id,

                    // Nullable on a risk, unlike on an obligation: a risk under nobody's named law
                    // is a real row, and casting a null to 0 here would point every such task at
                    // whichever jurisdiction holds id 1.
                    'jurisdiction_id' => $subject->jurisdiction_id === null ? null : (int) $subject->jurisdiction_id,
                ],
                [],
            ];
        }

        // The page of each of these opens for whoever holds the company that keeps it, and so does the work.
        if ($subject instanceof ProductRecall) {
            // No jurisdiction: a recall reaches several markets, and naming one of them here would
            // hide the task from a reader who filters by another.
            return [Task::SCOPE_COMPANY, ['company_id' => (int) $subject->company_id, 'legal_entity_id' => (int) $subject->legal_entity_id], []];
        }

        if ($subject instanceof ProductAdverseEvent || $subject instanceof ProductComplianceProfile) {
            return [
                Task::SCOPE_COMPANY,
                [
                    'company_id' => (int) $subject->company_id,
                    'legal_entity_id' => (int) $subject->legal_entity_id,
                    'jurisdiction_id' => $subject->jurisdiction_id === null ? null : (int) $subject->jurisdiction_id,
                ],
                [],
            ];
        }

        if ($subject instanceof LegalAuditRemediationRequest) {
            $company = $subject->booksFinding()->withoutCompanyScope()->value('company_id');

            // What was found in one company's books is work for whoever may open that company, and
            // not for everybody who may open another company of the same entity.
            return $company === null
                ? [Task::SCOPE_LEGAL_ENTITY, ['legal_entity_id' => (int) $subject->legal_entity_id], []]
                : [Task::SCOPE_COMPANY, ['company_id' => (int) $company, 'legal_entity_id' => (int) $subject->legal_entity_id], []];
        }

        if ($subject instanceof ClosingBlocker) {
            // A closing is of one set of books, and so is what it waits for. The entity is named beside a
            // company where it is settled whose books they are, which puts the day in its calendar.
            return $subject->company_id === null
                ? [Task::SCOPE_LEGAL_ENTITY, ['legal_entity_id' => (int) $subject->legal_entity_id], []]
                : [Task::SCOPE_COMPANY, ['company_id' => (int) $subject->company_id, 'legal_entity_id' => EntityBooks::ownerOf((int) $subject->company_id)], []];
        }

        if ($subject instanceof Company) {
            return [Task::SCOPE_COMPANY, ['company_id' => (int) $subject->id], []];
        }

        if ($subject instanceof ComplianceRequirement || $subject instanceof ComplianceRecord || $subject instanceof LegalCorrespondence) {
            return [
                Task::SCOPE_LEGAL_ENTITY,
                [
                    'legal_entity_id' => (int) $subject->legal_entity_id,
                    'jurisdiction_id' => $subject->jurisdiction_id === null ? null : (int) $subject->jurisdiction_id,
                ],
                [],
            ];
        }

        // Work that comes round belongs to whoever it was set up for, company included, and so does an
        // attempt to act outside that nobody has heard back about.
        if ($subject instanceof LegalStandingTask || $subject instanceof LegalOutwardAttempt) {
            return [
                Task::SCOPE_LEGAL_ENTITY,
                [
                    'legal_entity_id' => (int) $subject->legal_entity_id,
                    'company_id' => $subject->company_id === null ? null : (int) $subject->company_id,
                ],
                [],
            ];
        }

        if ($subject instanceof LegalGuardrailDecision) {
            // A decision is about one legal person, or one company nobody has matched to one yet.
            return $subject->legal_entity_id === null
                ? [Task::SCOPE_COMPANY, ['company_id' => (int) $subject->company_id], []]
                : [Task::SCOPE_LEGAL_ENTITY, ['legal_entity_id' => (int) $subject->legal_entity_id], []];
        }

        // The law is the same for everybody, so work on reading it belongs to nobody's company. What a
        // change means for one entity is worked out separately and read through that entity.
        if ($subject instanceof LegalSourceChange || $subject instanceof LegalSourceVersion || $subject instanceof LegalRuleVersion) {
            $jurisdictionId = $subject instanceof LegalRuleVersion
                ? $subject->packVersion?->pack?->jurisdiction_id
                : $subject->source?->jurisdiction_id;

            return [
                Task::SCOPE_GLOBAL,
                ['jurisdiction_id' => $jurisdictionId === null ? null : (int) $jurisdictionId],
                [],
            ];
        }

        if ($subject instanceof LegalOfficerProposal || $subject instanceof LegalEntityRegistration) {
            return [
                Task::SCOPE_LEGAL_ENTITY,
                [
                    'legal_entity_id' => (int) $subject->legal_entity_id,
                    'jurisdiction_id' => $subject->jurisdiction_id === null ? null : (int) $subject->jurisdiction_id,
                ],
                [],
            ];
        }

        if ($subject instanceof LegalAdviceReview || $subject instanceof LegalAdviceRequest) {
            return [Task::SCOPE_LEGAL_ENTITY, ['legal_entity_id' => (int) $subject->legal_entity_id], []];
        }

        if ($subject instanceof LegalLifecycleStage) {
            // No jurisdiction of its own: a step can be about a bank in one place and a register in
            // another.
            return [Task::SCOPE_LEGAL_ENTITY, ['legal_entity_id' => (int) $subject->legal_entity_id], []];
        }

        return ['', [], ['no_scope_rule_for_subject:'.$subject->getMorphClass()]];
    }

    /** Whether it is finished only once somebody says what was done or files what shows it. */
    public static function closesOnEvidence(Task $task): bool
    {
        $kind = (string) $task->kind;

        return self::subjects()->kind($kind)->closesOnEvidence ?? in_array($kind, Task::CLOSES_ON_EVIDENCE, true);
    }

    private static function employees(): EmployeesOnTheBoard
    {
        return app(EmployeesOnTheBoard::class);
    }

    private static function subjects(): TaskSubjects
    {
        return app(TaskSubjects::class);
    }

    private function isDate(string $value): bool
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 && strtotime($value) !== false;
    }
}
