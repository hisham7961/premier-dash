<?php

declare(strict_types=1);

namespace App\Domain\Legal\Closing;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Book;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Work\TaskBoard;
use App\Domain\Legal\Work\TaskTrail;
use App\Domain\Support\HeldRow;
use App\Models\Approval;
use App\Models\ClosingBlocker;
use App\Models\ClosingChecklistItem;
use App\Models\ClosingPeriod;
use App\Models\Company;
use App\Models\LegalAdviceRequest;
use App\Models\LegalEntity;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Opening a close, working through it, and signing it off — V4 §12 R12.2, R12.3, R12.7, R12.11,
 * R12.12, R12.13, R12.23.
 *
 * Every method returns `[$row, $problems]` — the row on success, or null with a list of stable
 * machine keys. That is the shape `LegalEntityDirectory` (in `Domain\Legal`) established and
 * `ApprovalGate` (in `Domain\Approvals`) repeats, and the controllers already know how to turn a
 * key like `unknown:scope` into a status code and a sentence.
 *
 * ## The scope checks are here, beside the write
 *
 * A request body naming a company id is a request, not an authority. The only thing that knows
 * which companies a reader holds is the context the middleware resolved, so `isGranted()` is asked
 * in this class rather than in a controller — where no route can be added that forgets it. §29 asks
 * for isolation to be structural and `PlanningAssumptionLog` (in `Domain\Intelligence\CashFlow`)
 * records the same argument for itself.
 *
 * ## Nothing here writes to Odoo
 *
 * Opening, closing, approving and reopening a period are records in this database about this
 * platform's own process. No period lock is pushed to the accounting source, no journal is closed
 * and no entry is posted. §35 keeps Odoo strictly read-only, and a closing workspace is exactly the
 * feature somebody would be tempted to make write — which is why it is said here and in the
 * migration rather than assumed.
 *
 * ## The two stages are ordered, and the gate is shared
 *
 * {@see ClosingApproval} declares that an approval may not be raised before a review is standing.
 * The raising, deciding, expiring and digest-checking are all `ApprovalGate`'s; this class supplies
 * the subject, the payload and the order. §2 forbids a second workflow engine, and R12.1 asks for
 * one primitive the closing workspace and the existing decision logs can both use.
 *
 * ## Doing some of the work makes somebody a preparer
 *
 * Every act here that is work on the period puts whoever did it on its list of preparers, and is
 * refused to whoever reviews or approves it ({@see ClosingGuard::worked()}). Sending the period to a
 * reviewer is part of preparing it. Asking for the approval is not, because the approval refuses
 * whoever asked for it by itself.
 */
final class ClosingWorkspace
{
    public const OPENED = 'legal.closing_period_opened';

    public const ITEM_COMPLETED = 'legal.closing_item_completed';

    public const MISSING_DATA_RAISED = 'legal.closing_missing_data_raised';

    public const MISSING_DATA_ANSWERED = 'legal.closing_missing_data_answered';

    public const STAGE_REQUESTED = 'legal.closing_stage_requested';

    public const REOPENED = 'legal.closing_period_reopened';

    public const STATE_MOVED = 'legal.closing_state_moved';

    /** The approval stopped describing the period because the figures moved. Nobody did it. */
    public const APPROVAL_LAPSED = 'legal.closing_approval_lapsed';

    private readonly ClosingGuard $guard;

    public function __construct(
        private readonly CompanyContext $companies,
        private readonly ApprovalGate $approvals,
        // No default: one would be a readiness that has checked nothing, and the container would
        // use it without a word.
        private readonly ClosingReadiness $readiness,
        private readonly ClosingSnapshot $snapshots,
        private readonly TaskBoard $board,
        private readonly TaskTrail $tasks,
        private readonly AuditLogger $audit = new AuditLogger,
    ) {
        $this->guard = new ClosingGuard($companies, $readiness);
    }

