<?php

declare(strict_types=1);

namespace App\Domain\Approvals;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\AuthorityCeiling;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Access\TwoPeople;
use App\Domain\Support\HeldRow;
use App\Models\Approval;
use App\Models\ApprovalEvent;
use App\Models\ConsolidationGroup;
use App\Models\Jurisdiction;
use App\Models\Scopes\ApprovalScope;
use App\Models\Scopes\ConsolidationScope;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Raising, deciding and spending an approval. Every transition in the system passes through here.
 *
 * Each method returns `[$row, $problems]` — the row on success, or null with a list of reasons —
 * which is the shape `LegalEntityDirectory` (in `Domain\Legal`) already uses and the controllers
 * already know how to turn into a status code. A reason is a stable machine key like
 * `already_consumed`, not a sentence, so a test can assert on it and a client can act on it.
 *
 * ## The checks, and why each one is here rather than in a controller
 *
 * A request body naming a company id is a request, not an authority. The only thing that knows
 * which companies a reader holds is the context the middleware resolved, so the scope checks live
 * in this class, beside the write, where no route can be added that forgets them. That is the same
 * argument `PlanningAssumptionLog` (in `Domain\Intelligence\CashFlow`) records for itself, and
 * V4 §29 asks for it by name: isolation is to be structural.
 *
 * Four of the checks exist because V4 §4 and §29 ask for them in particular:
 *
 * - **the digest** — "Bind approvals to exact immutable payload hashes; changes invalidate
 *   approval". Checked twice: once when the decider decides, against the digest they were shown,
 *   and once when the act is performed, against the payload actually about to be acted on. One
 *   check would leave the other half open.
 * - **expiry** — §29's "stale approvals". An approval that nobody acted on stops authorising.
 * - **single use** — §29's "approval replay" and "repeated external action attempts". The claim is
 *   a conditional UPDATE, so two concurrent submissions cannot both win it.
 * - **the second person** — dual control, for the operations the catalogue names: where a mistake is
 *   not recoverable by trying again, and for every figure of tax and every return. Everything else
 *   accepts one authorised human, because §4 asks for "an authorized human approval" in the
 *   singular. It is held against whoever asked and, where the module that owns the record says who
 *   prepared it ({@see NamesWhoPrepared}) or who gave an earlier step of it
 *   ({@see KeepsStepsApart}), against them as well. An account one of them made for the other, or a
 *   password they gave them, does not make a second person ({@see TwoPeople}).
 *
 * ## What this class deliberately does not do
 *
 * It does not perform the act. Approving a filing does not file it; approving a payment does not
 * pay it. §4 is explicit that approval "is necessary but not sufficient" and that it needs "a
 * supported separately authorized connector", and §29 is explicit that no legal workflow may write
 * to Odoo. So the gate grants authority and records that it was spent; the thing that acts is
 * elsewhere, and asks here first.
 */
final class ApprovalGate
{
    /** What each event is called on the audit trail, where the owner reads it beside everything else. */
    private const ON_THE_TRAIL = [
        ApprovalEvent::REQUESTED => 'legal.approval.requested',
        ApprovalEvent::APPROVED => 'legal.approval.granted',
        ApprovalEvent::REJECTED => 'legal.approval.refused',
        ApprovalEvent::WITHDRAWN => 'legal.approval.withdrawn',
        ApprovalEvent::SUPERSEDED => 'legal.approval.superseded',
        ApprovalEvent::CONSUMED => 'legal.approval.used',
        ApprovalEvent::REFUSED => 'legal.approval.decision_refused',
        ApprovalEvent::TAKEN_BACK => 'legal.approval.taken_back',
    ];

    public function __construct(
        private readonly CompanyContext $companies,
        private readonly LegalEntityContext $entities,
        private readonly DecisionRules $rules,
        private readonly AuditLogger $audit,
        private readonly DifferingDigests $differing,
    ) {}

