<?php

declare(strict_types=1);

namespace App\Domain\Legal\Governance;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Models\Approval;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalGovernanceAct;
use App\Models\LegalGovernanceActRegistration;
use App\Models\LegalRuleVersion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The only writer of `legal_governance_acts`, and the only place that raises an approval for one.
 *
 * ## Why a registry rather than a controller
 *
 * M5d built the two tables and locked them down: twenty columns frozen once an act is recorded, a
 * one-way state machine, and two triggers that refuse a recording or a proof unless an approved,
 * consumed, entity-matched approval names the right digest and kind. What it did not build is
 * anything that can write them. A controller doing it would be the fourth place in this module to
 * compose an approval payload, and the first three are registries for a reason: `ApprovalDigest`
 * hashes the payload, so a payload spelled differently in two places is an approval that can be
 * granted and never spent.
 *
 * Every refusal the database would raise is restated here as a key the owner can act on. That is
 * not belt and braces. A `check_violation` from Postgres reaches the screen as five hundred words
 * of SQL and the word *violation*; the same fact as `the_authorising_act_was_not_operative_on_that_date`
 * is a sentence a person can do something about. The database stays the thing that cannot be
 * talked round, and this is the thing that explains it.
 *
 * ## What the approval signs
 *
 * {@see GovernanceActKind::digestOf()} covers every frozen column a person writes — seventeen of
 * the twenty — because the alternative was a live hole: draft, raise the approval, move
 * `decided_on` and `decided_by_body`, record, and both triggers pass while the approver has signed
 * a different decision. `GovernanceDigestCoverageTest` holds the two sets together.
 *
 * The payload carries **identifiers and digests, never the act's words**. `approvals.payload` is
 * read by the approvals queue, which has no notion of `legal.view_sensitive_parties`, so a title
 * and particulars in there would be a side door around §5's masking for the twelve sensitive kinds.
 * The decider reads the act through this module's own screen, where the masking applies.
 *
 * ## Inside the entity scope, deliberately
 *
 * Nothing here drops `LegalEntityScope`. The sibling registries each drop it somewhere and each had
 * to earn a line in `LegalEntityScopeOptOutTest`'s allowlist; this needs none, because every query
 * it makes is about one entity and a reader who cannot reach that entity should be told
 * `unknown:legal_entity` rather than served. The scope fails closed, so that is what they get —
 * and it means the registry does not trust the route to have checked, which is the thing that
 * would be wrong the first time somebody adds a second route.
 *
 * The act id is in the payload although the trigger does not read it: the trigger checks operation,
 * status, consumption, entity, digest and kind, so two drafts with the same kind, title and
 * particulars on one entity are indistinguishable to the database and one approval would satisfy it
 * for both. `ApprovalDigest::of()` covers the whole payload, so `consume()` refuses the swap the
 * trigger cannot see.
 */
final class GovernanceRegistry
{
    /** A settlement reason this short is a full stop, which `btrim(…) <> ''` accepts. */
    private const REASON_FLOOR = 10;