    /**
     * Open the close of the period containing `$asOf`, for these books and scope: an Odoo company's, or
     * the own books of a legal entity that has none.
     *
     * Idempotent by the unique index: opening a period that already exists returns the existing row
     * rather than a second one. Two rows for one November would be two checklists and two review
     * chains for one close, and the second is the one nobody looks at.
     *
     * @return array{0: ClosingPeriod|null, 1: list<string>}
     */
    public function open(Book|Company $book, string $scope, CarbonImmutable $asOf, User $by): array
    {
        $book = $book instanceof Company ? Book::ofCompany($book) : $book;

        if (! $book->isHeld()) {
            // The same key as for a company that does not exist. To say that it is there and not
            // theirs is itself a disclosure, and the entity directory follows the same rule.
            return [null, ['unknown:company']];
        }

        // Asked for these books and not on the road here: a permission given for one company opens the
        // close of that one, whichever others its holder is looking at.
        if (! CompanyAuthority::holdsAt($by, Permissions::LEGAL_PREPARE_CLOSING, $book)) {
            return [null, ['not_a_preparer']];
        }

        $notTheirs = $book->isOwn() ? $this->whyNotOwnBooks((int) $book->entityId) : null;

        if ($notTheirs !== null) {
            return [null, [$notTheirs]];
        }

        if (! ClosingScope::exists($scope)) {
            return [null, ['unknown:scope']];
        }

        $anchor = FiscalAnchor::of($book, $asOf);

        if ($anchor === null && ClosingScope::needsAnAnchor($scope)) {
            /*
             * No calendar fallback. §1 forbids inventing the date an obligation starts, and a fiscal
             * year assumed to open in January is that invention with a close and a filing deadline
             * hanging off it. The key names the fact that is missing so the owner is told what to
             * record rather than handed a span nobody chose.
             */
            return [null, ['missing:fiscal_period_fact']];
        }

        $bounds = ClosingScope::containing($scope, $asOf, $anchor);

        if ($bounds === null) {
            return [null, ['unresolvable:period']];
        }

        $existing = $book->narrow(ClosingPeriod::query())
            ->where('scope', '=', $scope)
            ->whereDate('period_start', '=', $bounds['start']->toDateString())
            ->first();

        if ($existing instanceof ClosingPeriod) {
            return [$existing, []];
        }

        /** @var ClosingPeriod $period */
        $period = ClosingPeriod::query()->create([
            ...$book->columns(),
            'scope' => $scope,
            'period_start' => $bounds['start']->toDateString(),
            'period_end' => $bounds['end']->toDateString(),
            // Pinned, not recomputed later. A fiscal fact superseded next year must not silently
            // re-span a period somebody has already reviewed.
            'fiscal_year_start_month' => $anchor?->month,
            'fiscal_year_start_day' => $anchor?->day,
            'label' => $bounds['label'],
            'status' => ClosingLifecycle::OPEN,
            'opened_by' => $by->id,
            'opened_at' => now(),
            'prepared_by' => [(int) $by->id],
        ]);

        $this->audit->log(self::OPENED, $period, [
            'scope' => $scope,
            'period_start' => $bounds['start']->toDateString(),
            'period_end' => $bounds['end']->toDateString(),
            'label' => $bounds['label'],
        ], actor: $by, companyId: $book->companyId);

        return [$period, []];
    }

