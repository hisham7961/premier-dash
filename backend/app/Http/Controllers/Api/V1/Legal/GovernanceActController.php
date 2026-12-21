<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Governance\GovernanceActKind;
use App\Domain\Legal\Governance\GovernanceRegistry;
use App\Http\Controllers\Controller;
use App\Models\LegalEntity;
use App\Models\LegalGovernanceAct;
use App\Models\LegalGovernanceActRegistration;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * §18's register: what a body decided, and the separate proof an authority acted on it.
 *
 * Every write goes through {@see GovernanceRegistry}, which is the only writer of both tables and
 * the only place an approval for one is composed. This controller validates shapes, applies §5's
 * masking on the way out, and turns a list of problem keys into a 422 — it decides nothing.
 *
 * ## The masking, and what it costs the filters
 *
 * Twelve of the twenty-five kinds are `sensitive`: a share transfer, a UBO change, an officer
 * change. Their title and particulars name people, so a reader without
 * `legal.view_sensitive_parties` gets the kind, the dates, the state and the proofs, and not the
 * words. `title_ar` is masked by name alongside `title`, because masking the English title and
 * publishing the Arabic one returns the protected name one field lower down — on a payload that
 * visibly looks masked.
 *
 * The index therefore filters on `kind`, `record_state`, the decision dates and whether a proof
 * stands, and on nothing else. A `?title=` filter is a binary search over content the reader may
 * not read: ask it two hundred times and the masking has told you the title. That is why the
 * filters are a closed list here rather than whatever the client sends.
 *
 * ## Where the approval is decided
 *
 * Not here. M5e adds no approval surface: the second person decides on the existing
 * `/legal/approvals/{id}/approval` route, and this module's own screen is where they read the act
 * — masked, as everywhere else. The one reason the payload carries no title is that the approvals
 * queue has no notion of this permission.
 */
final class GovernanceActController extends Controller
{
    public function __construct(private readonly GovernanceRegistry $registry) {}

    /**
     * The vocabulary a client needs before it can render a form.
     *
     * The `fact-keys` precedent: a catalogue, not anybody's data, so it costs `legal.view` alone.
     * A screen also needs it to name a masked act by its kind — which is the one thing about a
     * sensitive act that is never masked, because `sensitive` already says a shareholder was
     * recorded.
     */
    public function kinds(): JsonResponse
    {
        $kinds = [];

        foreach (GovernanceActKind::catalogue() as $key => [$sensitive, $required, $optional, $mayCause, $requirement]) {
            $kinds[] = [
                'key' => $key,
                'sensitive' => $sensitive,
                'required_particulars' => $required,
                'optional_particulars' => $optional,
                'may_cause' => $mayCause,
                'default_requirement' => $requirement,
            ];
        }

        return response()->json([
            'data' => $kinds,
            'meta' => [
                'bodies' => GovernanceActKind::BODIES,
                'decision_modes' => GovernanceActKind::DECISION_MODES,
                'record_states' => LegalGovernanceAct::RECORD_STATES,
                'outcomes' => LegalGovernanceActRegistration::OUTCOMES,
                'instruments' => LegalGovernanceActRegistration::INSTRUMENTS,
                'requirements' => GovernanceActKind::REQUIREMENTS,
                'sensitive_kinds' => GovernanceActKind::sensitiveKinds(),
            ],
        ]);
    }