    public function __construct(
        private readonly ApprovalGate $approvals,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Every CHECK and trigger on `legal_governance_acts` restated as a readable key.
     *
     * Collected rather than thrown at the first: an owner filling a form wants the list, and a
     * database gives them one refusal per round trip.
     *
     * @param  array<string, mixed>  $attributes
     * @return list<string>
     */
    public function draftProblemsWith(int $entityId, array $attributes, ?LegalGovernanceAct $existing = null): array
    {
        $problems = [];

        $entity = LegalEntity::query()->find($entityId);

        if ($entity === null) {
            return ['unknown:legal_entity'];
        }

        $kind = (string) ($attributes['kind'] ?? '');

        if (! GovernanceActKind::exists($kind)) {
            $problems[] = 'unknown:act_kind';
        }

        if (trim((string) ($attributes['title'] ?? '')) === '') {
            $problems[] = 'missing:title';
        }

        if (GovernanceActKind::exists($kind)) {
            $particulars = is_array($attributes['particulars'] ?? null) ? $attributes['particulars'] : [];

            foreach (GovernanceActKind::problemsWith($kind, $particulars) as $problem) {
                $problems[] = $problem;
            }
        }

        $body = $attributes['decided_by_body'] ?? null;

        if ($body !== null && ! in_array((string) $body, GovernanceActKind::BODIES, true)) {
            $problems[] = 'unknown:decided_by_body';
        }

        $mode = (string) ($attributes['decision_mode'] ?? '');

        if (! in_array($mode, GovernanceActKind::DECISION_MODES, true)) {
            $problems[] = 'unknown:decision_mode';
        }

        $problems = [
            ...$problems,
            ...$this->subjectProblems($attributes, $entityId),
            ...ActReferences::problemsWith($entityId, $attributes, $existing),
            ...$this->dateProblems($entity, $attributes),
            ...$this->relativeProblems($attributes, $entityId, $existing),
        ];

        $minute = $attributes['minute_reference'] ?? null;

        if ($minute !== null && trim((string) $minute) === '') {
            $problems[] = 'missing:minute_reference';
        }

        if (is_string($minute) && trim($minute) !== '' && $this->minuteIsTaken($entityId, trim($minute), $existing)) {
            $problems[] = 'minute_reference_is_already_used';
        }

        return array_values(array_unique($problems));
    }

    /**
     * Create the draft.
     *
     * Born `drafted`, with `content_digest` computed here and nowhere else: a second spelling of it
     * in a controller is how the approved digest and the written one come to differ. No approval —
     * a draft authorises nothing and the freeze does not reach it, which is what makes it a draft.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: ?LegalGovernanceAct, 1: list<string>}
     */
    public function draft(int $entityId, array $attributes, User $by): array
    {
        $problems = $this->draftProblemsWith($entityId, $attributes);

        if ($problems !== []) {
            return [null, $problems];
        }

        $columns = $this->columnsFrom($entityId, $attributes);

        /** @var LegalGovernanceAct $act */
        $act = LegalGovernanceAct::query()->create([
            ...$columns,
            'record_state' => LegalGovernanceAct::DRAFTED,
            'content_digest' => GovernanceActKind::digestOf($columns),
        ]);

        $this->onTheTrail('drafted', $act, $by);

        return [$act, []];
    }

    /**
     * Rewrite a draft, and close any approval waiting on what it used to say.
     *
     * The supersession is the point. `ApprovalGate::supersede()` documents this exact case: an
     * edited payload must close its pending request rather than leave a decider able to approve a
     * description of something that no longer exists. Without it the owner edits the decision date,
     * the decider approves what they read yesterday, and the digest check then refuses the
     * recording with a mismatch nobody asked for.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: ?LegalGovernanceAct, 1: list<string>}
     */
    public function reviseDraft(LegalGovernanceAct $act, array $attributes, User $by): array
    {
        if ($act->record_state !== LegalGovernanceAct::DRAFTED) {
            return [null, ['not_drafted']];
        }

        $entityId = (int) $act->legal_entity_id;
        $problems = $this->draftProblemsWith($entityId, $attributes, $act);

        if ($problems !== []) {
            return [null, $problems];
        }

        $columns = $this->columnsFrom($entityId, $attributes);
        $digest = GovernanceActKind::digestOf($columns);

        DB::transaction(function () use ($act, $columns, $digest, $by): void {
            if ($digest !== (string) $act->content_digest) {
                foreach ($this->pendingRecordingApprovals($act) as $pending) {
                    $this->approvals->supersede(
                        (int) $pending->id,
                        $by,
                        'the draft was revised, so what this request describes no longer exists',
                    );
                }
            }

            $act->forceFill([...$columns, 'content_digest' => $digest])->save();
            $this->onTheTrail('revised', $act, $by, ['fields' => array_keys($act->getChanges())]);
        });

        return [$act->fresh(), []];
    }

    /**
     * Discard a draft, and nothing else.
     *
     * `premier_governance_act_is_undeletable` refuses every other state; this refuses it first with
     * a word rather than a SQL exception. A pending approval goes with it: a request to record
     * something that has been thrown away is a question nobody can answer.
     *
     * @return array{0: bool, 1: list<string>}
     */
    public function discardDraft(LegalGovernanceAct $act, User $by): array
    {
        if ($act->record_state !== LegalGovernanceAct::DRAFTED) {
            return [false, ['not_drafted']];
        }

        DB::transaction(function () use ($act, $by): void {
            foreach ($this->pendingRecordingApprovals($act) as $pending) {
                $this->approvals->withdraw(
                    (int) $pending->id,
                    $by,
                    'the draft this request was about was discarded',
                );
            }

            $act->delete();
            $this->onTheTrail('discarded', $act, $by);
        });

        return [true, []];
    }

    /**
     * The payload an approval to record this act is bound to.
     *
     * Public and called from BOTH the request and the consumption, which is what makes the two
     * digests the same. Identifiers and digests only — see the class docblock on why the act's words
     * stay out of `approvals.payload`.
     *
     * @return array<string, mixed>
     */
    public function recordingPayload(LegalGovernanceAct $act): array
    {
        return [
            'legal_governance_act_id' => (int) $act->id,
            'legal_entity_id' => (int) $act->legal_entity_id,
            'act_kind' => (string) $act->kind,
            'content_digest' => (string) $act->content_digest,
            'decided_by_body' => $act->decided_by_body,
            'decision_mode' => (string) $act->decision_mode,
            'decided_on' => $act->decided_on?->toDateString(),
            'decided_on_is_unknown' => (bool) $act->decided_on_is_unknown,
            'operative_from' => $act->operative_from?->toDateString(),
            'operative_to' => $act->operative_to?->toDateString(),
            'subject_type' => $act->subject_type,
            'subject_id' => $act->subject_id === null ? null : (int) $act->subject_id,
            'authorising_act_id' => $act->authorising_act_id === null ? null : (int) $act->authorising_act_id,
            'supersedes_act_id' => $act->supersedes_act_id === null ? null : (int) $act->supersedes_act_id,
            'registration_requirement_default' => GovernanceActKind::defaultRequirement((string) $act->kind),
        ];
    }

    /**
     * What stands between this draft and `recorded`.
     *
     * Run against the STORED row rather than a request body: the approval was granted for what is
     * on file, and the recording has to be refused on the same basis.
     *
     * @return list<string>
     */
    public function recordProblemsWith(LegalGovernanceAct $act): array
    {
        if ($act->record_state !== LegalGovernanceAct::DRAFTED) {
            return ['not_drafted'];
        }

        $stored = $this->columnsOf($act);
        $problems = $this->draftProblemsWith((int) $act->legal_entity_id, $stored, $act);

        // `recorded_names_its_decider`: a recorded act names the organ that decided it, and a draft
        // need not. The CHECK fires on the UPDATE, so this is the refusal the owner would meet.
        if ($act->decided_by_body === null) {
            $problems[] = 'missing:decided_by_body';
        }

        if (GovernanceActKind::digestOf($stored) !== (string) $act->content_digest) {
            $problems[] = 'digest_does_not_match_the_content';
        }

        return array_values(array_unique($problems));
    }

    /**
     * Raise the approval to record this act.
     *
     * Entity-scoped here and never by a controller: `premier_governance_act_approval_is_real`
     * matches `legal_entity_id`, so an approval raised without it is refused by the trigger as a
     * raw exception rather than by this as a key.
     *
     * @return array{0: ?Approval, 1: list<string>}
     */
    public function requestRecording(LegalGovernanceAct $act, User $by): array
    {
        $problems = $this->recordProblemsWith($act);

        if ($problems !== []) {
            return [null, $problems];
        }

        return $this->approvals->request(
            ApprovalOperation::GOVERNANCE_ACT_RECORD,
            $by,
            $this->recordingPayload($act),
            legalEntityId: (int) $act->legal_entity_id,
            subjectType: 'legal_governance_act',
            subjectId: (int) $act->id,
            subjectVersion: (string) $act->content_digest,
            // A double-tapped button finds the same pending row; a changed digest makes a new key,
            // which is the behaviour wanted rather than a lock nobody can release.
            idempotencyKey: 'governance_act:'.$act->id.':record:'.$act->content_digest,
        );
    }

    /**
     * The one-way door.
     *
     * Consumes outside the transaction — `ApprovalGate` is the only writer of `approvals` and owns
     * its own — then writes inside one, as a conditional UPDATE pinned to the digest the approval
     * was spent on. Nought rows affected means the draft moved between the two, and the approval is
     * already spent, which is correct: it was granted for a draft that no longer exists.
     *
     * @return array{0: ?LegalGovernanceAct, 1: list<string>}
     */
    public function record(LegalGovernanceAct $act, User $by, int $approvalId): array
    {
        $problems = $this->recordProblemsWith($act);

        if ($problems !== []) {
            return [null, $problems];
        }

        $signedDigest = (string) $act->content_digest;

        [$consumed, $approvalProblems] = $this->approvals->consume(
            ApprovalOperation::GOVERNANCE_ACT_RECORD,
            $approvalId,
            $by,
            $this->recordingPayload($act),
            reference: 'legal_governance_act:'.$act->id,
        );

        if ($consumed === null) {
            return [null, $approvalProblems];
        }

        $written = LegalGovernanceAct::query()
            ->whereKey($act->id)
            ->where('record_state', LegalGovernanceAct::DRAFTED)
            ->where('content_digest', $signedDigest)
            ->update([
                'record_state' => LegalGovernanceAct::RECORDED,
                'approval_id' => $consumed->id,
                'recorded_by' => $by->id,
                'recorded_at' => CarbonImmutable::now(),
                'updated_at' => CarbonImmutable::now(),
            ]);

        if ($written === 0) {
            return [null, ['the_draft_changed_while_it_was_being_recorded']];
        }

        $this->onTheTrail('recorded', $act, $by, ['approval_id' => (int) $consumed->id]);

        return [$act->fresh(), []];
    }

    /**
     * What an approval to take a recorded act back is bound to.
     *
     * The reason is digested rather than carried: a second person signs the stated reason and not a
     * blank, and the reason itself can name a person or a dispute, which is `approvals.payload`'s
     * own problem again.
     *
     * @return array<string, mixed>
     */
    public function withdrawalPayload(LegalGovernanceAct $act, string $reason): array
    {
        return [
            'legal_governance_act_id' => (int) $act->id,
            'legal_entity_id' => (int) $act->legal_entity_id,
            'act_kind' => (string) $act->kind,
            'content_digest' => (string) $act->content_digest,
            'reason_digest' => hash('sha256', trim($reason)),
        ];
    }

    /**
     * @return list<string>
     */
    public function withdrawalProblemsWith(LegalGovernanceAct $act, string $reason): array
    {
        $problems = [];

        if (in_array($act->record_state, [LegalGovernanceAct::WITHDRAWN, LegalGovernanceAct::SUPERSEDED], true)) {
            $problems[] = 'already_settled';
        }

        $reason = trim($reason);

        if ($reason === '') {
            $problems[] = 'missing:reason';
        } elseif (mb_strlen($reason) < self::REASON_FLOOR) {
            // The database asks only that it is not blank, which a single full stop satisfies.
            $problems[] = 'reason_is_too_short';
        }

        return $problems;
    }

    /**
     * Raise an approval to withdraw a recorded act.
     *
     * The database gates recording and gates nothing on the way out, which is the strongest single
     * argument for this class existing: without it, one person could take back what two people put
     * on the record.
     *
     * @return array{0: ?Approval, 1: list<string>}
     */
    public function requestWithdrawal(LegalGovernanceAct $act, string $reason, User $by): array
    {
        $problems = $this->withdrawalProblemsWith($act, $reason);

        if ($act->record_state === LegalGovernanceAct::DRAFTED) {
            $problems[] = 'a_draft_needs_no_approval_to_be_discarded';
        }

        if ($problems !== []) {
            return [null, array_values(array_unique($problems))];
        }

        return $this->asked($act, $reason, $this->approvals->request(
            ApprovalOperation::GOVERNANCE_ACT_WITHDRAW,
            $by,
            $this->withdrawalPayload($act, $reason),
            legalEntityId: (int) $act->legal_entity_id,
            subjectType: 'legal_governance_act',
            subjectId: (int) $act->id,
            subjectVersion: (string) $act->content_digest,
            idempotencyKey: 'governance_act:'.$act->id.':withdraw:'.hash('sha256', trim($reason)),
        ));
    }

    /**
     * Keep the words of a request beside the record they are about. The request holds their digest.
     *
     * @param  array{0: ?Approval, 1: list<string>}  $answer
     * @return array{0: ?Approval, 1: list<string>}
     */
    private function asked(LegalGovernanceAct|LegalGovernanceActRegistration $record, string $reason, array $answer): array
    {
        if ($answer[0] !== null) {
            $record->forceFill(['withdrawal_asked_because' => trim($reason)])->save();
        }

        return $answer;
    }

    /**
     * Take an act back, with its reason, its person and its moment.
     *
     * `$approvalId` is null only for a draft, where withdrawing is abandoning a note nobody has
     * signed. A recorded act without one is refused rather than written: see `requestWithdrawal()`.
     *
     * @return array{0: ?LegalGovernanceAct, 1: list<string>}
     */
    public function withdraw(LegalGovernanceAct $act, string $reason, User $by, ?int $approvalId = null): array
    {
        $problems = $this->withdrawalProblemsWith($act, $reason);

        if ($problems !== []) {
            return [null, $problems];
        }

        $recorded = $act->record_state === LegalGovernanceAct::RECORDED;

        if ($recorded && $approvalId === null) {
            return [null, ['a_recorded_act_needs_an_approval_to_be_withdrawn']];
        }

        if ($recorded) {
            [$consumed, $approvalProblems] = $this->approvals->consume(
                ApprovalOperation::GOVERNANCE_ACT_WITHDRAW,
                (int) $approvalId,
                $by,
                $this->withdrawalPayload($act, $reason),
                reference: 'legal_governance_act:'.$act->id.':withdrawal',
            );

            if ($consumed === null) {
                return [null, $approvalProblems];
            }
        }

        $act->forceFill([
            'record_state' => LegalGovernanceAct::WITHDRAWN,
            'settled_reason' => trim($reason),
            'settled_by' => $by->id,
            'settled_at' => CarbonImmutable::now(),
        ])->save();

        $this->onTheTrail('withdrawn', $act, $by, ['was_recorded' => $recorded]);

        return [$act->fresh(), []];
    }

    /**
     * Mark a recorded act superseded and name what replaced it.
     *
     * No approval of its own, and the reason is not an omission: the successor's own recording
     * approval IS the second person on the correction. That is why this is the preferred way to fix
     * a recorded act, and why withdrawal is reserved for one with no replacement.
     *
     * The successor must already be recorded and must already name this act — `supersedes_act_id`
     * is frozen once recorded, so the order is: draft the replacement naming its predecessor, record
     * it, then mark the old one superseded. A screen that does not say so sends the owner round in
     * a circle.
     *
     * @return array{0: ?LegalGovernanceAct, 1: list<string>}
     */
    public function supersede(
        LegalGovernanceAct $act,
        LegalGovernanceAct $successor,
        string $reason,
        User $by,
    ): array {
        $problems = [];

        if ($act->record_state !== LegalGovernanceAct::RECORDED) {
            $problems[] = $act->record_state === LegalGovernanceAct::DRAFTED ? 'not_recorded' : 'already_settled';
        }

        if ($successor->record_state !== LegalGovernanceAct::RECORDED) {
            $problems[] = 'successor_is_not_recorded';
        }

        if ((int) $successor->legal_entity_id !== (int) $act->legal_entity_id) {
            $problems[] = 'unknown:successor';
        }

        if ((int) $successor->id === (int) $act->id) {
            $problems[] = 'not_own_relative';
        }

        if ((int) ($successor->supersedes_act_id ?? 0) !== (int) $act->id) {
            $problems[] = 'the_successor_does_not_name_this_act';
        }

        $reason = trim($reason);

        if ($reason === '') {
            $problems[] = 'missing:reason';
        } elseif (mb_strlen($reason) < self::REASON_FLOOR) {
            $problems[] = 'reason_is_too_short';
        }

        if ($problems !== []) {
            return [null, array_values(array_unique($problems))];
        }

        $act->forceFill([
            'record_state' => LegalGovernanceAct::SUPERSEDED,
            'superseded_by_act_id' => $successor->id,
            'settled_reason' => $reason,
            'settled_by' => $by->id,
            'settled_at' => CarbonImmutable::now(),
        ])->save();

        $this->onTheTrail('superseded', $act, $by, ['superseded_by_act_id' => (int) $successor->id]);

        return [$act->fresh(), []];
    }

    // ── The proof an authority acted ─────────────────────────────────────────────────────

    /**
     * What an approval to transcribe a proof is bound to.
     *
     * The first three keys are what `premier_act_registration_approval_is_real` reads. The rest are
     * here because the row is **immutable from birth** — the only columns a later write may touch
     * are the withdrawal's three — so everything it will ever say has to be in front of the second
     * person before it exists. There is no draft proof to revise.
     *
     * `external_party` and `authority_reference` are a counterpart's name and a certificate number,
     * which is the one case where the payload does carry words: they are the whole claim, the
     * decider has to read them to decide, and they are not what §5 masks. The act's own title and
     * particulars stay out, exactly as in {@see self::recordingPayload()}.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    public function attestationPayload(LegalGovernanceAct $act, array $attributes): array
    {
        $text = static fn (string $key): ?string => ($attributes[$key] ?? null) === null
            || trim((string) $attributes[$key]) === ''
                ? null
                : trim((string) $attributes[$key]);

        $date = static fn (string $key): ?string => ($attributes[$key] ?? null) === null
            || trim((string) $attributes[$key]) === ''
                ? null
                : CarbonImmutable::parse((string) $attributes[$key])->toDateString();

        $id = static fn (string $key): ?int => ($attributes[$key] ?? null) === null
            ? null
            : (int) $attributes[$key];

        return [
            'legal_governance_act_id' => (int) $act->id,
            'legal_entity_id' => (int) $act->legal_entity_id,
            'content_digest' => (string) $act->content_digest,
            'outcome' => (string) ($attributes['outcome'] ?? ''),
            'external_party' => $text('external_party'),
            'authority_id' => $id('authority_id'),
            'jurisdiction_id' => $id('jurisdiction_id'),
            'requirement' => (string) ($attributes['requirement'] ?? GovernanceActKind::REGISTRATION_UNKNOWN),
            'requirement_rule_version_id' => $id('requirement_rule_version_id'),
            'requirement_basis' => $text('requirement_basis'),
            'filed_on' => $date('filed_on'),
            'registered_on' => $date('registered_on'),
            'authority_reference' => $text('authority_reference'),
            'instrument_kind' => $text('instrument_kind'),
            'evidence_reference' => $text('evidence_reference'),
            'legal_entity_registration_id' => $id('legal_entity_registration_id'),
            'legal_entity_establishment_id' => $id('legal_entity_establishment_id'),
            'supersedes_registration_id' => $id('supersedes_registration_id'),
            // The paper itself. Named only where there is one, so that a request made before a
            // proof could carry its paper still matches what it asked for.
            ...($id('evidence_document_id') === null ? [] : ['evidence_document_id' => $id('evidence_document_id')]),
        ];
    }

    /**
     * Every CHECK on the proof table, plus the three things no constraint can ask.
     *
     * @param  array<string, mixed>  $attributes
     * @return list<string>
     */
    public function attestationProblemsWith(LegalGovernanceAct $act, array $attributes): array
    {
        $problems = [];

        if ($act->record_state !== LegalGovernanceAct::RECORDED) {
            // `premier_act_registration_attests_a_recorded_act`, on the insert. An authority cannot
            // have registered a decision this platform has not recorded.
            $problems[] = 'act_is_not_recorded';
        }

        $payload = $this->attestationPayload($act, $attributes);
        $outcome = (string) $payload['outcome'];

        if (! in_array($outcome, LegalGovernanceActRegistration::OUTCOMES, true)) {
            $problems[] = 'unknown:outcome';
        }

        if ($payload['instrument_kind'] !== null
            && ! in_array($payload['instrument_kind'], LegalGovernanceActRegistration::INSTRUMENTS, true)) {
            $problems[] = 'unknown:instrument_kind';
        }

        if (! in_array($payload['requirement'], GovernanceActKind::REQUIREMENTS, true)) {
            $problems[] = 'unknown:requirement';
        }

        $provenance = (string) ($attributes['provenance'] ?? 'asserted');

        if (! in_array($provenance, ['observed', 'asserted', 'ai_proposed', 'verified'], true)) {
            $problems[] = 'unknown:provenance';
        }

        /*
         * A person is not a model. `ai_proposed` carries a confidence and means a pipeline put this
         * forward for review; a person writing it would be claiming their own reading was a
         * proposal, and the screens then present it with a confidence nobody computed.
         */
        if ($provenance === 'ai_proposed') {
            $problems[] = 'not_recordable_by_a_person:ai_proposed';
        }

        $problems = [
            ...$problems,
            ...$this->outcomeProblems($outcome, $payload),
            ...$this->proofReferenceProblems($act, $payload),
        ];

        return array_values(array_unique($problems));
    }

    /**
     * Raise the approval to transcribe a proof.
     *
     * Asking costs `legal.manage_entities` and deciding costs the operation's own
     * `legal.approve_actions` with a qualified reviewer, which is §18's line: the person who may
     * say *the registrar issued this certificate* is the person who may deal with the registrar.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: ?Approval, 1: list<string>}
     */
    public function requestAttestation(LegalGovernanceAct $act, array $attributes, User $by): array
    {
        $problems = $this->attestationProblemsWith($act, $attributes);
        $paper = $attributes['evidence_document_id'] ?? null;

        // Asked here and not where it is carried out: whoever does that enters what was approved, and named nothing.
        if ($problems === [] && is_numeric($paper) && ! LegalDocument::query()->openToWhoeverAsks()->whereKey((int) $paper)->exists()) {
            $problems = ['unknown:evidence_document_id'];
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        $payload = $this->attestationPayload($act, $attributes);

        return $this->approvals->request(
            ApprovalOperation::GOVERNANCE_REGISTRATION_ATTEST,
            $by,
            $payload,
            legalEntityId: (int) $act->legal_entity_id,
            subjectType: 'legal_governance_act',
            subjectId: (int) $act->id,
            subjectVersion: (string) $act->content_digest,
            idempotencyKey: 'governance_act:'.$act->id.':attest:'.hash('sha256', (string) json_encode($payload)),
        );
    }

    /**
     * What a request to enter a proof of this decision said, for whoever carries it out.
     *
     * @return array<string, mixed> empty where the request is about something else
     */
    public function askedToAttest(LegalGovernanceAct $act, int $approvalId): array
    {
        $payload = Approval::query()
            ->forOperation(ApprovalOperation::GOVERNANCE_REGISTRATION_ATTEST)
            ->where('subject_type', 'legal_governance_act')
            ->where('subject_id', $act->id)
            ->whereKey($approvalId)
            ->first()?->payload;

        return is_array($payload) ? $payload : [];
    }

    /**
     * Write the proof.
     *
     * The approval is consumed BEFORE the insert, because the insert trigger demands
     * `consumed_at is not null` — the row cannot exist until the approval is spent, which is the
     * opposite order from everything else in this class and is the trigger's own requirement.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: ?LegalGovernanceActRegistration, 1: list<string>}
     */
    public function attest(
        LegalGovernanceAct $act,
        array $attributes,
        User $by,
        int $approvalId,
    ): array {
        $problems = $this->attestationProblemsWith($act, $attributes);

        if ($problems !== []) {
            return [null, $problems];
        }

        $payload = $this->attestationPayload($act, $attributes);

        [$consumed, $approvalProblems] = $this->approvals->consume(
            ApprovalOperation::GOVERNANCE_REGISTRATION_ATTEST,
            $approvalId,
            $by,
            $payload,
            reference: 'legal_governance_act:'.$act->id.':registration',
        );

        if ($consumed === null) {
            return [null, $approvalProblems];
        }

        /** @var LegalGovernanceActRegistration $proof */
        $proof = LegalGovernanceActRegistration::query()->create([
            'legal_governance_act_id' => (int) $act->id,
            'legal_entity_id' => (int) $act->legal_entity_id,
            'authority_id' => $payload['authority_id'],
            'external_party' => $payload['external_party'],
            'jurisdiction_id' => $payload['jurisdiction_id'],
            'requirement' => $payload['requirement'],
            'requirement_rule_version_id' => $payload['requirement_rule_version_id'],
            'requirement_basis' => $payload['requirement_basis'],
            'outcome' => $payload['outcome'],
            'filed_on' => $payload['filed_on'],
            'registered_on' => $payload['registered_on'],
            'authority_reference' => $payload['authority_reference'],
            'instrument_kind' => $payload['instrument_kind'],
            'evidence_reference' => $payload['evidence_reference'],
            'evidence_document_id' => $payload['evidence_document_id'] ?? null,
            'legal_entity_registration_id' => $payload['legal_entity_registration_id'],
            'legal_entity_establishment_id' => $payload['legal_entity_establishment_id'],
            'supersedes_registration_id' => $payload['supersedes_registration_id'],
            'provenance' => (string) ($attributes['provenance'] ?? 'asserted'),
            'approval_id' => $consumed->id,
            'recorded_by' => $by->id,
            'recorded_at' => CarbonImmutable::now(),
        ]);

        $this->onTheTrail('proof_recorded', $act, $by, ['proof_id' => (int) $proof->id, 'outcome' => (string) $proof->outcome]);

        return [$proof, []];
    }

    /**
     * What stands between this proof and being retracted.
     *
     * `this_is_the_last_proof_holding_the_entity_in_existence` is **reported and does not block**. A
     * false record has to be correctable, and the honest answer is to let it through and then say
     * so: `premier_entity_legal_existence_names_an_act` fires only on `planned → registered` and
     * never again, so withdrawing the proof does not take `legal_entities.kind` back and nothing
     * recomputes it. The owner has to be told, not stopped.
     *
     * @return list<string>
     */
    public function proofWithdrawalProblemsWith(LegalGovernanceActRegistration $proof, string $reason): array
    {
        $problems = [];

        if ($proof->withdrawn_at !== null) {
            $problems[] = 'already_withdrawn';
        }

        $reason = trim($reason);

        if ($reason === '') {
            $problems[] = 'missing:reason';
        } elseif (mb_strlen($reason) < self::REASON_FLOOR) {
            $problems[] = 'reason_is_too_short';
        }

        return $problems;
    }

    /**
     * Whether this is the only standing proof that an authority registered this entity's existence.
     *
     * Not a refusal. The sentence a screen prints beside the confirmation, because the state it
     * leaves behind — `kind` reading `registered` with nothing behind it — is one nothing else in
     * this platform will ever mention.
     */
    public function isLastProofOfExistence(LegalGovernanceActRegistration $proof): bool
    {
        if (! $proof->isStanding()) {
            return false;
        }

        /** @var LegalGovernanceAct|null $act */
        $act = LegalGovernanceAct::query()->find($proof->legal_governance_act_id);

        if ($act === null || $act->kind !== GovernanceActKind::INCORPORATION) {
            return false;
        }

        $entity = LegalEntity::query()->find($proof->legal_entity_id);

        if ($entity === null || $entity->kind !== LegalEntity::KIND_REGISTERED) {
            return false;
        }

        return ! LegalGovernanceActRegistration::query()
            ->where('legal_entity_id', $proof->legal_entity_id)
            ->whereKeyNot($proof->id)
            ->standing()
            ->whereIn(
                'legal_governance_act_id',
                LegalGovernanceAct::query()
                    ->where('legal_entity_id', $proof->legal_entity_id)
                    ->where('kind', GovernanceActKind::INCORPORATION)
                    ->select('id'),
            )
            ->exists();
    }

    /**
     * @return array<string, mixed>
     */
    public function proofWithdrawalPayload(LegalGovernanceActRegistration $proof, string $reason): array
    {
        return [
            'legal_governance_act_registration_id' => (int) $proof->id,
            'legal_governance_act_id' => (int) $proof->legal_governance_act_id,
            'legal_entity_id' => (int) $proof->legal_entity_id,
            'outcome' => (string) $proof->outcome,
            'authority_reference' => $proof->authority_reference,
            'reason_digest' => hash('sha256', trim($reason)),
        ];
    }

    /**
     * Raise an approval to retract a transcription.
     *
     * Retracting the claim that an authority acted costs what making it cost. The schema was frozen
     * before anybody asked for this, so the registry is the only place it can be charged.
     *
     * @return array{0: ?Approval, 1: list<string>}
     */
    public function requestProofWithdrawal(
        LegalGovernanceActRegistration $proof,
        string $reason,
        User $by,
    ): array {
        $problems = $this->proofWithdrawalProblemsWith($proof, $reason);

        if ($problems !== []) {
            return [null, $problems];
        }

        return $this->asked($proof, $reason, $this->approvals->request(
            ApprovalOperation::GOVERNANCE_REGISTRATION_WITHDRAW,
            $by,
            $this->proofWithdrawalPayload($proof, $reason),
            legalEntityId: (int) $proof->legal_entity_id,
            subjectType: 'legal_governance_act_registration',
            subjectId: (int) $proof->id,
            idempotencyKey: 'governance_registration:'.$proof->id.':withdraw:'.hash('sha256', trim($reason)),
        ));
    }

    /**
     * Retract it, writing the only three columns a later write may touch.
     *
     * @return array{0: ?LegalGovernanceActRegistration, 1: list<string>, 2: list<string>}
     *                                                                                     the third is what the owner has to be told
     *                                                                                     and was not stopped by
     */
    public function withdrawProof(
        LegalGovernanceActRegistration $proof,
        string $reason,
        User $by,
        int $approvalId,
    ): array {
        $problems = $this->proofWithdrawalProblemsWith($proof, $reason);

        if ($problems !== []) {
            return [null, $problems, []];
        }

        // Read before the write, because afterwards it is no longer standing and the answer would
        // always be false.
        $notices = $this->isLastProofOfExistence($proof)
            ? ['this_is_the_last_proof_holding_the_entity_in_existence']
            : [];

        [$consumed, $approvalProblems] = $this->approvals->consume(
            ApprovalOperation::GOVERNANCE_REGISTRATION_WITHDRAW,
            $approvalId,
            $by,
            $this->proofWithdrawalPayload($proof, $reason),
            reference: 'legal_governance_act_registration:'.$proof->id.':withdrawal',
        );

        if ($consumed === null) {
            return [null, $approvalProblems, []];
        }

        $proof->forceFill([
            'withdrawn_at' => CarbonImmutable::now(),
            'withdrawn_by' => $by->id,
            'withdrawal_reason' => trim($reason),
        ])->save();

        $this->audit->log('legal.governance_act.proof_withdrawn', $proof, context: [
            'legal_governance_act_id' => (int) $proof->legal_governance_act_id,
            'was_the_last_proof_of_existence' => $notices !== [],
        ], actor: $by);

        return [$proof->fresh(), [], $notices];
    }

    /**
     * Who did what to which act, on the audit trail.
     *
     * The kind and never the title, the particulars or the reason: some kinds name the people a
     * decision is about, and the trail's readers are not the ones who may read those.
     *
     * @param  array<string, mixed>  $about
     */
    private function onTheTrail(string $what, LegalGovernanceAct $act, User $by, array $about = []): void
    {
        $this->audit->log('legal.governance_act.'.$what, $act, context: ['kind' => (string) $act->kind, ...$about], actor: $by);
    }

    // ── What the database would refuse, said before it refuses it ────────────────────────

    /**
     * What `premier_entity_legal_existence_names_an_act` would say, before anybody PATCHes `kind`.
     *
     * Two answers, not one, and the difference is load-bearing. **`ready`** is about the transition:
     * may this entity move from `planned` to `registered` now. **`supported`** is about the state:
     * does what the record currently says still stand behind it. The trigger fires only on
     * `planned → registered` and never again, so once `kind` is `registered`, withdrawing the proof
     * does not take it back and nothing recomputes — `supported: false` is the only place in this
     * platform that is ever said.
     *
     * The problems are the trigger's own six conditions, each named. Without them the owner meets a
     * raw `check_violation` on a PATCH and nothing in its message says the word governance.
     *
     * @return array{ready: bool, supported: bool, act_id: ?int, proof_id: ?int, problems: list<string>}
     */
    public function existenceReadiness(LegalEntity $entity): array
    {
        /** @var list<LegalGovernanceAct> $acts */
        $acts = LegalGovernanceAct::query()
            ->where('legal_entity_id', $entity->id)
            ->where('kind', GovernanceActKind::INCORPORATION)
            ->orderBy('id')
            ->get()
            ->all();

        if ($acts === []) {
            return $this->existence(false, null, null, ['no_incorporation_act']);
        }

        $problems = [];

        foreach ($acts as $act) {
            $actProblems = [];

            if ($act->record_state === LegalGovernanceAct::DRAFTED) {
                $actProblems[] = 'the_incorporation_act_is_still_a_draft';
            }

            if ($act->record_state === LegalGovernanceAct::WITHDRAWN) {
                $actProblems[] = 'the_incorporation_act_was_withdrawn';
            }

            if ($act->superseded_by_act_id !== null) {
                $actProblems[] = 'the_incorporation_act_has_been_superseded';
            }

            if ($act->decided_on === null) {
                $actProblems[] = 'the_incorporation_act_has_no_decision_date';
            }

            /** @var LegalGovernanceActRegistration|null $proof */
            $proof = LegalGovernanceActRegistration::query()
                ->where('legal_governance_act_id', $act->id)
                ->standing()
                ->orderBy('id')
                ->first();

            if ($proof === null) {
                $withdrawn = LegalGovernanceActRegistration::query()
                    ->where('legal_governance_act_id', $act->id)
                    ->where('outcome', LegalGovernanceActRegistration::REGISTERED)
                    ->whereNotNull('withdrawn_at')
                    ->exists();

                $actProblems[] = $withdrawn ? 'the_proof_was_withdrawn' : 'no_authority_has_registered_it';
            }

            if ($actProblems === []) {
                // One act that satisfies every condition is what the trigger asks for.
                return $this->existence(true, (int) $act->id, (int) $proof?->id, []);
            }

            $problems = [...$problems, ...$actProblems];
        }

        return $this->existence(false, (int) $acts[0]->id, null, array_values(array_unique($problems)));
    }

    /**
     * The same for `premier_entity_lifecycle_follows_an_act`.
     *
     * A move needs a recorded `lifecycle_transition` act whose particulars name THIS from-status and
     * THIS to-status — not merely a lifecycle act — and a dissolution needs the registration as
     * well. The particulars are matched as the trigger matches them, by `from_status` and
     * `to_status`, because a mismatch there is the one failure whose cause is invisible on the
     * screen: the act exists, it is recorded, and it is about a different move.
     *
     * @return array{ready: bool, act_id: ?int, problems: list<string>}
     */
    public function lifecycleReadiness(LegalEntity $entity, string $toStatus): array
    {
        /** @var list<LegalGovernanceAct> $acts */
        $acts = LegalGovernanceAct::query()
            ->where('legal_entity_id', $entity->id)
            ->where('kind', GovernanceActKind::LIFECYCLE_TRANSITION)
            ->where('particulars->from_status', (string) $entity->status)
            ->where('particulars->to_status', $toStatus)
            ->orderBy('id')
            ->get()
            ->all();

        if ($acts === []) {
            return ['ready' => false, 'act_id' => null, 'problems' => ['no_lifecycle_act_for_this_move']];
        }

        $problems = [];

        foreach ($acts as $act) {
            $actProblems = [];

            if ($act->record_state === LegalGovernanceAct::DRAFTED) {
                $actProblems[] = 'the_lifecycle_act_is_still_a_draft';
            }

            if ($act->record_state === LegalGovernanceAct::WITHDRAWN) {
                $actProblems[] = 'the_lifecycle_act_was_withdrawn';
            }

            if ($act->superseded_by_act_id !== null) {
                $actProblems[] = 'the_lifecycle_act_has_been_superseded';
            }

            if ($act->decided_on === null) {
                $actProblems[] = 'the_lifecycle_act_has_no_decision_date';
            }

            // A dissolution takes the registrar as well as the board: a company is not dissolved
            // because its own shareholders said so.
            if ($toStatus === 'dissolved') {
                $registered = LegalGovernanceActRegistration::query()
                    ->where('legal_governance_act_id', $act->id)
                    ->standing()
                    ->exists();

                if (! $registered) {
                    $actProblems[] = 'a_dissolution_needs_the_registrar_and_not_only_the_board';
                }
            }

            if ($actProblems === []) {
                return ['ready' => true, 'act_id' => (int) $act->id, 'problems' => []];
            }

            $problems = [...$problems, ...$actProblems];
        }

        return [
            'ready' => false,
            'act_id' => (int) $acts[0]->id,
            'problems' => array_values(array_unique($problems)),
        ];
    }

    /**
     * @param  list<string>  $problems
     * @return array{ready: bool, supported: bool, act_id: ?int, proof_id: ?int, problems: list<string>}
     */
    private function existence(bool $ready, ?int $actId, ?int $proofId, array $problems): array
    {
        return [
            'ready' => $ready,
            // The same question asked of the state rather than of the transition. They part company
            // exactly once: a registered entity whose proof has since been withdrawn.
            'supported' => $ready,
            'act_id' => $actId,
            'proof_id' => $proofId,
            'problems' => $problems,
        ];
    }

    // ── The gates' own parts ──────────────────────────────────────────────────────────────

    /**
     * The columns of {@see GovernanceActKind::SIGNED_COLUMNS}, read off a stored act.
     *
     * So that `recordProblemsWith()` and the digest check run against what is on file rather than
     * against a request body somebody may have changed since.
     *
     * @return array<string, mixed>
     */
    private function columnsOf(LegalGovernanceAct $act): array
    {
        $out = [];

        foreach (GovernanceActKind::SIGNED_COLUMNS as $column) {
            $out[$column] = $act->{$column};
        }

        return $out;
    }

    /**
     * A request body narrowed to the columns an act holds, with its blanks normalised.
     *
     * One place, so `draft()` and `reviseDraft()` write the same thing and digest the same thing.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function columnsFrom(int $entityId, array $attributes): array
    {
        $date = static fn (string $key): ?string => ($attributes[$key] ?? null) === null
            || trim((string) $attributes[$key]) === ''
                ? null
                : CarbonImmutable::parse((string) $attributes[$key])->toDateString();

        $text = static fn (string $key): ?string => ($attributes[$key] ?? null) === null
            || trim((string) $attributes[$key]) === ''
                ? null
                : trim((string) $attributes[$key]);

        $id = static fn (string $key): ?int => ($attributes[$key] ?? null) === null
            ? null
            : (int) $attributes[$key];

        return [
            'legal_entity_id' => $entityId,
            'kind' => (string) ($attributes['kind'] ?? ''),
            'title' => trim((string) ($attributes['title'] ?? '')),
            'title_ar' => $text('title_ar'),
            'particulars' => ActReferences::withWhatItSaysNow(
                $entityId,
                is_array($attributes['particulars'] ?? null) ? $attributes['particulars'] : [],
            ),
            'decided_by_body' => $text('decided_by_body'),
            'body_detail' => $text('body_detail'),
            'decision_mode' => (string) ($attributes['decision_mode'] ?? ''),
            'decided_on' => $date('decided_on'),
            // The CHECK is `(decided_on is null) = decided_on_is_unknown`, so this is not the
            // caller's to assert: a date and a claim that there is none cannot both be true.
            'decided_on_is_unknown' => $date('decided_on') === null,
            'operative_from' => $date('operative_from'),
            'operative_to' => $date('operative_to'),
            'minute_reference' => $text('minute_reference'),
            'subject_type' => $text('subject_type'),
            'subject_id' => $id('subject_id'),
            'authorising_act_id' => $id('authorising_act_id'),
            'supersedes_act_id' => $id('supersedes_act_id'),
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return list<string>
     */
    private function subjectProblems(array $attributes, int $entityId): array
    {
        $type = $attributes['subject_type'] ?? null;
        $id = $attributes['subject_id'] ?? null;

        if (($type === null) !== ($id === null)) {
            return ['subject_is_not_whole'];
        }

        if ($type === null) {
            return [];
        }

        $tables = [
            'legal_entity' => 'legal_entities',
            'legal_entity_establishment' => 'legal_entity_establishments',
            'legal_entity_registration' => 'legal_entity_registrations',
            'legal_governance_act' => 'legal_governance_acts',
        ];

        if (! array_key_exists((string) $type, $tables)) {
            return ['unknown:subject_type'];
        }

        // On the pair, not on the id: a subject in another entity is a cross-entity reference, and
        // the composite foreign key the migration added is what refuses it in the database.
        $column = $type === 'legal_entity' ? 'id' : 'legal_entity_id';

        $exists = DB::table($tables[(string) $type])
            ->where('id', (int) $id)
            ->where($column, $entityId)
            ->exists();

        return $exists ? [] : ['unknown:subject'];
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return list<string>
     */
    private function dateProblems(LegalEntity $entity, array $attributes): array
    {
        $problems = [];

        $decided = $attributes['decided_on'] ?? null;

        if ($decided !== null && trim((string) $decided) !== '') {
            if ((new EntityClock)->isYetToCome($entity, CarbonImmutable::parse((string) $decided)->toDateString())) {
                $problems[] = 'decided_on_is_in_the_future';
            }
        }

        $from = $attributes['operative_from'] ?? null;
        $to = $attributes['operative_to'] ?? null;

        if ($from !== null && $to !== null && trim((string) $from) !== '' && trim((string) $to) !== ''
            && CarbonImmutable::parse((string) $to)->lessThan(CarbonImmutable::parse((string) $from))) {
            $problems[] = 'period_is_not_ordered';
        }

        return $problems;
    }

    /**
     * The two acts this one points at, and the three things only a stored row can be wrong about.
     *
     * @param  array<string, mixed>  $attributes
     * @return list<string>
     */
    private function relativeProblems(array $attributes, int $entityId, ?LegalGovernanceAct $existing): array
    {
        $problems = [];

        foreach (['authorising_act_id' => 'authorising_act', 'supersedes_act_id' => 'superseded_act'] as $column => $name) {
            $id = $attributes[$column] ?? null;

            if ($id === null) {
                continue;
            }

            if ($existing !== null && (int) $id === (int) $existing->id) {
                $problems[] = 'not_own_relative';

                continue;
            }

            /** @var LegalGovernanceAct|null $relative */
            $relative = LegalGovernanceAct::query()
                ->where('legal_entity_id', $entityId)
                ->find((int) $id);

            if ($relative === null) {
                $problems[] = 'unknown:'.$name;

                continue;
            }

            if ($column === 'authorising_act_id') {
                $problems = [...$problems, ...$this->authorisationProblems($relative, $attributes)];

                continue;
            }

            if ($relative->record_state !== LegalGovernanceAct::RECORDED) {
                $problems[] = 'superseded_act_is_not_recorded';
            }

            if ($relative->superseded_by_act_id !== null) {
                $problems[] = 'superseded_act_is_already_superseded';
            }
        }

        return $problems;
    }

    /**
     * An authorising act has to be standing, able to authorise, and operative on the day.
     *
     * The third is the one no constraint asks: a delegation that expired in March did not authorise
     * a decision taken in June, and nothing in the schema compares the two dates.
     *
     * @param  array<string, mixed>  $attributes
     * @return list<string>
     */
    private function authorisationProblems(LegalGovernanceAct $relative, array $attributes): array
    {
        $problems = [];

        if ($relative->record_state !== LegalGovernanceAct::RECORDED) {
            $problems[] = 'authorising_act_is_not_standing';
        }

        if (! in_array($relative->kind, [
            GovernanceActKind::DELEGATION_OF_AUTHORITY,
            GovernanceActKind::SIGNATORY_AUTHORITY,
            GovernanceActKind::CONSTITUTIONAL_AMENDMENT,
            GovernanceActKind::SHAREHOLDER_MEETING,
            GovernanceActKind::INCORPORATION,
            // Decisions that others carry out: a resolution to appoint a signatory, a merger and the
            // transfers in it, an expansion and what is opened for it, a liquidation and its steps.
            GovernanceActKind::RESOLUTION_OTHER,
            GovernanceActKind::REORGANISATION,
            GovernanceActKind::EXPANSION_DECISION,
            GovernanceActKind::LIQUIDATION_COMMENCEMENT,
        ], true)) {
            $problems[] = 'authorising_act_may_not_authorise';
        }

        $decided = $attributes['decided_on'] ?? null;

        if ($decided === null || trim((string) $decided) === '') {
            return $problems;
        }

        $on = CarbonImmutable::parse((string) $decided)->startOfDay();
        $from = $relative->operative_from;
        $to = $relative->operative_to;

        if (($from !== null && $on->lessThan($from->startOfDay()))
            || ($to !== null && $on->greaterThan($to->endOfDay()))) {
            $problems[] = 'the_authorising_act_was_not_operative_on_that_date';
        }

        return $problems;
    }

    /**
     * The four conditions on `registered` and the three on the lesser outcomes.
     *
     * `registration_names_its_authority_and_reference` is the central constraint of the proof table:
     * saying the world moved takes a date, a named counterpart, a quoted reference and an instrument
     * kind — four facts about an outside party, not a flag. A drafting workflow, an import, a
     * nightly job and a model pipeline have nothing to put in any of them, which is the point.
     *
     * `filing_is_dated` and `refusal_is_dated` are the coupling no design noticed: a `registered`
     * proof needs BOTH `filed_on` and `registered_on`, because a registration that was never filed
     * is not a registration. An imported history holding only the certificate has to invent a filing
     * date or be refused — refused, and told which date is missing, because inventing it would put a
     * date on the record that nobody read off an instrument.
     *
     * @param  array<string, mixed>  $payload
     * @return list<string>
     */
    private function outcomeProblems(string $outcome, array $payload): array
    {
        $problems = [];

        if ($outcome === LegalGovernanceActRegistration::REGISTERED) {
            foreach ([
                'registered_on' => 'missing:registered_on',
                'external_party' => 'missing:external_party',
                'authority_reference' => 'missing:authority_reference',
                'instrument_kind' => 'missing:instrument_kind',
            ] as $column => $key) {
                if ($payload[$column] === null) {
                    $problems[] = $key;
                }
            }
        }

        if ($outcome !== LegalGovernanceActRegistration::NOT_FILED && $payload['filed_on'] === null) {
            $problems[] = 'missing:filed_on';
        }

        if ($outcome !== LegalGovernanceActRegistration::NOT_FILED && $payload['external_party'] === null) {
            $problems[] = 'missing:external_party';
        }

        if ($payload['authority_reference'] !== null && $outcome !== LegalGovernanceActRegistration::REGISTERED) {
            $problems[] = 'reference_needs_a_registered_outcome';
        }

        if ($payload['registered_on'] !== null && $outcome !== LegalGovernanceActRegistration::REGISTERED) {
            $problems[] = 'reference_needs_a_registered_outcome';
        }

        // `not_required_states_why`: an assertion names its ground, as a cited rule version or in
        // words. "No registration is needed" with neither is an opinion with no author.
        if ($payload['requirement'] === GovernanceActKind::REGISTRATION_NOT_REQUIRED
            && $payload['requirement_rule_version_id'] === null
            && $payload['requirement_basis'] === null) {
            $problems[] = 'not_required_states_no_ground';
        }

        return $problems;
    }

    /**
     * The rows this proof points at, each checked on the entity as well as the id.
     *
     * And the one thing no constraint can ask: that a second standing `registered` proof from the
     * same counterpart names the one it supersedes. Two certificates from one registrar for one act,
     * both standing, is a record that cannot be read — and the schema cannot express it, because
     * "the same counterpart" is a name in a text column.
     *
     * @param  array<string, mixed>  $payload
     * @return list<string>
     */
    private function proofReferenceProblems(LegalGovernanceAct $act, array $payload): array
    {
        $problems = [];
        $entityId = (int) $act->legal_entity_id;

        foreach ([
            'legal_entity_registration_id' => ['legal_entity_registrations', 'unknown:entity_registration'],
            'legal_entity_establishment_id' => ['legal_entity_establishments', 'unknown:establishment'],
            'evidence_document_id' => ['legal_documents', 'unknown:evidence_document_id'],
        ] as $column => [$table, $key]) {
            if (($payload[$column] ?? null) === null) {
                continue;
            }

            $exists = DB::table($table)
                ->where('id', $payload[$column])
                ->where('legal_entity_id', $entityId)
                ->exists();

            if (! $exists) {
                $problems[] = $key;
            }
        }

        // "The law asks for no registration" is said by an approved rule and by no draft or invention.
        if ($payload['requirement_rule_version_id'] !== null && ! LegalRuleVersion::query()
            ->real()
            ->whereIn('status', LegalRuleVersion::READABLE)
            ->whereKey($payload['requirement_rule_version_id'])
            ->exists()) {
            $problems[] = 'the_ground_is_not_an_approved_rule';
        }

        if ($payload['supersedes_registration_id'] !== null) {
            // What it replaces is a proof of the same decision, and one that nobody has taken back.
            $exists = LegalGovernanceActRegistration::query()
                ->where('legal_governance_act_id', $act->id)
                ->whereNull('withdrawn_at')
                ->whereKey($payload['supersedes_registration_id'])
                ->exists();

            if (! $exists) {
                $problems[] = 'unknown:superseded_registration';
            }
        }

        if ($payload['outcome'] === LegalGovernanceActRegistration::REGISTERED && $payload['external_party'] !== null) {
            $standing = LegalGovernanceActRegistration::query()
                ->where('legal_governance_act_id', $act->id)
                ->where('external_party', $payload['external_party'])
                ->standing()
                ->whereDoesntHave('replacement')
                ->when($payload['supersedes_registration_id'], static fn ($q, int $replaced) => $q->whereKeyNot($replaced))
                ->exists();

            if ($standing) {
                $problems[] = 'another_proof_from_this_counterpart_stands';
            }
        }

        return $problems;
    }

    private function minuteIsTaken(int $entityId, string $reference, ?LegalGovernanceAct $existing): bool
    {
        return LegalGovernanceAct::query()
            ->where('legal_entity_id', $entityId)
            ->where('minute_reference', $reference)
            ->when($existing !== null, fn ($q) => $q->whereKeyNot($existing?->id))
            ->exists();
    }

    /**
     * The pending requests to record this act, which an edit or a discard has to close.
     *
     * @return list<Approval>
     */
    private function pendingRecordingApprovals(LegalGovernanceAct $act): array
    {
        return Approval::query()
            ->withoutGlobalScopes()
            ->where('operation', ApprovalOperation::GOVERNANCE_ACT_RECORD)
            ->where('subject_type', 'legal_governance_act')
            ->where('subject_id', $act->id)
            ->where('status', Approval::PENDING)
            ->get()
            ->all();
    }
}