    /**
     * Record that a declared checklist item was done.
     *
     * The key must be one the registry declares *for this scope*: an annual item recorded against a
     * monthly close would make the monthly close ask for evidence it never asked for, and would then
     * be invisible on the screen that lists the month's items.
     *
     * @return array{0: ClosingChecklistItem|null, 1: list<string>}
     */
    public function complete(
        ClosingPeriod $period,
        string $itemKey,
        User $by,
        ?string $evidenceReference = null,
        ?string $note = null,
    ): array {
        $problems = $this->guard->problemsWriting($period, $by);

        $definition = ChecklistRegistry::get($itemKey);

        if ($definition === null || ! $definition->appliesTo((string) $period->scope)) {
            $problems[] = 'unknown:item_key';
        }

        if ($definition !== null && ! ChecklistRegistry::mayComplete($by, $definition)) {
            // The item's own permission. A close must not be a cheaper address for a disclosure
            // that is gated elsewhere — the bank item costs what a bank balance costs on every
            // other screen.
            $problems[] = 'not_permitted';
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        if ($definition->check !== null && $this->readiness->isHeld($period, $itemKey)) {
            return [null, ['held_by_a_check']];
        }

        /** @var ClosingChecklistItem $row */
        $row = ClosingChecklistItem::query()->updateOrCreate(
            ['closing_period_id' => $period->id, 'item_key' => $itemKey],
            [
                ...$period->book()->columns(),
                'completed_by' => $by->id,
                'completed_at' => now(),
                'evidence_reference' => $evidenceReference,
                'note' => $note,
            ],
        );

        $this->audit->log(self::ITEM_COMPLETED, $row, [
            'closing_period_id' => (int) $period->id,
            'item_key' => $itemKey,
            ...$this->guard->worked($period, $by),
        ], actor: $by, companyId: $period->book()->companyId);

        return [$row, []];
    }

    /**
     * Take a completion back.
     *
     * Deleting the row rather than flagging it, because the row *is* the claim that the item was
     * done and a withdrawn claim is not a claim. What survives is the audit entry, which is where a
     * reader looks for "who said this was done and who took it back". Un-completing a blocking item
     * returns the period to blocked, and the digest change invalidates any approval that rested on
     * it — which is the half of R12.13 that is not about reopening.
     *
     * @return array{0: bool, 1: list<string>}
     */
    public function uncomplete(ClosingPeriod $period, string $itemKey, User $by): array
    {
        $problems = $this->guard->problemsWriting($period, $by);

        $definition = ChecklistRegistry::get($itemKey);

        if ($definition !== null && ! ChecklistRegistry::mayComplete($by, $definition)) {
            $problems[] = 'not_permitted';
        }

        if ($problems !== []) {
            return [false, $problems];
        }

        $row = ClosingChecklistItem::query()
            ->where('closing_period_id', '=', $period->id)
            ->where('item_key', '=', $itemKey)
            ->first();

        if (! $row instanceof ClosingChecklistItem) {
            return [false, ['unknown:completion']];
        }

        $this->audit->log(self::ITEM_COMPLETED.'_withdrawn', $row, [
            'closing_period_id' => (int) $period->id,
            'item_key' => $itemKey,
            ...$this->guard->worked($period, $by),
        ], actor: $by, companyId: $period->book()->companyId);

        $row->delete();

        return [true, []];
    }

    /**
     * Raise an entry in the register of what the accountant does not have.
     *
     * No amount is taken, because the table holds none. The one thing nobody can state about data
     * they do not hold is its value, and a nullable amount here would be filled with nought by the
     * first screen that wanted a total.
     *
     * Asked of a colleague (`asked_of`) it is work on their list from that moment, with its day. A bank
     * or anybody else without an account here is named in words (`requested_from`).
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: ClosingBlocker|null, 1: list<string>}
     */
    public function raise(ClosingPeriod $period, array $attributes, User $by): array
    {
        $problems = $this->guard->problemsWriting($period, $by);

        foreach (['subject', 'subject_ar', 'affects', 'affects_ar'] as $field) {
            $value = $attributes[$field] ?? null;

            if (! is_string($value) || trim($value) === '') {
                // Both languages, both required, for the reason the risk register gives: a register
                // half of whose rows the owner cannot read is one they cannot use.
                $problems[] = 'missing:'.$field;
            }
        }

        $due = $attributes['due_on'] ?? null;

        if ($due !== null && ! is_string($due)) {
            $problems[] = 'invalid:due_on';
        }

        $named = trim((string) ($attributes['requested_from'] ?? ''));
        $colleague = ($attributes['asked_of'] ?? null) === null ? null : User::query()->find((int) $attributes['asked_of']);

        if (($attributes['asked_of'] ?? null) !== null) {
            $problems = [...$problems, ...($named === '' ? InformationAsked::whyNotOf($period, $colleague) : ['asked_of_two'])];
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        $row = DB::transaction(function () use ($period, $attributes, $named, $colleague, $due, $by): ClosingBlocker {
            /** @var ClosingBlocker $row */
            $row = ClosingBlocker::query()->create([
                ...$period->book()->columns(),
                'closing_period_id' => $period->id,
                'subject' => trim((string) $attributes['subject']),
                'subject_ar' => trim((string) $attributes['subject_ar']),
                'affects' => trim((string) $attributes['affects']),
                'affects_ar' => trim((string) $attributes['affects_ar']),
                'requested_from' => $named === '' ? null : $named,
                'due_on' => $due,
                'status' => ClosingBlocker::OPEN,
                // Blocking unless somebody deliberately says otherwise. R12.7 wants an unanswered
                // blocking entry to hold readiness back, so the safe reading is the default.
                'blocking' => array_key_exists('blocking', $attributes) ? (bool) $attributes['blocking'] : true,
                'raised_by' => $by->id,
                'raised_at' => now(),
            ]);

            if ($colleague !== null) {
                [$task, $refused] = $this->board->openFor($row, Task::CLOSING_INFORMATION, [
                    'title' => $row->subject,
                    'target_on' => $due,
                ], $by, $colleague);

                // Asked about above, so a refusal here is a fault and takes the entry with it.
                $this->tasks->opened($task ?? throw new LogicException(implode(' ', $refused)), $by, ['closing_period_id' => (int) $period->id]);
            }

            $this->audit->log(self::MISSING_DATA_RAISED, $row, [
                'closing_period_id' => (int) $period->id,
                'blocking' => (bool) $row->blocking,
                ...($colleague === null ? [] : ['asked_of' => (int) $colleague->id]),
                ...$this->guard->worked($period, $by),
            ], actor: $by, companyId: $period->book()->companyId);

            return $row;
        });

        return [$row, []];
    }

    /**
     * Say that the close waits for something an adviser from outside asked for. Nobody asks for it a
     * second time: it stays a question of theirs, and is answered where it was asked.
     *
     * @return list<string>
     */
    public function awaitRequest(ClosingPeriod $period, LegalAdviceRequest $request, User $by): array
    {
        $tied = $request->closing_period_id === null ? null : (int) $request->closing_period_id;
        $problems = array_keys(array_filter([
            'request_not_open' => ! $request->isOpen(),
            'request_of_another_closing' => $tied !== null && $tied !== (int) $period->id,
        ]));
        $problems = [...$this->guard->problemsWriting($period, $by), ...$problems];

        if ($problems !== [] || $tied !== null) {
            return $problems;
        }

        $this->tie($period, $request, $by, AdviceAwaited::TIED);

        return [];
    }

    /**
     * Say that it does not wait for it after all. That is for whoever in the business said so. What an
     * adviser needs for a closing by their own word is answered, or two approvers go on without it.
     *
     * @return list<string>
     */
    public function awaitNoLonger(ClosingPeriod $period, LegalAdviceRequest $request, User $by): array
    {
        $problems = [...$this->guard->problemsWriting($period, $by), ...array_keys(array_filter([
            'request_not_open' => ! $request->isOpen(),
            'named_by_the_adviser' => AdviceAwaited::namedByTheAdviser($request),
        ]))];

        if ($problems === []) {
            $this->tie($period, $request, $by, AdviceAwaited::UNTIED);
        }

        return $problems;
    }

    private function tie(ClosingPeriod $period, LegalAdviceRequest $request, User $by, string $act): void
    {
        DB::transaction(function () use ($period, $request, $by, $act): void {
            $tied = $act === AdviceAwaited::TIED;
            $request->forceFill(['closing_period_id' => $tied ? $period->id : null, 'closing_tied_by' => $tied ? $by->id : null])->save();

            $this->audit->log($act, $request, [
                'closing_period_id' => (int) $period->id,
                // Whose question it is, for the history of the period. What it says stays with the question.
                'asked_by' => (int) $request->asked_by,
                ...$this->guard->worked($period, $by),
            ], actor: $by, companyId: $period->book()->companyId);
        });
    }

    /**
     * Record that the missing data arrived, or that the entry should not have been raised.
     *
     * `withdrawn` and `answered` are two outcomes and not one. Answering says the data came and the
     * CHECK constraint insists the row name who said so and what they said; withdrawing says the
     * entry was a mistake. A single "resolved" status covering both is how a blocking entry gets
     * cleared with nothing behind it, which is precisely the move that turns a blocked close into a
     * ready one.
     *
     * Whoever was asked may answer without the permission to prepare the period. From then on they are
     * among those who prepared it, as everybody is who adds something to it.
     *
     * @return array{0: ClosingBlocker|null, 1: list<string>}
     */
    public function settle(ClosingBlocker $blocker, string $status, User $by, ?string $answer = null): array
    {
        $period = $blocker->period;

        if (! $period instanceof ClosingPeriod) {
            return [null, ['unknown:closing_period']];
        }

        $work = InformationAsked::waitingFor($blocker);

        if (! InformationAsked::maySettle($period, $work, $by, $status)) {
            return [null, ['not_a_preparer']];
        }

        $problems = $this->guard->problemsWriting($period, $by);

        if (! in_array($status, [ClosingBlocker::ANSWERED, ClosingBlocker::WITHDRAWN], true)) {
            $problems[] = 'unknown:status';
        }

        if ($blocker->status !== ClosingBlocker::OPEN) {
            $problems[] = 'not_open';
        }

        if ($status === ClosingBlocker::ANSWERED && (! is_string($answer) || trim($answer) === '')) {
            $problems[] = 'missing:answer';
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        DB::transaction(function () use ($blocker, $period, $work, $status, $answer, $by): void {
            $blocker->forceFill([
                'status' => $status,
                'answered_by' => $by->id,
                'answered_at' => now(),
                'answer' => $status === ClosingBlocker::ANSWERED ? trim((string) $answer) : $answer,
            ])->save();

            if ($work !== null) {
                $this->endWork($work, $status === ClosingBlocker::ANSWERED ? Task::DONE : Task::CANCELLED, $by);
            }

            $this->audit->log(self::MISSING_DATA_ANSWERED, $blocker, [
                'closing_period_id' => (int) $period->id,
                'status' => $status,
                ...$this->guard->worked($period, $by),
            ], actor: $by, companyId: $period->book()->companyId);
        });

        return [$blocker->fresh(), []];
    }

    /** It leaves the list of whoever had it in the same act. Done by whoever answered, who may be somebody else. */
    private function endWork(Task $work, string $state, User $by): void
    {
        $before = $this->tasks->of($work);
        [$ended, $refused] = $this->board->move($work, $state, $by);

        if ($ended === null || $refused !== []) {
            throw new LogicException(implode(' ', $refused));
        }

        $this->tasks->changed($ended, $before, $by);
    }

    /**
     * Raise a review or an approval against the period as it stands now.
     *
     * The payload is the readiness, and its digest is {@see ClosingReadiness::fingerprint()}: the
     * approval binds to the exact state the decider will be shown, so a figure moving or an item
     * being un-completed between the request and the decision makes `ApprovalGate` refuse the
     * decision rather than record it against something that changed.
     *
     * A period that is still blocked may not be sent for approval. It *may* be sent for review —
     * that is the point of a review, and §12's own flow has an accountant look at a close that is
     * not finished. What a blocked period may not do is reach approval, which is R12.16 read from
     * the write side. Asking for a review puts the period in review.
     *
     * The figures are stored first and their digest is part of what the decider is shown, so what
     * was signed can be read back later exactly as it was.
     *
     * @return array{0: Approval|null, 1: list<string>}
     */
    public function requestStage(ClosingPeriod $period, string $operation, User $by): array
    {
        $handsItIn = $operation === ClosingApproval::REVIEW;
        $problems = $this->guard->problemsWriting($period, $handsItIn ? $by : null);

        if (! ClosingApproval::isAStage($operation)) {
            $problems[] = 'unknown:operation';
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        $readiness = $this->readiness->for($period);
        $fingerprint = (string) $readiness['source_fingerprint'];

        if ($operation === ClosingApproval::APPROVE) {
            if ($readiness['holding_the_close'] !== []) {
                // Named, so the client can list exactly what is in the way rather than saying "not
                // ready" and leaving the owner to guess.
                $problems[] = 'blocked';
            }

            if (! in_array((string) $period->status, ClosingLifecycle::approvable(), true)) {
                $problems[] = 'not_in_review';
            }

            $predecessor = ClosingApproval::predecessorOf($operation);

            if ($predecessor !== null && ! ClosingApproval::standsFor($period, $predecessor, $fingerprint)) {
                /*
                 * R12.1's ordered stages, and R12.11's "a review recorded against one period state
                 * does not survive a change to that state". The review must be standing *against
                 * this fingerprint* — a review of an earlier state is not a review of this one.
                 */
                $problems[] = 'review_not_standing';
            }

            if (ClosingApproval::waitingOn($period, ClosingApproval::COUNTERSIGN)?->subject_version === $fingerprint) {
                $problems[] = 'second_signature_waiting';
            }
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        $figures = $this->snapshots->take($period, $readiness, $by);
        $payload = $this->payloadFor($period, $operation, $readiness, (string) $figures->payload_digest);
        $digest = ApprovalDigest::of($payload);

        // One request waiting per stage. An older one describes a period that has moved since, and
        // leaving it there would let somebody decide on a state nobody can see any more. The same goes
        // for a second signature on figures that moved, and for opening again what is not signed.
        foreach ($this->waiting($period) as $stale) {
            $isOver = $stale->operation === $operation
                ? $stale->payload_digest !== $digest
                : $stale->subject_version !== $fingerprint || ClosingApproval::subjectOf($stale) === ClosingApproval::REOPEN;

            if ($isOver) {
                $this->approvals->supersede((int) $stale->id, $by, 'closing_period_changed');
            }
        }

        [$approval, $gateProblems] = $this->approvals->request(
            operation: $operation,
            by: $by,
            payload: $payload,
            companyId: $period->book()->companyId,
            legalEntityId: $period->book()->entityId,
            subjectType: $period->approvalSubjectType(),
            subjectId: (int) $period->id,
            subjectVersion: $fingerprint,
            idempotencyKey: 'closing:'.$period->id.':'.$operation.':'.$digest,
        );

        if ($approval === null) {
            return [null, $gateProblems];
        }

        $this->rememberFingerprint($period, $fingerprint);

        $this->audit->log(self::STAGE_REQUESTED, $period, [
            'operation' => $operation,
            'approval_id' => (int) $approval->id,
            'source_fingerprint' => $fingerprint,
            ...($handsItIn
                ? $this->guard->worked($period, $by, ClosingLifecycle::IN_REVIEW)
                : $this->guard->carry($period, ClosingLifecycle::IN_REVIEW)),
        ], actor: $by, companyId: $period->book()->companyId);

        return [$approval, []];
    }

    /**
     * Move the period's lifecycle state by hand.
     *
     * Only declared transitions, and a move to the state it is already in is refused rather than
     * ignored: a no-op accepted as a transition is a success a caller can act on, and the audit
     * entry would say a period moved when nothing did. Granting the final approval already marks
     * the period approved, so nothing has to be moved by hand after it.
     *
     * @return array{0: ClosingPeriod|null, 1: list<string>}
     */
    public function moveTo(ClosingPeriod $period, string $state, User $by): array
    {
        $problems = [];

        if (! $period->book()->isHeld()) {
            $problems[] = 'unknown:company';
        }

        if (! ClosingLifecycle::exists($state)) {
            $problems[] = 'unknown:state';
        } elseif (! ClosingLifecycle::may((string) $period->status, $state)) {
            $problems[] = 'cannot_move:'.$period->status.':'.$state;
        }

        // Reopening is its own act with its own reason, so it is refused here rather than allowed
        // through a generic state change that would leave `reopen_reason` null — which the CHECK
        // constraint refuses anyway, as a 500 instead of a named problem.
        if ($state === ClosingLifecycle::REOPENED) {
            $problems[] = 'reopen_is_its_own_act';
        }

        /*
         * A period may not be *marked* approved without an approval actually standing against the
         * state it is now in. Without this the lifecycle column would be a second, cheaper way to
         * say a close was signed off — a status anybody holding the obligation key could set, next
         * to an approval row nobody had decided. The digest is what ties the two together: an
         * approval raised against an earlier state does not authorise this one.
         */
        if ($state === ClosingLifecycle::APPROVED && ! $this->readiness->approvalStillStands($period)) {
            $problems[] = 'approval_not_standing';
        }

        // Moving it along is something whoever works on it does.
        if (($notTheirs = ClosingDuties::whyNotPrepare($period, $by)) !== null) {
            $problems[] = $notTheirs;
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        return DB::transaction(function () use ($period, $state, $by): array {
            HeldRow::now($period);

            // Signed or moved by somebody else since it was read.
            if (! ClosingLifecycle::may((string) $period->status, $state)) {
                return [null, ['cannot_move:'.$period->status.':'.$state]];
            }

            $from = (string) $period->status;

            $period->forceFill(['status' => $state])->save();
            $this->guard->remember($period, $by);

            $this->audit->log(self::STATE_MOVED, $period, [
                'from' => $from,
                'to' => $state,
            ], actor: $by, companyId: $period->book()->companyId);

            return [$period->fresh(), []];
        });
    }

    /**
     * Return a signed period to review once its figures have moved.
     *
     * The approval itself is not touched. It keeps the digest it was given on, which is what shows
     * that it no longer describes the period.
     *
     * @return bool whether there was anything to return
     */
    public function lapse(ClosingPeriod $period): bool
    {
        if (! $period->isApproved() || $this->readiness->approvalStillStands($period)) {
            return false;
        }

        $this->audit->log(self::APPROVAL_LAPSED, $period, [
            'because' => 'the figures of the period changed after it was approved',
            ...$this->guard->carry($period),
        ], companyId: $period->book()->companyId);

        return true;
    }

    /**
     * The payload a decider is shown and an approval is bound to.
     *
     * Deliberately not the whole readiness object. `ApprovalDigest` refuses floats and objects, and
     * a payload carrying every sentence of every checklist label would be invalidated by a typo
     * fixed in a translation — which would silently unpick a signed-off close. What it carries is
     * the identity, the span, the digest of the state, and the counts; the digest itself is what
     * binds the detail.
     *
     * @param  array<string, mixed>  $readiness
     * @param  string  $figures  digest of the stored figures this was drawn from
     * @return array<string, mixed>
     */
    private function payloadFor(ClosingPeriod $period, string $operation, array $readiness, string $figures): array
    {
        /** @var array<string, mixed> $methodology */
        $methodology = $readiness['how_this_was_measured'];

        return [
            'closing_period_id' => (int) $period->id,
            ...$period->book()->named(),
            'scope' => (string) $period->scope,
            'label' => (string) $period->label,
            'period_start' => $period->period_start?->toDateString(),
            'period_end' => $period->period_end?->toDateString(),
            'readiness_state' => (string) $readiness['state'],
            'source_fingerprint' => (string) $readiness['source_fingerprint'],
            'figures_digest' => $figures,
            'blocking_checklist_items' => (int) $methodology['blocking_checklist_items'],
            'blocking_checklist_items_complete' => (int) $methodology['blocking_checklist_items_complete'],
            'missing_data_entries_open' => (int) $methodology['missing_data_entries_open'],
            'reconciliation_checks_run' => (int) $methodology['reconciliation_checks_run'],
            'findings_explained' => (int) $methodology['findings_explained'],
            'reasons_holding_the_close' => (int) $methodology['reasons_holding_the_close'],
            'accepted_as_missing' => (int) $methodology['accepted_as_missing'],
            'approvers' => ClosingApproval::approversFor($operation, $period),
            // Carried into the approval payload so the sentence is part of what was approved,
            // rather than something a screen said at the time and a stored record does not hold.
            'disclaimer' => ClosingReadiness::disclaimer()['en'],
        ];
    }

    /** Why this entity has no close over books of its own, or null where it has. */
    private function whyNotOwnBooks(int $entityId): ?string
    {
        $entity = LegalEntity::query()->find($entityId);

        return match (true) {
            $entity === null => 'unknown:company',
            $entity->isPlanned() => 'not_formed_yet',
            // One company's books are closed in one place, where they are read from.
            EntityBooks::verifiedCompanies($entity) !== [] => 'books_are_on_odoo',
            default => null,
        };
    }

    /**
     * The requests about this period nobody has decided yet.
     *
     * @return list<Approval>
     */
    private function waiting(ClosingPeriod $period): array
    {
        return Approval::query()
            ->forSubject($period->approvalSubjectType(), (int) $period->id)
            ->pending()
            ->get()
            ->all();
    }

    /**
     * Remember the fingerprint a stage was raised against, and when.
     *
     * Stored on the period so a reader can see *which* state the current chain is about without
     * recomputing it, and so a later session can tell a period whose figures have moved from one
     * nobody has measured. `source_fingerprint_at` travels with it because a digest with no time is
     * a digest nobody can say is stale.
     */
    private function rememberFingerprint(ClosingPeriod $period, string $fingerprint): void
    {
        $period->forceFill([
            'source_fingerprint' => $fingerprint,
            'source_fingerprint_at' => now(),
        ])->save();
    }
}