    /**
     * Raise an approval request. It starts pending and authorises nothing.
     *
     * `$idempotencyKey` makes a retried request find the row it already raised instead of raising
     * a second one — §30 asks for idempotency keys, and a double-tapped button on a filing screen
     * is exactly the case. The key is unique only among *pending* rows, so once a request has been
     * decided the same key may name a new one; that is what makes it a request identifier rather
     * than a lock nobody can release.
     *
     * @param  array<array-key, mixed>  $payload
     * @return array{0: Approval|null, 1: list<string>}
     */
    public function request(
        string $operation,
        User $by,
        array $payload,
        ?int $companyId = null,
        ?int $legalEntityId = null,
        ?int $jurisdictionId = null,
        ?string $subjectType = null,
        ?int $subjectId = null,
        ?string $subjectVersion = null,
        ?string $recipient = null,
        ?string $note = null,
        ?string $idempotencyKey = null,
        ?int $consolidationGroupId = null,
        ?int $workforceOfficeId = null,
    ): array {
        $problems = [];

        if (! ApprovalOperation::exists($operation)) {
            $problems[] = 'unknown:operation';
        }

        if ($payload === []) {
            $problems[] = 'empty:payload';
        }

        if (count(array_filter([$companyId, $legalEntityId, $consolidationGroupId, $workforceOfficeId], is_int(...))) > 1) {
            // Two scopes would mean two answers to "who may see this", and the CHECK constraints
            // would refuse the row anyway. Refuse here, with a reason, rather than let PostgreSQL
            // raise an exception a caller cannot read.
            $problems[] = 'scope_mismatch';
        }

        if ($companyId !== null && ! $this->companies->isGranted($companyId)) {
            $problems[] = 'unknown:company';
        }

        if ($legalEntityId !== null && ! $this->entities->isGranted($legalEntityId)) {
            $problems[] = 'unknown:legal_entity';
        }

        // Every company of the group and not one of them, which is what being told of it takes too.
        if ($consolidationGroupId !== null
            && array_diff(ConsolidationGroup::query()->find($consolidationGroupId)?->companyIds() ?? [0], $this->companies->heldIds()) !== []) {
            $problems[] = 'unknown:consolidation_group';
        }

        // Whether whoever asks stands in the office of the group, also where an employee asks for them: its terms name
        // what it does, and not the doors of the group.
        if ($workforceOfficeId !== null && ! (app(AuthorityCeiling::class)->allows(Permissions::WORKFORCE_VIEW)
            && app(AuthorityCeiling::class)->ofTheirOwn(static fn (): bool => CompanyAuthority::holdsForAnOffice($by, Permissions::WORKFORCE_VIEW, $workforceOfficeId)))) {
            $problems[] = 'unknown:office';
        }

        if ($jurisdictionId !== null && ! Jurisdiction::query()->whereKey($jurisdictionId)->exists()) {
            $problems[] = 'unknown:jurisdiction';
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        $digest = ApprovalDigest::of($payload);

        $scopeKind = match (true) {
            $companyId !== null => Approval::SCOPE_COMPANY,
            $legalEntityId !== null => Approval::SCOPE_LEGAL_ENTITY,
            $consolidationGroupId !== null => Approval::SCOPE_CONSOLIDATION,
            $workforceOfficeId !== null => Approval::SCOPE_OFFICE,
            default => Approval::SCOPE_GLOBAL,
        };

        $raise = fn (): array => DB::transaction(function () use (
            $operation, $by, $payload, $digest, $scopeKind, $companyId, $legalEntityId,
            $jurisdictionId, $subjectType, $subjectId, $subjectVersion, $recipient, $note, $idempotencyKey,
            $consolidationGroupId, $workforceOfficeId,
        ): array {
            $raised = self::alreadyRaised($idempotencyKey, $digest);

            if ($raised !== null) {
                return $raised;
            }

            /** @var Approval $created */
            $created = Approval::query()->create([
                'operation' => $operation,
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'subject_version' => $subjectVersion,
                'scope_kind' => $scopeKind,
                'company_id' => $companyId,
                'legal_entity_id' => $legalEntityId,
                'consolidation_group_id' => $consolidationGroupId,
                'workforce_office_id' => $workforceOfficeId,
                'jurisdiction_id' => $jurisdictionId,
                'recipient' => $recipient,
                'payload' => $payload,
                'payload_digest' => $digest,
                'status' => Approval::PENDING,
                'requested_by' => $by->id,
                'requested_at' => now(),
                'request_note' => $note,
                'idempotency_key' => $idempotencyKey,
            ]);

            $this->note($created, ApprovalEvent::REQUESTED, null, Approval::PENDING, $digest, $by, $note);

            return [$created, []];
        });

        try {
            return $raise();
        } catch (UniqueConstraintViolationException) {
            // Pressed twice at once. The index let one of them in, and the other now finds it.
            return $raise();
        }
    }

    /**
     * What waits under this key, or null where nothing does.
     *
     * The same key is the same request, and answering with it is the point of the key. Another payload
     * under it is the caller's own retry to reconcile, so that is said and nothing is replaced.
     *
     * @return array{0: Approval|null, 1: list<string>}|null
     */
    private static function alreadyRaised(?string $key, string $digest): ?array
    {
        $existing = $key === null ? null : Approval::query()->pending()->where('idempotency_key', '=', $key)->first();

        return $existing === null ? null : ($existing->payload_digest === $digest
            ? [$existing, []]
            : [null, ['idempotency_key_holds_another_payload']]);
    }

    /**
     * Approve a pending request.
     *
     * `$seenDigest` is the digest the decider was shown. If the payload has changed since — a
     * figure corrected, a recipient edited — the digests differ and the decision is refused. That
     * is §4's "changes invalidate approval", and it is why the digest is a parameter and not read
     * from the row: reading it from the row would compare the payload with itself.
     *
     * @return array{0: Approval|null, 1: list<string>}
     */
    public function approve(
        int $id,
        User $by,
        string $seenDigest,
        ?string $note = null,
        ?string $qualification = null,
    ): array {
        return $this->decide($id, $by, Approval::APPROVED, $seenDigest, $note, $qualification);
    }

    /**
     * Reject a pending request.
     *
     * The digest is checked here too. A rejection recorded against a payload the decider never saw
     * is as misleading as an approval: it reads afterwards as "this exact thing was turned down".
     *
     * @return array{0: Approval|null, 1: list<string>}
     */
    public function reject(int $id, User $by, string $seenDigest, ?string $note = null): array
    {
        return $this->decide($id, $by, Approval::REJECTED, $seenDigest, $note, null);
    }

    /**
     * Withdraw a pending request.
     *
     * The requester may always withdraw their own; anybody who could decide it may withdraw it
     * too. No digest is needed, because withdrawing makes no claim about what the payload said.
     * The module is asked one thing: whether the request is kept from this person altogether, as
     * one about a record of a company they do not hold is.
     *
     * @return array{0: Approval|null, 1: list<string>}
     */
    public function withdraw(int $id, User $by, ?string $note = null): array
    {
        $row = $this->reachable($id);

        if ($row === null) {
            return [null, ['unknown:approval']];
        }

        if (! $row->isPending()) {
            $this->note($row, ApprovalEvent::REFUSED, $row->status, Approval::WITHDRAWN, null, $by, 'not_pending');

            return [null, ['not_pending']];
        }

        $isRequester = (int) $row->requested_by === (int) $by->id;

        if (! $isRequester && (! $this->holdsItsPermission($by, $row)
            || in_array('not_permitted', $this->rules->for($row->operation)?->objections($row, $by, Approval::WITHDRAWN) ?? [], true))) {
            $this->note($row, ApprovalEvent::REFUSED, $row->status, Approval::WITHDRAWN, null, $by, 'not_permitted');

            return [null, ['not_permitted']];
        }

        return $this->settle($row, Approval::WITHDRAWN, ApprovalEvent::WITHDRAWN, $by, $note, null);
    }

    /**
     * Supersede a pending request, because the thing it describes has changed.
     *
     * This is the transition a caller reaches for when a payload is edited while an approval is
     * waiting on it: the old request is closed as superseded rather than left pending, so that a
     * decider cannot later approve a description of something that no longer exists. Raising the
     * replacement is the caller's next call to {@see request()}; keeping the two separate means the
     * old row's reason is recorded even if the replacement is never raised.
     *
     * `$by` is nobody where what it was about ended by itself, when its time ran out. Then nobody's companies open
     * the request either, and whoever found it by what it is about hands over the request instead of its number.
     *
     * @return array{0: Approval|null, 1: list<string>}
     */
    public function supersede(int|Approval $id, ?User $by, ?string $note = null): array
    {
        $row = $id instanceof Approval ? $id : $this->reachable($id);

        if ($row === null) {
            return [null, ['unknown:approval']];
        }

        if (! $row->isPending()) {
            $this->note($row, ApprovalEvent::REFUSED, $row->status, Approval::SUPERSEDED, null, $by, 'not_pending');

            return [null, ['not_pending']];
        }

        return $this->settle($row, Approval::SUPERSEDED, ApprovalEvent::SUPERSEDED, $by, $note, null);
    }

    /**
     * Take back an approval that was given, with effect at once.
     *
     * A new record beside the old one and not a change to it: what somebody approved, and on what,
     * stays readable as it was. Only where the module that owns the record says that its approvals
     * hold no longer than somebody stands behind them ({@see MayBeTakenBack}). By whoever gave it
     * while they could still give it, or by an owner.
     *
     * @return array{0: Approval|null, 1: list<string>}
     */
    public function takeBack(int $id, User $by, string $reason): array
    {
        $row = $this->reachable($id);

        if ($row === null) {
            return [null, ['unknown:approval']];
        }

        $rule = $this->rules->for($row->operation);

        $problems = match (true) {
            ! $row->isApproved() => ['not_approved'],
            $row->wasTakenBack() => ['already_taken_back'],
            ! $rule instanceof MayBeTakenBack, $row->wasConsumed() => ['stays_as_it_was_given'],
            ! $this->mayTakeBack($by, $row) => ['not_yours_to_take_back'],
            default => $rule->mustStay($row),
        };

        if (trim($reason) === '') {
            $problems[] = 'missing:reason';
        }

        if ($problems !== []) {
            $this->note($row, ApprovalEvent::REFUSED, $row->status, ApprovalEvent::TAKEN_BACK, null, $by, implode(' ', $problems));

            return [null, $problems];
        }

        return DB::transaction(function () use ($row, $by, $reason, $rule): array {
            $this->holdTheRecord($rule, $row);
            // Two people taking the same one back meet here, and what follows from it follows once.
            HeldRow::now($row);

            $problems = match (true) {
                $row->takenBack()->exists() => ['already_taken_back'],
                $row->wasConsumed() => ['stays_as_it_was_given'],
                default => $this->changedSince($rule, $row, $by, ApprovalEvent::TAKEN_BACK),
            };

            if ($problems !== []) {
                $this->note($row, ApprovalEvent::REFUSED, $row->status, ApprovalEvent::TAKEN_BACK, null, $by, implode(' ', $problems));

                return [null, $problems];
            }

            $this->note($row, ApprovalEvent::TAKEN_BACK, $row->status, $row->status, $row->payload_digest, $by, trim($reason));

            if ($rule instanceof MayBeTakenBack) {
                $rule->takenBack($row, $by, trim($reason));
            }

            return [$row->fresh(), []];
        });
    }

    /**
     * Whether taking this one back would be let through now. For the page of the one approval: the
     * module that owns the record may have to read a good deal to say so.
     */
    public function letsTakeBack(User $actor, Approval $given): bool
    {
        $rule = $this->rules->for($given->operation);

        return $rule instanceof MayBeTakenBack
            && ! $given->wasTakenBack()
            && ! $given->wasConsumed()
            && $this->mayTakeBack($actor, $given)
            && $rule->mustStay($given) === [];
    }

    /** Whether this approval is this person's to take back: they gave it and could still, or they own the business. */
    public function mayTakeBack(User $actor, Approval $given): bool
    {
        return $given->isApproved() && ($actor->actsAsOwner()
            || ((int) $given->decided_by === (int) $actor->id && $this->mayDecideThis($actor, $given)));
    }

    /**
     * Spend an approval on the act it authorises.
     *
     * `$operation` is what is about to be done. The number of the approval mostly comes from whoever
     * asks, and one given for anything else authorises nothing here, however alike the two payloads
     * are: it is answered as one that is not there, and its own history keeps that it was tried.
     *
     * `$payload` is what is actually about to be done — not what was requested, what is *about to
     * happen*. Its digest is recomputed here and compared with the approved one, so a payload
     * swapped between the decision and the act is refused. §29's "file substitution" is the same
     * attack with a document in place of a figure.
     *
     * The claim itself is one conditional UPDATE. Two submissions racing for the same approval
     * both run it; exactly one affects a row, and the loser gets `already_consumed`. Doing this as
     * a read followed by a write would let both pass.
     *
     * Whoever said yes has to be somebody who could still say it. An account that was closed since, or a
     * permission or a company that was taken away, ends what was not acted on yet.
     *
     * An approval for an operation that is not single use is not spent by consuming it; the call
     * still verifies the digest, the expiry and the status, which is what the caller needs before
     * acting, and records the act.
     *
     * @param  array<array-key, mixed>  $payload
     * @return array{0: Approval|null, 1: list<string>}
     */
    public function consume(string $operation, int $id, User $by, array $payload, ?string $reference = null): array
    {
        $row = $this->reachable($id);

        if ($row === null) {
            return [null, ['unknown:approval']];
        }

        $digest = ApprovalDigest::of($payload);

        if ((string) $row->operation !== $operation) {
            $this->note($row, ApprovalEvent::REFUSED, $row->status, null, $digest, $by, 'given_for_something_else');

            return [null, ['unknown:approval']];
        }

        $problems = [];

        if (! $row->isApproved()) {
            $problems[] = 'not_approved';
        }

        if ($row->hasExpired()) {
            $problems[] = 'expired';
        }

        if ($row->wasConsumed()) {
            $problems[] = 'already_consumed';
        }

        if ($row->wasTakenBack()) {
            $problems[] = 'taken_back';
        }

        // One that was used already says so. Whatever became of its approver since changes nothing about it.
        if ($row->isApproved() && ! $row->wasConsumed() && ! $this->stillGivenBy($row)) {
            $problems[] = 'approver_may_not_any_more';
        }

        if (! $this->differing->same($row->payload_digest, $digest)) {
            $problems[] = 'digest_mismatch';
        }

        if ($problems !== []) {
            $this->note($row, ApprovalEvent::REFUSED, $row->status, null, $digest, $by, implode(' ', $problems));

            return [null, $problems];
        }

        if (! ApprovalOperation::isSingleUse($row->operation)) {
            // Nothing to claim: the authority is a standing one. Record that it was acted on, so
            // the history still shows every act, and hand the row back unchanged.
            $this->note($row, ApprovalEvent::CONSUMED, $row->status, $row->status, $digest, $by, $reference);

            return [$row->fresh(), []];
        }

        // The row's key is already proven reachable above, so this is scoped; the conditions are
        // re-stated because another request may have claimed it in between.
        $claimed = Approval::query()
            ->whereKey($row->id)
            ->where('status', '=', Approval::APPROVED)
            ->whereNull('consumed_at')
            ->where('payload_digest', '=', $digest)
            ->where(function (Builder $q): void {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->update([
                'consumed_at' => now(),
                'consumed_by' => $by->id,
                'consumption_reference' => $reference,
                'updated_at' => now(),
            ]);

        if ($claimed !== 1) {
            $this->note($row, ApprovalEvent::REFUSED, $row->status, null, $digest, $by, 'already_consumed');

            return [null, ['already_consumed']];
        }

        $fresh = $row->fresh();

        if ($fresh instanceof Approval) {
            $this->note($fresh, ApprovalEvent::CONSUMED, Approval::APPROVED, Approval::APPROVED, $digest, $by, $reference);
        }

        return [$fresh, []];
    }

    /**
     * Whether an approval was given for exactly this. Asked by an act that has to know before it uses one.
     *
     * @param  array<array-key, mixed>  $payload
     */
    public function covers(string $approved, array $payload): bool
    {
        return $this->differing->same($approved, ApprovalDigest::of($payload));
    }

    /**
     * The approval that currently authorises an operation on a subject, or null.
     *
     * Convenience for the common question an acting service asks: "may I do this?". It returns
     * only approvals that still authorise — approved, unexpired, unspent, by somebody who could still
     * give them — and it is scoped, so an approval raised under a company the caller cannot reach is
     * not an answer.
     */
    public function standingFor(string $operation, string $subjectType, int $subjectId): ?Approval
    {
        /** @var Approval|null $row */
        $row = Approval::query()
            ->forOperation($operation)
            ->forSubject($subjectType, $subjectId)
            ->usable()
            ->latest('decided_at')
            ->get()
            ->first($this->stillGivenBy(...));

        return $row;
    }

    /**
     * Whether whoever said yes to this could say it today: the account is open, and what the decision
     * takes is still theirs for the company or the legal person it is about.
     *
     * For an act that is still to be done on it. What was carried out on an approval stays as it is.
     */
    public function stillGivenBy(Approval $given): bool
    {
        // Read anew: a relation that was loaded before the change would answer for yesterday.
        $by = $given->decided_by === null ? null : User::query()->find($given->decided_by);

        return $by !== null && $by->is_active && app(AuthorityCeiling::class)->ofTheirOwn(
            fn (): bool => self::stillReaches($by, $given) && $this->mayDecideThis($by, $given),
        );
    }

    /** Whether somebody may still answer this or act on it. One that is neither keeps nobody from asking again. */
    public function isStillOpen(Approval $request): bool
    {
        return $request->isPending() || ($request->isUsable() && $this->stillGivenBy($request));
    }

    /** Nobody decides about a company, a legal person or a group that was not opened to them, whatever their role holds. */
    private static function stillReaches(User $by, Approval $given): bool
    {
        $companies = [
            ...($given->company_id === null ? [] : [(int) $given->company_id]),
            ...($given->consolidation_group_id === null ? [] : ConsolidationGroup::query()->withoutGlobalScopes()->find($given->consolidation_group_id)?->companyIds() ?? [0]),
        ];

        return array_filter($companies, static fn (int $company): bool => ! $by->canAccessCompany($company)) === []
            && ($given->workforce_office_id === null || CompanyAuthority::holdsForAnOffice($by, Permissions::WORKFORCE_VIEW, (int) $given->workforce_office_id))
            && ($given->legal_entity_id === null || in_array((int) $given->legal_entity_id, LegalEntityContext::grantedTo($by), true));
    }

    /**
     * May this person decide on this operation, for one company at least?
     *
     * The permission the operation names, held by the decider. The owner holds everything, as the
     * owner does everywhere in this codebase. About one request ask {@see self::mayDecideThis()}: a
     * permission given for one company decides nothing at another.
     */
    public function mayDecide(User $actor, string $operation): bool
    {
        if ($actor->actsAsOwner()) {
            return true;
        }

        $permission = ApprovalOperation::permissionFor($operation);

        return $permission !== null
            && CompanyAuthority::holdsSomewhere($actor, $permission)
            && $actor->firstMissing(ApprovalOperation::alsoCosts($operation)) === null;
    }

    /**
     * Whether this person may decide this one request: the operation's permission where the request
     * is about, or being the person the request names, which for some operations is the only way.
     * Subject to everything {@see self::approve()} checks as well.
     */
    public function mayDecideThis(User $actor, Approval $request): bool
    {
        return (! ApprovalOperation::isForTheOneNamed($request->operation) && $this->holdsItsPermission($actor, $request))
            || $this->ruleFor($request)?->entrusts($request, $actor) === true;
    }

    /**
     * Whether this person could say yes to this request now, with everything that can be told before
     * they try: that it waits, their authority, the second person, and who prepared what it is about.
     *
     * For a screen that offers the button. The gate asks each of them again when it is pressed, and
     * names the one that failed.
     */
    public function mayAnswer(User $actor, Approval $request): bool
    {
        return $request->isPending()
            && $this->mayDecideThis($actor, $request)
            && $this->whyNotTheirs($actor, $request) === null;
    }

    /**
     * What keeps this person from a yes to this request, whatever they hold: they did the work, they
     * gave another step of it, or they are the one who asked. By the key of the sentence that says so.
     */
    public function whyNotTheirs(User $actor, Approval $request): ?string
    {
        // A page that lists what waits asks it for its button, its count and its order.
        return $request->exists
            ? $this->entities->once('what keeps '.$actor->id.' from the request '.$request->id, fn (): ?string => $this->whatKeeps($actor, $request))
            : $this->whatKeeps($actor, $request);
    }

    /** Built once for a page that asks about many requests: building one takes its whole module with it. */
    private function ruleFor(Approval $request): ?DecisionRule
    {
        return $this->entities->once('the rule for '.$request->operation, fn (): ?DecisionRule => $this->rules->for($request->operation));
    }

    private function whatKeeps(User $actor, Approval $request): ?string
    {
        $rule = $this->ruleFor($request);

        return match (true) {
            $this->prepared($actor, $request) => 'you_prepared_it',
            $rule instanceof KeepsStepsApart && ($other = $rule->tookAnother($request, $actor)) !== null => $other,
            ApprovalOperation::needsASecondPerson($request->operation) && (int) $request->requested_by === (int) $actor->id => 'needs_a_second_person',
            default => $this->whyNotTwoPeople($actor, $request),
        };
    }

    /**
     * What makes one person of this one and somebody who asked for it, prepared it or took another step
     * of it: an account one of them made for the other, or a password they gave them.
     *
     * Asked only where the act takes two people. {@see TwoPeople} says who counts as two.
     */
    private function whyNotTwoPeople(User $actor, Approval $request): ?string
    {
        if (! ApprovalOperation::needsASecondPerson($request->operation)) {
            return null;
        }

        $rule = $this->ruleFor($request);

        return TwoPeople::whyNot($actor, [
            (int) $request->requested_by,
            ...($rule instanceof NamesWhoPrepared ? $rule->preparers($request) : []),
            ...($rule instanceof KeepsStepsApart ? $rule->whoTookAnother($request) : []),
        ]);
    }

    /**
     * The permission this one request asks for and this person lacks, so that they know whom it waits
     * for. Null where something else keeps them from it.
     */
    public function permissionMissingFor(User $actor, Approval $request): ?string
    {
        $permission = ApprovalOperation::permissionFor($request->operation);

        if ($permission === null || ApprovalOperation::isForTheOneNamed($request->operation) || $this->mayDecideThis($actor, $request)) {
            return null;
        }

        // Held for other companies than the one it is about, it is missing all the same.
        return $actor->firstMissing([$permission, ...ApprovalOperation::alsoCosts($request->operation)]) ?? $permission;
    }

    /** Whether the module that owns the record names this person among those who did the work. */
    public function prepared(User $actor, Approval $request): bool
    {
        $rule = $this->ruleFor($request);

        return $rule instanceof NamesWhoPrepared && in_array((int) $actor->id, $rule->preparers($request), true);
    }

    /**
     * Whether this person holds the permission this one request needs: everywhere, for the company it
     * is about, or for every company behind its legal entity. Reading what is asked takes the same, and
     * where the request states figures that have a price of their own it takes that as well.
     */
    public function holdsItsPermission(User $actor, Approval $request): bool
    {
        $permission = ApprovalOperation::permissionFor($request->operation);

        if (in_array($request->operation, ApprovalOperation::OF_STRATEGY, true) && ! CompanyAuthority::holdsTheWhole($actor, (int) $request->legal_entity_id)) {
            return false;
        }

        if (in_array($request->operation, ApprovalOperation::OF_THE_WORKFORCE, true)) {
            return $permission !== null && ($request->workforce_office_id !== null
                ? CompanyAuthority::holdsForAnOffice($actor, $permission, (int) $request->workforce_office_id)
                : $request->legal_entity_id !== null && CompanyAuthority::holdsTheWhole($actor, (int) $request->legal_entity_id) && CompanyAuthority::holdsForEntity($actor, $permission, (int) $request->legal_entity_id));
        }

        if (! $actor->actsAsOwner() && $actor->firstMissing(ApprovalOperation::alsoCosts($request->operation)) !== null) {
            return false;
        }

        return $actor->actsAsOwner() || ($permission !== null && match (true) {
            in_array($permission, $actor->grantedPermissionKeys(), true) => true,
            $request->company_id !== null => CompanyAuthority::holds($actor, $permission, (int) $request->company_id),
            $request->legal_entity_id !== null => CompanyAuthority::coversEntity($actor, $permission, (int) $request->legal_entity_id),
            default => false,
        });
    }

    /**
     * @return array{0: Approval|null, 1: list<string>}
     */
    private function decide(
        int $id,
        User $by,
        string $status,
        string $seenDigest,
        ?string $note,
        ?string $qualification,
    ): array {
        $row = $this->reachable($id);

        if ($row === null) {
            return [null, ['unknown:approval']];
        }

        $problems = [];

        if (! $row->isPending()) {
            $problems[] = 'not_pending';
        }

        $rule = $this->rules->for($row->operation);

        if (! $this->mayDecideThis($by, $row)) {
            $problems[] = 'not_permitted';
        }

        if (! hash_equals($row->payload_digest, strtolower($seenDigest))) {
            $problems[] = 'digest_mismatch';
        }

        // Dual control. The owner is not exempt: `Escalation` exempts the owner from the
        // escalation rule because the owner's authority is what everything else is measured
        // against, but dual control is not about authority — it is about a second pair of eyes on
        // an act that cannot be undone, and one person is one person whoever they are.
        if ($status === Approval::APPROVED
            && ApprovalOperation::needsASecondPerson($row->operation)
            && (int) $row->requested_by === (int) $by->id) {
            $problems[] = 'needs_a_second_person';
        }

        if ($status === Approval::APPROVED && $this->prepared($by, $row)) {
            $problems[] = 'you_prepared_it';
        }

        if ($status === Approval::APPROVED && $rule instanceof KeepsStepsApart && ($other = $rule->tookAnother($row, $by)) !== null) {
            $problems[] = $other;
        }

        // Said only to somebody whom nothing of their own keeps from it.
        if ($status === Approval::APPROVED
            && array_diff($problems, ['not_pending', 'not_permitted', 'digest_mismatch']) === []
            && ($same = $this->whyNotTwoPeople($by, $row)) !== null) {
            $problems[] = $same;
        }

        if ($status === Approval::APPROVED
            && ApprovalOperation::needsAQualifiedReviewer($row->operation)
            && ($qualification === null || trim($qualification) === '')) {
            $problems[] = 'needs_a_stated_qualification';
        }

        // Whoever prepared it may be named by both of the module's answers.
        $problems = array_values(array_unique($problems));

        // Asked last and only of a request that could otherwise be decided: reading the record
        // again can mean reading a month of books.
        if ($problems === []) {
            $problems = $rule?->objections($row, $by, $status) ?? [];
        }

        if ($problems !== []) {
            $this->note($row, ApprovalEvent::REFUSED, $row->status, $status, strtolower($seenDigest), $by, implode(' ', $problems));

            return [null, $problems];
        }

        $action = $status === Approval::APPROVED ? ApprovalEvent::APPROVED : ApprovalEvent::REJECTED;

        return $this->settle($row, $status, $action, $by, $note, $qualification);
    }

    /**
     * Move a pending row to a decided status, and write its event, in one transaction.
     *
     * Two people answering at the same moment meet here. The first of them answers it, and the other
     * is told that it waits no longer.
     *
     * @return array{0: Approval|null, 1: list<string>}
     */
    private function settle(
        Approval $row,
        string $status,
        string $action,
        ?User $by,
        ?string $note,
        ?string $qualification,
    ): array {
        $ttl = $status === Approval::APPROVED ? ApprovalOperation::ttlMinutes($row->operation) : null;

        return DB::transaction(function () use ($row, $status, $action, $by, $note, $qualification, $ttl): array {
            $rule = $this->rules->for($row->operation);
            $this->holdTheRecord($rule, $row);

            if (Approval::query()->withoutGlobalScope(ApprovalScope::class)->whereKey($row->id)->lockForUpdate()->value('status') !== Approval::PENDING) {
                return [null, ['not_pending']];
            }

            $isDecided = $by !== null && in_array($status, [Approval::APPROVED, Approval::REJECTED], true);
            $problems = $isDecided ? $this->changedSince($rule, $row, $by, $status) : [];

            if ($problems !== []) {
                $this->note($row, ApprovalEvent::REFUSED, $row->status, $status, $row->payload_digest, $by, implode(' ', $problems));

                return [null, $problems];
            }

            $from = $row->status;

            $row->forceFill([
                'status' => $status,
                'decided_by' => $by?->id,
                'decided_at' => now(),
                'decision_note' => $note,
                'decider_qualification' => $qualification,
                'expires_at' => $ttl === null ? null : now()->addMinutes($ttl),
            ])->save();

            $this->note($row, $action, $from, $status, $row->payload_digest, $by, $note);

            if ($isDecided) {
                $rule?->decided($row, $by);
            } elseif ($rule instanceof HearsWhenDropped) {
                $rule->dropped($row, $by);
            }

            return [$row, []];
        });
    }

    private function holdTheRecord(?DecisionRule $rule, Approval $row): void
    {
        if ($rule instanceof HoldsItsRecord) {
            $rule->hold($row);
        }
    }

    /** @return list<string> */
    private function changedSince(?DecisionRule $rule, Approval $row, User $by, string $act): array
    {
        return $rule instanceof HoldsItsRecord ? $rule->changedSince($row, $by, $act) : [];
    }

    /**
     * The approval, if this reader may see it at all. Scoped — an id alone is not an authority.
     */
    private function reachable(int $id): ?Approval
    {
        /** @var Approval|null $row */
        $row = Approval::query()->whereKey($id)->first();

        return $row;
    }

    /**
     * What happened, on the approval's own history and on the audit trail.
     *
     * Both from here, because every transition passes through here: a decision taken on another page
     * than the approvals one was for a long time on the first and not on the second. The trail names
     * the operation and the payload by its digest. What the person wrote stays on the approval, whose
     * readers are not the trail's.
     */
    private function note(
        Approval $row,
        string $action,
        ?string $from,
        ?string $to,
        ?string $digest,
        ?User $actor,
        ?string $note,
    ): void {
        ApprovalEvent::query()->create([
            'approval_id' => $row->id,
            'action' => $action,
            'from_status' => $from,
            'to_status' => $to,
            'payload_digest' => $digest,
            'actor_id' => $actor?->id,
            'note' => $note,
            'occurred_at' => now(),
        ]);

        // On the trail of each company of a group, because the office is of none of them alone.
        $companies = $row->workforce_office_id === null ? [] : DB::table('workforce_office_members')->where('office_id', $row->workforce_office_id)->orderBy('legal_entity_id')->pluck('legal_entity_id')->map(intval(...))->all();

        foreach ($companies === [] ? [null] : $companies as $of) {
            $this->onTheTrail($row, $action, $to, $digest, $actor, $note, $of === null ? [] : ['legal_entity_id' => $of, 'legal_entity_ids' => $companies]);
        }
    }

    /** @param  array<string, mixed>  $of */
    private function onTheTrail(Approval $row, string $action, ?string $to, ?string $digest, ?User $actor, ?string $note, array $of): void
    {
        $this->audit->log(
            self::ON_THE_TRAIL[$action],
            $row,
            context: $of + ['operation' => (string) $row->operation, 'payload_digest' => (string) $row->payload_digest]
                + ($row->consolidation_group_id === null ? [] : ['consolidation_group_id' => (int) $row->consolidation_group_id])
                + ($action === ApprovalEvent::REFUSED ? ['attempted' => $to ?? 'used', 'problems' => explode(' ', (string) $note)] : [])
                // What they had in front of them, where it is not what the request says: both are on record.
                + ($digest === null || $digest === $row->payload_digest ? [] : ['seen_digest' => $digest]),
            actor: $actor,
            companyId: match (true) {
                $row->company_id !== null => (int) $row->company_id,
                // Under the company at its head, like everything else about a group. Under no company it
                // would be told to everybody who may read the trail.
                $row->consolidation_group_id !== null => (int) ConsolidationGroup::query()->withoutGlobalScope(ConsolidationScope::class)->whereKey($row->consolidation_group_id)->value('company_id'),
                default => null,
            },
        );
    }
}
