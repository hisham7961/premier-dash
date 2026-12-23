<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Legal\Governance\AuthorityRegister;
use App\Domain\Legal\Governance\Dividend;
use App\Domain\Legal\Governance\GovernanceActKind;
use App\Domain\Legal\Governance\GovernanceRegistry;
use App\Domain\Legal\Governance\Meeting;
use App\Domain\Legal\Profile\ChangeLog;
use App\Domain\Legal\Profile\RegisteredAmendments;
use App\Http\Controllers\Controller;
use App\Http\Support\DividendInWords;
use App\Http\Support\EntityActs;
use App\Http\Support\Refusal;
use App\Http\Support\Words;
use App\Jobs\ReevaluateAfterChange;
use App\Models\Approval;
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
 * the only place an approval for one is composed. This controller validates shapes, hands what goes
 * out to {@see EntityActs}, where it is masked, and turns a list of problems into sentences. It
 * decides nothing.
 *
 * ## The masking, and what it costs the filters
 *
 * Half the kinds name people, and a reader without `legal.view_sensitive_parties` does not get the
 * words of one. The index therefore filters on `kind`, `record_state`, the decision dates and whether a proof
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
    public function __construct(
        private readonly GovernanceRegistry $registry,
        private readonly RegisteredAmendments $amendments,
        private readonly Meeting $meetings,
        private readonly Dividend $dividends,
        private readonly AuditLogger $audit,
    ) {}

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
                'fields' => [
                    ...array_map(static fn (string $field): array => EntityActs::field($key, $field, required: true), $required),
                    ...array_map(static fn (string $field): array => EntityActs::field($key, $field, required: false), $optional),
                ],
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
                // What a decision of any kind may carry besides its own particulars.
                'on_any' => array_map(
                    static fn (string $field): array => EntityActs::field(GovernanceActKind::RESOLUTION_OTHER, $field, required: false),
                    GovernanceActKind::ON_ANY,
                ),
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
            'data' => $this->acts($request)->all($query->get()),
            'meta' => [
                'legal_entity_id' => (int) $entity->id,
                'note' => 'A recorded act is this platform\'s record of a decision. It does not '
                    .'incorporate, authorise, transfer ownership or dissolve anything; the separate '
                    .'proof below each act is what an authority did about it.',
                'note_ar' => 'القرار المدوَّن هنا هو سجل هذه المنصة لقرار اتُّخذ. وهو لا يؤسس شركة ولا '
                    .'يفوض أحدا ولا ينقل ملكية ولا يحل شيئا، والإثبات المنفصل تحت كل قرار هو ما فعلته الجهة.',
            ],
        ]);
    }

    /** One act: everything it says, its proofs, and the acts before, after and under it. */
    public function show(Request $request, LegalEntity $entity, LegalGovernanceAct $act): JsonResponse
    {
        $this->belongsTo($act, $entity);

        $acts = $this->acts($request);
        $near = LegalGovernanceAct::query()
            ->where('legal_entity_id', $entity->id)
            ->where(static fn ($query) => $query
                ->whereKey(array_filter([$act->supersedes_act_id, $act->superseded_by_act_id, $act->authorising_act_id]))
                ->orWhere('authorising_act_id', $act->id)
                ->orWhere(static fn ($query) => $query
                    ->where('supersedes_act_id', $act->id)
                    ->where('kind', GovernanceActKind::AUTHORITY_REVOCATION)
                    ->whereIn('record_state', AuthorityRegister::ON_RECORD)))
            ->orderBy('decided_on')->orderBy('id')
            ->get();

        return response()->json([
            'data' => [
                ...$acts->inFull($act),
                'requests' => $acts->requests($act),
                'supersedes' => $acts->summary($near->find($act->supersedes_act_id)),
                'superseded_by' => $acts->summary($near->find($act->superseded_by_act_id)),
                // Whoever reads that somebody may sign has to read here that it was taken back.
                'ended_by' => $acts->summary($near->where('supersedes_act_id', $act->id)->firstWhere('kind', GovernanceActKind::AUTHORITY_REVOCATION)),
                'authorised_by' => $acts->summary($near->find($act->authorising_act_id)),
                // What was decided under it: the resolutions a meeting passed, the transfers in a merger.
                'carried_out_by' => $near->where('authorising_act_id', $act->id)->toBase()->map($acts->summary(...))->values()->all(),
                'meeting' => $act->kind === GovernanceActKind::SHAREHOLDER_MEETING && ! $acts->isMasked($act)
                    ? $acts->meeting($this->meetings->of($act, $entity))
                    : null,
                // What each owner is due names them and what they hold, so it stands under the decision's own mask.
                'dividend' => $acts->isMasked($act) ? null : DividendInWords::for($request->user())->told($this->dividends->of($act, $entity)),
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

        return response()->json(['data' => $this->acts($request)->act($act)], 201);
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

        return response()->json(['data' => $this->acts($request)->act($revised)]);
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
            return $this->refused($problems, in_array('digest_mismatch', $problems, true)
                ? ['digests' => ['approved' => $this->signedDigest($act, (int) $data['approval_id']), 'now' => $act->content_digest]]
                : []);
        }

        return response()->json(['data' => $this->acts($request)->act($recorded)]);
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
            // The reason a request was made for is on the act already.
            'reason' => ['required_without:approval_id', 'nullable', 'string', 'max:2000'],
            'approval_id' => ['sometimes', 'integer'],
        ]);

        [$withdrawn, $problems] = $this->registry->withdraw(
            $act,
            (string) ($data['reason'] ?? $act->withdrawal_asked_because),
            $this->user($request),
            isset($data['approval_id']) ? (int) $data['approval_id'] : null,
        );

        if ($withdrawn === null) {
            return $this->refused($problems);
        }

        return response()->json(['data' => $this->acts($request)->act($withdrawn)]);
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

        return response()->json(['data' => $this->acts($request)->act($superseded)]);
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

        // Sent again, it has to be what was approved. Not sent, it is read from the request.
        $said = $request->has('outcome')
            ? $this->proofPayload($request)
            : $this->registry->askedToAttest($act, (int) $data['approval_id']);

        [$proof, $problems] = $this->registry->attest(
            $act,
            $said,
            $this->user($request),
            (int) $data['approval_id'],
        );

        if ($proof === null) {
            return $this->refused($problems);
        }

        return response()->json([
            'data' => $this->acts($request)->proof($proof),
            'meta' => ['applied' => $this->applied($entity, $act, $proof, $this->user($request))],
        ], 201);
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
            // Said when it is asked for as well as when it is done: the owner decides whether to ask,
            // and this is the consequence they are deciding about. Nothing has gone yet, and it says so.
            'meta' => self::noticing($this->registry->isLastProofOfExistence($registration)
                ? ['it_would_be_the_last_proof_holding_the_entity_in_existence']
                : []),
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
            'reason' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'approval_id' => ['required', 'integer'],
        ]);

        [$withdrawn, $problems, $notices] = $this->registry->withdrawProof(
            $registration,
            (string) ($data['reason'] ?? $registration->withdrawal_asked_because),
            $this->user($request),
            (int) $data['approval_id'],
        );

        if ($withdrawn === null) {
            return $this->refused($problems);
        }

        return response()->json([
            'data' => $this->acts($request)->proof($withdrawn),
            // Reported on success, because it did not block: `legal_entities.kind` still reads
            // whatever it read, and nothing recomputes it.
            'meta' => self::noticing($notices),
        ]);
    }

    /**
     * What this proof changed on the company's own record, and why where it changed nothing.
     *
     * Null for a decision that is not about the company's particulars.
     *
     * @return array<string, mixed>|null
     */
    private function applied(LegalEntity $entity, LegalGovernanceAct $act, LegalGovernanceActRegistration $proof, User $by): ?array
    {
        if (RegisteredAmendments::changesIn($act) === [] || $proof->outcome !== LegalGovernanceActRegistration::REGISTERED) {
            return null;
        }

        [$moved, $problems] = $this->amendments->apply($act, $proof, $by);

        if ($moved !== []) {
            [$values, $fields] = ChangeLog::forTheTrail($moved);
            $this->audit->log('legal.entity.amended', $entity, $values, [
                'fields' => $fields,
                'legal_entity_id' => (int) $entity->id,
                'caused_by_act_id' => (int) $act->id,
                'registration_id' => (int) $proof->id,
                'effective_on' => $proof->registered_on?->toDateString(),
            ], $by);
            ReevaluateAfterChange::ask((int) $entity->id);
        }

        $state = match (true) {
            $problems !== [] => 'not_applied',
            $moved === [] => 'already',
            default => 'applied',
        };

        return [
            'state' => $state,
            ...Words::text('legal_governance.applied.'.$state),
            'fields' => array_map(static fn (string $field): array => [
                'key' => $field, ...Words::name('legal_governance.amendable.'.$field), ...$moved[$field],
            ], array_keys($moved)),
            'problems' => $problems,
            'reasons' => Refusal::notes($problems, 'legal_governance'),
        ];
    }

    /**
     * What the reader should know about something that was done all the same.
     *
     * @param  list<string>  $notices
     * @return array{notices: list<string>, reasons: list<array{key: string, text: string, text_ar: string}>}
     */
    private static function noticing(array $notices): array
    {
        return ['notices' => $notices, 'reasons' => Refusal::notes($notices, 'legal_governance')];
    }

    /** The version of this act the approval was given for, where it is an approval of this act. */
    private function signedDigest(LegalGovernanceAct $act, int $approvalId): ?string
    {
        return Approval::query()
            ->forSubject('legal_governance_act', (int) $act->id)
            ->whereKey($approvalId)
            ->first()?->subject_version;
    }

    private function acts(Request $request): EntityActs
    {
        return EntityActs::for($request->user());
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
            'evidence_document_id' => ['sometimes', 'nullable', 'integer'],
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
     * @param  array<string, mixed>  $with  what stands behind them
     */
    private function refused(array $problems, array $with = []): JsonResponse
    {
        $response = Refusal::because($problems, 'legal_governance');

        return $response->setData(['error' => 'unprocessable', ...$response->getData(true), ...$with]);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