    /**
     * The register for one entity.
     *
     * 404 for an entity out of scope, never 403: a 403 would confirm the entity exists.
     */
    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['sometimes', 'string', 'in:'.implode(',', GovernanceActKind::all())],
            'record_state' => ['sometimes', 'string', 'in:'.implode(',', LegalGovernanceAct::RECORD_STATES)],
            'decided_from' => ['sometimes', 'date'],
            'decided_to' => ['sometimes', 'date'],
            'registered' => ['sometimes', 'boolean'],
        ]);

        $query = LegalGovernanceAct::query()
            ->where('legal_entity_id', $entity->id)
            ->when($data['kind'] ?? null, fn ($q, $kind) => $q->where('kind', $kind))
            ->when($data['record_state'] ?? null, fn ($q, $state) => $q->where('record_state', $state))
            ->when($data['decided_from'] ?? null, fn ($q, $from) => $q->whereDate('decided_on', '>=', $from))
            ->when($data['decided_to'] ?? null, fn ($q, $to) => $q->whereDate('decided_on', '<=', $to))
            ->when(
                array_key_exists('registered', $data),
                fn ($q) => $request->boolean('registered')
                    ? $q->whereHas('registrations', fn ($r) => $r->standing())
                    : $q->whereDoesntHave('registrations', fn ($r) => $r->standing()),
            )
            ->orderByDesc('decided_on')
            ->orderByDesc('id');

        return response()->json([
            'data' => $query->get()->map(fn (LegalGovernanceAct $act) => $this->present($act, $request))->all(),
            'meta' => [
                'legal_entity_id' => (int) $entity->id,
                'note' => 'A recorded act is this platform\'s record of a decision. It does not '
                    .'incorporate, authorise, transfer ownership or dissolve anything; the separate '
                    .'proof below each act is what an authority did about it.',
                'note_ar' => 'الفعل المسجَّل هو سِجلّ هذه المنصّة لقرارٍ اتُّخذ. وهو لا يؤسّس شركةً ولا '
                    .'يفوّض ولا ينقل ملكيةً ولا يحلّ شيئاً؛ والإثبات المنفصل تحت كل فعل هو ما فعلته الجهة.',
            ],
        ]);
    }

    /** One act, with its proofs, its supersession chain and the approval that recorded it. */
    public function show(Request $request, LegalEntity $entity, LegalGovernanceAct $act): JsonResponse
    {
        $this->belongsTo($act, $entity);

        return response()->json([
            'data' => [
                ...$this->present($act, $request),
                'registrations' => $act->registrations()
                    ->orderBy('id')
                    ->get()
                    ->map(fn (LegalGovernanceActRegistration $proof) => $this->presentProof($proof))
                    ->all(),
                'supersedes' => $this->summarise($act->supersedes_act_id, $request),
                'superseded_by' => $this->summarise($act->superseded_by_act_id, $request),
                'authorised_by' => $this->summarise($act->authorising_act_id, $request),
            ],
            'meta' => ['legal_entity_id' => (int) $entity->id],
        ]);
    }

    /**
     * What the database would refuse about this entity's standing, said before it refuses it.
     *
     * The one read whose purpose is to turn a `check_violation` into a sentence. Every status this
     * entity could move to is answered, because the owner choosing a move needs to know which ones
     * are open before they pick one.
     */
    public function standing(LegalEntity $entity): JsonResponse
    {
        $lifecycle = [];

        foreach (LegalEntity::STATUSES as $status) {
            if ($status === $entity->status) {
                continue;
            }

            $lifecycle[$status] = $this->registry->lifecycleReadiness($entity, $status);
        }

        return response()->json([
            'data' => [
                'existence' => $this->registry->existenceReadiness($entity),
                'lifecycle' => $lifecycle,
            ],
            'meta' => [
                'legal_entity_id' => (int) $entity->id,
                'kind' => $entity->kind,
                'status' => $entity->status,
                'note' => 'Local governance workflows and draft resolutions do not legally '
                    .'incorporate, authorize, transfer ownership or dissolve a company.',
                'note_ar' => 'إجراءات الحوكمة المحلية ومسودات القرارات لا تؤسّس شركةً قانونياً ولا '
                    .'تفوّض ولا تنقل ملكيةً ولا تحلّ شركة.',
            ],
        ]);
    }

    public function store(Request $request, LegalEntity $entity): JsonResponse
    {
        [$act, $problems] = $this->registry->draft(
            (int) $entity->id,
            $this->actPayload($request),
            $this->user($request),
        );

        if ($act === null) {
            return $this->refused($problems);
        }

        return response()->json(['data' => $this->present($act, $request)], 201);
    }

    public function update(Request $request, LegalEntity $entity, LegalGovernanceAct $act): JsonResponse
    {
        $this->belongsTo($act, $entity);

        [$revised, $problems] = $this->registry->reviseDraft(
            $act,
            $this->actPayload($request),
            $this->user($request),
        );

        if ($revised === null) {
            return $this->refused($problems);
        }

        return response()->json(['data' => $this->present($revised, $request)]);
    }

    public function destroy(Request $request, LegalEntity $entity, LegalGovernanceAct $act): JsonResponse
    {
        $this->belongsTo($act, $entity);

        [$discarded, $problems] = $this->registry->discardDraft($act, $this->user($request));

        if (! $discarded) {
            return $this->refused($problems);
        }

        return response()->json(['data' => ['discarded' => true]]);
    }

    /** Ask for the recording. A noun, because it asks; `record` below is the verb that acts. */
    public function requestRecording(Request $request, LegalEntity $entity, LegalGovernanceAct $act): JsonResponse
    {
        $this->belongsTo($act, $entity);

        [$approval, $problems] = $this->registry->requestRecording($act, $this->user($request));

        if ($approval === null) {
            return $this->refused($problems);
        }

        return response()->json([
            'data' => ['approval_id' => (int) $approval->id, 'status' => $approval->status],
            'meta' => [
                'note' => 'A second person decides this in the approvals queue. They read the act '
                    .'here, where the masking applies; the request itself carries no title.',
            ],
        ], 202);
    }

    public function record(Request $request, LegalEntity $entity, LegalGovernanceAct $act): JsonResponse
    {
        $this->belongsTo($act, $entity);

        $data = $request->validate(['approval_id' => ['required', 'integer']]);

        [$recorded, $problems] = $this->registry->record(
            $act,
            $this->user($request),
            (int) $data['approval_id'],
        );

        if ($recorded === null) {
            return $this->refused($problems);
        }

        return response()->json(['data' => $this->present($recorded, $request)]);
    }

    public function requestWithdrawal(Request $request, LegalEntity $entity, LegalGovernanceAct $act): JsonResponse
    {
        $this->belongsTo($act, $entity);

        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);

        [$approval, $problems] = $this->registry->requestWithdrawal(
            $act,
            (string) $data['reason'],
            $this->user($request),
        );

        if ($approval === null) {
            return $this->refused($problems);
        }

        return response()->json([
            'data' => ['approval_id' => (int) $approval->id, 'status' => $approval->status],
        ], 202);
    }

    public function withdraw(Request $request, LegalEntity $entity, LegalGovernanceAct $act): JsonResponse
    {
        $this->belongsTo($act, $entity);

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
            'approval_id' => ['sometimes', 'integer'],
        ]);

        [$withdrawn, $problems] = $this->registry->withdraw(
            $act,
            (string) $data['reason'],
            $this->user($request),
            isset($data['approval_id']) ? (int) $data['approval_id'] : null,
        );

        if ($withdrawn === null) {
            return $this->refused($problems);
        }

        return response()->json(['data' => $this->present($withdrawn, $request)]);
    }

    /**
     * Mark a recorded act superseded by one that replaces it.
     *
     * No approval of its own: the successor's own recording approval is the second person on the
     * correction. The successor must already be recorded and must already name this act, because
     * `supersedes_act_id` is frozen once recorded — so the order is draft the replacement naming
     * its predecessor, record it, then mark the old one superseded.
     */
    public function supersede(Request $request, LegalEntity $entity, LegalGovernanceAct $act): JsonResponse
    {
        $this->belongsTo($act, $entity);

        $data = $request->validate([
            'successor_act_id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'max:2000'],
        ]);

        /** @var LegalGovernanceAct|null $successor */
        $successor = LegalGovernanceAct::query()
            ->where('legal_entity_id', $entity->id)
            ->find((int) $data['successor_act_id']);

        if ($successor === null) {
            return $this->refused(['unknown:successor']);
        }

        [$superseded, $problems] = $this->registry->supersede(
            $act,
            $successor,
            (string) $data['reason'],
            $this->user($request),
        );

        if ($superseded === null) {
            return $this->refused($problems);
        }

        return response()->json(['data' => $this->present($superseded, $request)]);
    }

    public function requestAttestation(Request $request, LegalEntity $entity, LegalGovernanceAct $act): JsonResponse
    {
        $this->belongsTo($act, $entity);

        [$approval, $problems] = $this->registry->requestAttestation(
            $act,
            $this->proofPayload($request),
            $this->user($request),
        );

        if ($approval === null) {
            return $this->refused($problems);
        }

        return response()->json([
            'data' => ['approval_id' => (int) $approval->id, 'status' => $approval->status],
            'meta' => [
                'note' => 'A proof is immutable from birth, so everything it will ever say is in '
                    .'this request. There is nothing to revise afterwards.',
            ],
        ], 202);
    }

    public function attest(Request $request, LegalEntity $entity, LegalGovernanceAct $act): JsonResponse
    {
        $this->belongsTo($act, $entity);

        $data = $request->validate(['approval_id' => ['required', 'integer']]);

        [$proof, $problems] = $this->registry->attest(
            $act,
            $this->proofPayload($request),
            $this->user($request),
            (int) $data['approval_id'],
        );

        if ($proof === null) {
            return $this->refused($problems);
        }

        return response()->json(['data' => $this->presentProof($proof)], 201);
    }

    public function requestProofWithdrawal(
        Request $request,
        LegalEntity $entity,
        LegalGovernanceAct $act,
        LegalGovernanceActRegistration $registration,
    ): JsonResponse {
        $this->belongsTo($act, $entity);
        $this->proofBelongsTo($registration, $act);

        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);

        [$approval, $problems] = $this->registry->requestProofWithdrawal(
            $registration,
            (string) $data['reason'],
            $this->user($request),
        );

        if ($approval === null) {
            return $this->refused($problems);
        }

        return response()->json([
            'data' => ['approval_id' => (int) $approval->id, 'status' => $approval->status],
            'meta' => [
                // Said when it is asked for as well as when it is done: the owner decides whether
                // to ask, and this is the consequence they are deciding about.
                'notices' => $this->registry->isLastProofOfExistence($registration)
                    ? ['this_is_the_last_proof_holding_the_entity_in_existence']
                    : [],
            ],
        ], 202);
    }

    public function withdrawProof(
        Request $request,
        LegalEntity $entity,
        LegalGovernanceAct $act,
        LegalGovernanceActRegistration $registration,
    ): JsonResponse {
        $this->belongsTo($act, $entity);
        $this->proofBelongsTo($registration, $act);

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
            'approval_id' => ['required', 'integer'],
        ]);

        [$withdrawn, $problems, $notices] = $this->registry->withdrawProof(
            $registration,
            (string) $data['reason'],
            $this->user($request),
            (int) $data['approval_id'],
        );

        if ($withdrawn === null) {
            return $this->refused($problems);
        }

        return response()->json([
            'data' => $this->presentProof($withdrawn),
            // Reported on success, because it did not block: `legal_entities.kind` still reads
            // whatever it read, and nothing recomputes it.
            'meta' => ['notices' => $notices],
        ]);
    }

    // ── Presentation ─────────────────────────────────────────────────────────────────────

    /**
     * One act, masked for a reader without `legal.view_sensitive_parties`.
     *
     * Both titles are masked together. Masking the English one and publishing the Arabic one
     * returns the protected name a field lower down, on a payload that visibly looks masked —
     * which is worse than not masking at all, because the screen says it is protected.
     *
     * The kind, the dates, the body and the state are published either way: they disclose that a
     * share transfer was recorded, which is exactly what `sensitive` already says, and withholding
     * them would make the register unreadable rather than private.
     *
     * @return array<string, mixed>
     */
    private function present(LegalGovernanceAct $act, Request $request): array
    {
        $masked = GovernanceActKind::isSensitive((string) $act->kind) && ! $this->maySeeParties($request);

        return [
            'id' => (int) $act->id,
            'kind' => $act->kind,
            'sensitive' => GovernanceActKind::isSensitive((string) $act->kind),
            'masked' => $masked,
            'title' => $masked ? null : $act->title,
            'title_ar' => $masked ? null : $act->title_ar,
            'particulars' => $masked ? null : ($act->particulars ?? []),
            'record_state' => $act->record_state,
            'decided_by_body' => $act->decided_by_body,
            'body_detail' => $masked ? null : $act->body_detail,
            'decision_mode' => $act->decision_mode,
            'decided_on' => $act->decided_on?->toDateString(),
            'decided_on_is_unknown' => (bool) $act->decided_on_is_unknown,
            'operative_from' => $act->operative_from?->toDateString(),
            'operative_to' => $act->operative_to?->toDateString(),
            'minute_reference' => $masked ? null : $act->minute_reference,
            'subject_type' => $act->subject_type,
            'subject_id' => $act->subject_id === null ? null : (int) $act->subject_id,
            'content_digest' => $act->content_digest,
            'approval_id' => $act->approval_id === null ? null : (int) $act->approval_id,
            'recorded_at' => $act->recorded_at?->toIso8601String(),
            'settled_reason' => $masked ? null : $act->settled_reason,
            'settled_at' => $act->settled_at?->toIso8601String(),
            'default_requirement' => GovernanceActKind::defaultRequirement((string) $act->kind),
            'may_cause' => GovernanceActKind::mayCause((string) $act->kind),
        ];
    }

    /**
     * A proof, unmasked.
     *
     * A registrar is not a sensitive party: a certificate number and the name of a government
     * department are the opposite of private, and they are what makes the proof checkable against
     * the registry it came from. §5 masks the people a decision is about, not the authorities.
     *
     * @return array<string, mixed>
     */
    private function presentProof(LegalGovernanceActRegistration $proof): array
    {
        return [
            'id' => (int) $proof->id,
            'legal_governance_act_id' => (int) $proof->legal_governance_act_id,
            'outcome' => $proof->outcome,
            'standing' => $proof->isStanding(),
            'requirement' => $proof->requirement,
            'requirement_basis' => $proof->requirement_basis,
            'external_party' => $proof->external_party,
            'authority_id' => $proof->authority_id === null ? null : (int) $proof->authority_id,
            'jurisdiction_id' => $proof->jurisdiction_id === null ? null : (int) $proof->jurisdiction_id,
            'filed_on' => $proof->filed_on?->toDateString(),
            'registered_on' => $proof->registered_on?->toDateString(),
            'authority_reference' => $proof->authority_reference,
            'instrument_kind' => $proof->instrument_kind,
            'evidence_reference' => $proof->evidence_reference,
            'provenance' => $proof->provenance,
            'confidence' => $proof->confidence,
            'supersedes_registration_id' => $proof->supersedes_registration_id === null
                ? null
                : (int) $proof->supersedes_registration_id,
            'recorded_at' => $proof->recorded_at?->toIso8601String(),
            'withdrawn_at' => $proof->withdrawn_at?->toIso8601String(),
            'withdrawal_reason' => $proof->withdrawal_reason,
        ];
    }

    /**
     * A related act in one line, masked the same way.
     *
     * @return array<string, mixed>|null
     */
    private function summarise(?int $id, Request $request): ?array
    {
        if ($id === null) {
            return null;
        }

        /** @var LegalGovernanceAct|null $act */
        $act = LegalGovernanceAct::query()->find($id);

        if ($act === null) {
            return null;
        }

        $masked = GovernanceActKind::isSensitive((string) $act->kind) && ! $this->maySeeParties($request);

        return [
            'id' => (int) $act->id,
            'kind' => $act->kind,
            'masked' => $masked,
            'title' => $masked ? null : $act->title,
            'record_state' => $act->record_state,
            'decided_on' => $act->decided_on?->toDateString(),
        ];
    }

    // ── The shapes ───────────────────────────────────────────────────────────────────────

    /**
     * @return array<string, mixed>
     */
    private function actPayload(Request $request): array
    {
        return $request->validate([
            'kind' => ['required', 'string'],
            'title' => ['required', 'string', 'max:500'],
            'title_ar' => ['sometimes', 'nullable', 'string', 'max:500'],
            'particulars' => ['sometimes', 'array'],
            'decided_by_body' => ['sometimes', 'nullable', 'string'],
            'body_detail' => ['sometimes', 'nullable', 'string', 'max:500'],
            'decision_mode' => ['required', 'string'],
            // Nullable, and the registry derives `decided_on_is_unknown` from it: the CHECK is
            // `(decided_on is null) = decided_on_is_unknown`, so a caller asserting both can
            // assert a contradiction.
            'decided_on' => ['sometimes', 'nullable', 'date'],
            'operative_from' => ['sometimes', 'nullable', 'date'],
            'operative_to' => ['sometimes', 'nullable', 'date'],
            'minute_reference' => ['sometimes', 'nullable', 'string', 'max:200'],
            'subject_type' => ['sometimes', 'nullable', 'string'],
            'subject_id' => ['sometimes', 'nullable', 'integer'],
            'authorising_act_id' => ['sometimes', 'nullable', 'integer'],
            'supersedes_act_id' => ['sometimes', 'nullable', 'integer'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function proofPayload(Request $request): array
    {
        return $request->validate([
            'outcome' => ['required', 'string'],
            'requirement' => ['sometimes', 'string'],
            'requirement_rule_version_id' => ['sometimes', 'nullable', 'integer'],
            'requirement_basis' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'external_party' => ['sometimes', 'nullable', 'string', 'max:300'],
            'authority_id' => ['sometimes', 'nullable', 'integer'],
            'jurisdiction_id' => ['sometimes', 'nullable', 'integer'],
            'filed_on' => ['sometimes', 'nullable', 'date'],
            'registered_on' => ['sometimes', 'nullable', 'date'],
            'authority_reference' => ['sometimes', 'nullable', 'string', 'max:200'],
            'instrument_kind' => ['sometimes', 'nullable', 'string'],
            'evidence_reference' => ['sometimes', 'nullable', 'string', 'max:500'],
            'legal_entity_registration_id' => ['sometimes', 'nullable', 'integer'],
            'legal_entity_establishment_id' => ['sometimes', 'nullable', 'integer'],
            'supersedes_registration_id' => ['sometimes', 'nullable', 'integer'],
            'provenance' => ['sometimes', 'string'],
        ]);
    }

    // ── The small refusals ───────────────────────────────────────────────────────────────

    /**
     * 404 for an act that is not this entity's, never 403.
     *
     * The route model binding is already inside `LegalEntityScope`, so an act of an entity the
     * reader cannot reach is not found at all. This is the other half: an act of an entity they CAN
     * reach, addressed under the wrong one.
     */
    private function belongsTo(LegalGovernanceAct $act, LegalEntity $entity): void
    {
        abort_unless((int) $act->legal_entity_id === (int) $entity->id, 404);
    }

    private function proofBelongsTo(LegalGovernanceActRegistration $proof, LegalGovernanceAct $act): void
    {
        abort_unless((int) $proof->legal_governance_act_id === (int) $act->id, 404);
    }

    /**
     * @param  list<string>  $problems
     */
    private function refused(array $problems): JsonResponse
    {
        // 422 and a list of keys, as every other registry surface in this module answers: the
        // client renders each against its own dictionary, in the reader's language.
        return response()->json(['error' => 'unprocessable', 'problems' => $problems], 422);
    }

    private function maySeeParties(Request $request): bool
    {
        return $request->user()?->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES) === true;
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
