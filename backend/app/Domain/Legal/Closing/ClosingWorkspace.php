<?php

declare(strict_types=1);

namespace App\Domain\Legal\Closing;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalGate;
use App\Models\Approval;
use App\Models\ClosingBlocker;
use App\Models\ClosingChecklistItem;
use App\Models\ClosingPeriod;
use App\Models\Company;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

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

    public function __construct(
        private readonly CompanyContext $companies,
        private readonly ApprovalGate $approvals,
        // No default: one would be a readiness that has checked nothing, and the container would
        // use it without a word.
        private readonly ClosingReadiness $readiness,
        private readonly AuditLogger $audit = new AuditLogger,
    ) {}

    /**
     * Open the close of the period containing `$asOf`, for this company and scope.
     *
     * Idempotent by the unique index: opening a period that already exists returns the existing row
     * rather than a second one. Two rows for one November would be two checklists and two review
     * chains for one close, and the second is the one nobody looks at.
     *
     * @return array{0: ClosingPeriod|null, 1: list<string>}
     */
    public function open(Company $company, string $scope, CarbonImmutable $asOf, User $by): array
    {
        if (! $this->companies->isGranted((int) $company->id)) {
            // Deliberately the same key whichever grant is missing. Distinguishing "you do not hold
            // this company" from "you do not hold the permission" is itself a disclosure, and the
            // pattern is the one §29 asks for and the entity directory already follows.
            return [null, ['unknown:company']];
        }

        if (! ClosingScope::exists($scope)) {
            return [null, ['unknown:scope']];
        }

        $anchor = FiscalAnchor::for($company, $asOf);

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

        $existing = ClosingPeriod::query()
            ->where('company_id', '=', $company->id)
            ->where('scope', '=', $scope)
            ->whereDate('period_start', '=', $bounds['start']->toDateString())
            ->first();

        if ($existing instanceof ClosingPeriod) {
            return [$existing, []];
        }

        /** @var ClosingPeriod $period */
        $period = ClosingPeriod::query()->create([
            'company_id' => $company->id,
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
        ]);

        $this->audit->log(self::OPENED, $period, [
            'scope' => $scope,
            'period_start' => $bounds['start']->toDateString(),
            'period_end' => $bounds['end']->toDateString(),
            'label' => $bounds['label'],
        ], actor: $by, companyId: (int) $company->id);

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
        $problems = $this->writable($period);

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

        /** @var ClosingChecklistItem $row */
        $row = ClosingChecklistItem::query()->updateOrCreate(
            ['closing_period_id' => $period->id, 'item_key' => $itemKey],
            [
                'company_id' => $period->company_id,
                'completed_by' => $by->id,
                'completed_at' => now(),
                'evidence_reference' => $evidenceReference,
                'note' => $note,
            ],
        );

        $this->audit->log(self::ITEM_COMPLETED, $row, [
            'closing_period_id' => (int) $period->id,
            'item_key' => $itemKey,
        ], actor: $by, companyId: (int) $period->company_id);

        $this->advance($period, $by);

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
        $problems = $this->writable($period);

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
        ], actor: $by, companyId: (int) $period->company_id);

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
     * @param  array<string, mixed>  $attributes
     * @return array{0: ClosingBlocker|null, 1: list<string>}
     */
    public function raise(ClosingPeriod $period, array $attributes, User $by): array
    {
        $problems = $this->writable($period);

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

        if ($problems !== []) {
            return [null, $problems];
        }

        /** @var ClosingBlocker $row */
        $row = ClosingBlocker::query()->create([
            'company_id' => $period->company_id,
            'closing_period_id' => $period->id,
            'subject' => trim((string) $attributes['subject']),
            'subject_ar' => trim((string) $attributes['subject_ar']),
            'affects' => trim((string) $attributes['affects']),
            'affects_ar' => trim((string) $attributes['affects_ar']),
            'requested_from' => $attributes['requested_from'] ?? null,
            'due_on' => $due,
            'status' => ClosingBlocker::OPEN,
            // Blocking unless somebody deliberately says otherwise. R12.7 wants an unanswered
            // blocking entry to hold readiness back, so the safe reading is the default.
            'blocking' => array_key_exists('blocking', $attributes) ? (bool) $attributes['blocking'] : true,
            'raised_by' => $by->id,
            'raised_at' => now(),
        ]);

        $this->audit->log(self::MISSING_DATA_RAISED, $row, [
            'closing_period_id' => (int) $period->id,
            'blocking' => (bool) $row->blocking,
        ], actor: $by, companyId: (int) $period->company_id);

        $this->advance($period, $by);

        return [$row, []];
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
     * @return array{0: ClosingBlocker|null, 1: list<string>}
     */
    public function settle(ClosingBlocker $blocker, string $status, User $by, ?string $answer = null): array
    {
        $period = $blocker->period;

        if (! $period instanceof ClosingPeriod) {
            return [null, ['unknown:closing_period']];
        }

        $problems = $this->writable($period);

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

        $blocker->forceFill([
            'status' => $status,
            'answered_by' => $by->id,
            'answered_at' => now(),
            'answer' => $status === ClosingBlocker::ANSWERED ? trim((string) $answer) : $answer,
        ])->save();

        $this->audit->log(self::MISSING_DATA_ANSWERED, $blocker, [
            'closing_period_id' => (int) $period->id,
            'status' => $status,
        ], actor: $by, companyId: (int) $period->company_id);

        return [$blocker->fresh(), []];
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
     * the write side.
     *
     * @return array{0: Approval|null, 1: list<string>}
     */
    public function requestStage(ClosingPeriod $period, string $operation, User $by): array
    {
        $problems = [];

        if (! $this->companies->isGranted((int) $period->company_id)) {
            $problems[] = 'unknown:company';
        }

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

            if ($predecessor !== null && ! $this->standsFor($period, $predecessor, $fingerprint)) {
                /*
                 * R12.1's ordered stages, and R12.11's "a review recorded against one period state
                 * does not survive a change to that state". The review must be standing *against
                 * this fingerprint* — a review of an earlier state is not a review of this one.
                 */
                $problems[] = 'review_not_standing';
            }
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        $payload = $this->payloadFor($period, $readiness);
        $digest = ApprovalDigest::of($payload);

        // One request waiting per stage. An older one describes a period that has moved since, and
        // leaving it there would let somebody decide on a state nobody can see any more.
        foreach ($this->waiting($period, $operation) as $stale) {
            if ($stale->payload_digest !== $digest) {
                $this->approvals->supersede((int) $stale->id, $by, 'closing_period_changed');
            }
        }

        [$approval, $gateProblems] = $this->approvals->request(
            operation: $operation,
            by: $by,
            payload: $payload,
            companyId: (int) $period->company_id,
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
        ], actor: $by, companyId: (int) $period->company_id);

        return [$approval, []];
    }

    /**
     * Move the period's lifecycle state by hand.
     *
     * Only declared transitions, and a move to the state it is already in is refused rather than
     * ignored: a no-op accepted as a transition is a success a caller can act on, and the audit
     * entry would say a period moved when nothing did.
     *
     * @return array{0: ClosingPeriod|null, 1: list<string>}
     */
    public function moveTo(ClosingPeriod $period, string $state, User $by): array
    {
        $problems = [];

        if (! $this->companies->isGranted((int) $period->company_id)) {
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
        if ($state === ClosingLifecycle::APPROVED) {
            $readiness = $this->readiness->for($period);

            if (! $this->standsFor($period, ClosingApproval::APPROVE, (string) $readiness['source_fingerprint'])) {
                $problems[] = 'approval_not_standing';
            }
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        $from = (string) $period->status;

        $period->forceFill(['status' => $state])->save();

        $this->audit->log(self::STATE_MOVED, $period, [
            'from' => $from,
            'to' => $state,
        ], actor: $by, companyId: (int) $period->company_id);

        return [$period->fresh(), []];
    }

    /**
     * Reopen an approved period — R12.13.
     *
     * The approvals that rested on it are **kept and marked**, never deleted: §12 says so in as
     * many words, and a deleted approval would erase the fact that somebody signed this close off
     * before it was unpicked. What invalidates them is the fingerprint, which `reopened_at` is part
     * of — so the standing approval stops binding the current state the moment this row is saved,
     * and {@see ClosingReadiness} reports it as `approval_invalidated` rather than as never
     * approved.
     *
     * The pending ones are a different case and are superseded explicitly: a request still waiting
     * describes a period that no longer exists, and leaving it pending would let a decider approve
     * a description of something nobody can see.
     *
     * @return array{0: ClosingPeriod|null, 1: list<string>}
     */
    public function reopen(ClosingPeriod $period, User $by, string $reason): array
    {
        $problems = [];

        if (! $this->companies->isGranted((int) $period->company_id)) {
            $problems[] = 'unknown:company';
        }

        if (! ClosingLifecycle::may((string) $period->status, ClosingLifecycle::REOPENED)) {
            $problems[] = 'cannot_move:'.$period->status.':'.ClosingLifecycle::REOPENED;
        }

        if (trim($reason) === '') {
            $problems[] = 'missing:reason';
        }

        if (! $by->is_owner && ! $by->hasPermission(Permissions::LEGAL_APPROVE_ACTIONS)) {
            // Undoing a sign-off costs what making it cost. A reopening that cost less than the
            // approval would make the approval worth less than it looks.
            $problems[] = 'not_permitted';
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        $superseded = [];

        DB::transaction(function () use ($period, $by, $reason, &$superseded): void {
            $period->forceFill([
                'status' => ClosingLifecycle::REOPENED,
                'reopened_by' => $by->id,
                'reopened_at' => now(),
                'reopen_reason' => trim($reason),
            ])->save();

            foreach ($this->waiting($period) as $row) {
                $this->approvals->supersede((int) $row->id, $by, 'closing_period_reopened');
                $superseded[] = (int) $row->id;
            }
        });

        $this->audit->log(self::REOPENED, $period, [
            'reason' => trim($reason),
            'superseded_approvals' => $superseded,
        ], actor: $by, companyId: (int) $period->company_id);

        return [$period->fresh(), []];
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
     * @return array<string, mixed>
     */
    private function payloadFor(ClosingPeriod $period, array $readiness): array
    {
        /** @var array<string, mixed> $methodology */
        $methodology = $readiness['how_this_was_measured'];

        return [
            'closing_period_id' => (int) $period->id,
            'company_id' => (int) $period->company_id,
            'scope' => (string) $period->scope,
            'label' => (string) $period->label,
            'period_start' => $period->period_start?->toDateString(),
            'period_end' => $period->period_end?->toDateString(),
            'readiness_state' => (string) $readiness['state'],
            'source_fingerprint' => (string) $readiness['source_fingerprint'],
            'blocking_checklist_items' => (int) $methodology['blocking_checklist_items'],
            'blocking_checklist_items_complete' => (int) $methodology['blocking_checklist_items_complete'],
            'missing_data_entries_open' => (int) $methodology['missing_data_entries_open'],
            'reconciliation_checks_run' => (int) $methodology['reconciliation_checks_run'],
            'reasons_holding_the_close' => (int) $methodology['reasons_holding_the_close'],
            // Carried into the approval payload so the sentence is part of what was approved,
            // rather than something a screen said at the time and a stored record does not hold.
            'disclaimer' => ClosingReadiness::disclaimer()['en'],
        ];
    }

    /**
     * The requests about this period nobody has decided yet.
     *
     * @return list<Approval>
     */
    private function waiting(ClosingPeriod $period, ?string $operation = null): array
    {
        return Approval::query()
            ->forSubject($period->approvalSubjectType(), (int) $period->id)
            ->when($operation !== null, static fn ($query) => $query->forOperation((string) $operation))
            ->pending()
            ->get()
            ->all();
    }

    /**
     * Is a stage approved and still bound to this exact state?
     *
     * `subject_version` carries the fingerprint the stage was raised against, so this is a
     * comparison rather than a recomputation — and a review of an earlier state is visibly not a
     * review of this one.
     */
    private function standsFor(ClosingPeriod $period, string $operation, string $fingerprint): bool
    {
        return Approval::query()
            ->forOperation($operation)
            ->forSubject($period->approvalSubjectType(), (int) $period->id)
            ->approved()
            ->where('subject_version', '=', $fingerprint)
            ->exists();
    }

    /**
     * The problems common to every write against a period.
     *
     * An approved period is read-only. Recording work against a close somebody has signed off would
     * change the thing the approval describes while the approval still read as current — the
     * approval would be invalidated by the digest, which is right, but the owner would be left with
     * a signed close that silently stopped being signed. Reopen it first, which is an act with a
     * reason and an audit entry.
     *
     * @return list<string>
     */
    private function writable(ClosingPeriod $period): array
    {
        $problems = [];

        if (! $this->companies->isGranted((int) $period->company_id)) {
            $problems[] = 'unknown:company';
        }

        if ($period->isApproved()) {
            $problems[] = 'period_is_approved';
        }

        return $problems;
    }

    /**
     * Move `open` to `in_progress` the first time anything is recorded.
     *
     * Not a transition a caller asks for: R12.2's `in_progress` means *somebody has started*, and
     * the only honest moment to record that is when they do. Failure is swallowed deliberately —
     * the work is recorded either way, and a lifecycle nicety must not roll back a completion.
     */
    private function advance(ClosingPeriod $period, User $by): void
    {
        if ((string) $period->status !== ClosingLifecycle::OPEN) {
            return;
        }

        $this->moveTo($period, ClosingLifecycle::IN_PROGRESS, $by);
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
