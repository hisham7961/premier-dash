<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Documents\CorrespondenceThread;
use App\Domain\Legal\Documents\CorrespondenceVocabulary;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Http\Controllers\Controller;
use App\Models\LegalCorrespondence;
use App\Models\LegalCorrespondenceEvent;
use App\Models\LegalEntity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * §23's correspondence centre on the wire.
 *
 * Every write goes through {@see CorrespondenceThread}, the only writer of the state column. This
 * validates shapes, turns problem keys into a 422, and applies the disclosure on the way out.
 *
 * ## Nothing here transmits anything
 *
 * R23.17 is absolute and the baseline helps: this application has never sent an email, there is no
 * `Mailable` anywhere under `app/`, and `config/mail.php` defaults to the log driver. So there is
 * no `send` action on this controller. {@see transition()} to `sent` records that a human sent
 * something, having shown the approval that authorised it. A client must present transmission as a
 * step performed outside the platform — an explicitly blocked action with a localised explanation,
 * per R23.17 — and never as a button that appears to send and does not.
 *
 * `NoOutboundCorrespondenceTest` fails the build if an HTTP client, a mailable or a messaging
 * transport ever appears in the correspondence namespace.
 *
 * ## What a reader sees before anybody has read the letter
 *
 * The extraction fields are published with their review state attached, never as plain values.
 * `demand_actionable` and `deadline_actionable` are computed predicates and a client is expected to
 * render the unconfirmed case differently — R23.22 asks for exactly that, and §35's "unknown is not
 * compliant" is the reason: a deadline a model read off a scan, printed as a deadline, is this
 * platform telling an owner a date nobody checked.
 */
final class LegalCorrespondenceController extends Controller
{
    private const RELATIONS = [
        'jurisdiction:id,name,name_ar',
        'authority:id,name,name_ar',
        'document',
    ];

    public function __construct(private readonly CorrespondenceThread $threads) {}

    /** The vocabulary a client needs before it can render an inbox. A catalogue, not data. */
    public function vocabulary(): JsonResponse
    {
        return response()->json([
            'data' => [
                'directions' => CorrespondenceVocabulary::DIRECTIONS,
                'classifications' => CorrespondenceVocabulary::CLASSIFICATIONS,
                'classification_labels' => CorrespondenceVocabulary::classificationLabels(),
                'severities' => CorrespondenceVocabulary::SEVERITIES,
                'states' => CorrespondenceVocabulary::STATES,
                'state_labels' => CorrespondenceVocabulary::stateLabels(),
                'transitions' => CorrespondenceVocabulary::TRANSITIONS,
                'external_states' => CorrespondenceVocabulary::EXTERNAL,
                'terminal_states' => CorrespondenceVocabulary::TERMINAL,
                'deadline_states' => CorrespondenceVocabulary::DEADLINE_STATES,
                'send_approval_operation' => ApprovalOperation::CORRESPONDENCE_SEND,
            ],
            'meta' => [
                'transmission' => 'blocked',
                'note' => 'This platform does not transmit official replies. A send is recorded here after a person has sent it, and only against an approval of the exact payload.',
                'note_ar' => 'لا تُرسل هذه المنصة الردود الرسمية. يُسجَّل الإرسال هنا بعد أن يقوم به شخص، وفقط مقابل اعتماد لنفس المحتوى بالضبط.',
            ],
        ]);
    }

    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        $filters = $request->validate([
            'direction' => ['sometimes', 'string', 'in:'.implode(',', CorrespondenceVocabulary::DIRECTIONS)],
            'classification' => ['sometimes', 'string', 'in:'.implode(',', CorrespondenceVocabulary::CLASSIFICATIONS)],
            'severity' => ['sometimes', 'string', 'in:'.implode(',', CorrespondenceVocabulary::SEVERITIES)],
            'state' => ['sometimes', 'string', 'in:'.implode(',', CorrespondenceVocabulary::STATES)],
            'legal_authority_id' => ['sometimes', 'integer'],
            'due_from' => ['sometimes', 'date'],
            'due_to' => ['sometimes', 'date'],
            'live' => ['sometimes', 'boolean'],
        ]);

        $query = LegalCorrespondence::query()
            ->where('legal_entity_id', $entity->id)
            ->with(self::RELATIONS)
            ->orderByDesc('id');

        foreach (['direction', 'classification', 'severity', 'state', 'legal_authority_id'] as $exact) {
            if (isset($filters[$exact])) {
                $query->where($exact, $filters[$exact]);
            }
        }

        if (($filters['live'] ?? false) === true) {
            $query->live();
        }

        if (isset($filters['due_from'], $filters['due_to'])) {
            // Only reviewed deadlines are windowed, which is the scope's own rule: a window over
            // unreviewed extractions would be a worklist built from unchecked model output.
            $query->dueBetween((string) $filters['due_from'], (string) $filters['due_to']);
        }

        $disclosure = DocumentDisclosure::visibleTo($request->user());

        return response()->json([
            'data' => $query->get()->map(fn (LegalCorrespondence $row): array => $this->payload($row, $disclosure))->all(),
            'meta' => [
                'legal_entity_id' => (int) $entity->id,
                'parties_visible' => $disclosure->parties,
                'transmission' => 'blocked',
            ],
        ]);
    }

    public function show(Request $request, LegalEntity $entity, LegalCorrespondence $correspondence): JsonResponse
    {
        $this->sameEntity($entity, $correspondence);

        $correspondence->load([...self::RELATIONS, 'events']);
        $disclosure = DocumentDisclosure::visibleTo($request->user());

        return response()->json([
            'data' => $this->payload($correspondence, $disclosure) + [
                'history' => $correspondence->events->map(static fn (LegalCorrespondenceEvent $event): array => [
                    'from_state' => $event->from_state,
                    'to_state' => (string) $event->to_state,
                    'at' => $event->acted_at?->toIso8601String(),
                    'approval_id' => $event->approval_id === null ? null : (int) $event->approval_id,
                    // Whether proof exists, and of which kind. Never the reference itself: a
                    // counter reference names a clerk and a receipt names a party, and both are the
                    // sensitive half of the row.
                    'has_proof' => $event->hasProof(),
                    'proof_kind' => $event->proof_document_id !== null
                        ? 'document'
                        : ($event->hasProof() ? 'reference' : null),
                ])->values()->all(),
                'available_transitions' => CorrespondenceVocabulary::TRANSITIONS[(string) $correspondence->state] ?? [],
            ],
        ]);
    }

    /** Open a thread. An incoming notice needs the proof that it arrived — R23.15. */
    public function store(Request $request, LegalEntity $entity): JsonResponse
    {
        $data = $request->validate([
            'direction' => ['required', 'string', 'in:'.implode(',', CorrespondenceVocabulary::DIRECTIONS)],
            'classification' => ['required', 'string', 'in:'.implode(',', CorrespondenceVocabulary::CLASSIFICATIONS)],
            'subject' => ['required', 'string', 'max:255'],
            'subject_ar' => ['required', 'string', 'max:255'],
            'company_id' => ['sometimes', 'nullable', 'integer'],
            'jurisdiction_id' => ['sometimes', 'nullable', 'integer'],
            'legal_authority_id' => ['sometimes', 'nullable', 'integer'],
            'authority_reference' => ['sometimes', 'nullable', 'string', 'max:128'],
            'received_on' => ['sometimes', 'nullable', 'date'],
            'issued_on' => ['sometimes', 'nullable', 'date'],
            'legal_document_id' => ['sometimes', 'nullable', 'integer'],
            'replies_to_id' => ['sometimes', 'nullable', 'integer'],

            'requested_action' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'requested_action_ar' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'requested_action_citation' => ['sometimes', 'nullable', 'string', 'max:128'],
            'requested_action_confidence' => ['sometimes', 'nullable', 'numeric', 'between:0,1'],

            'response_due_state' => ['sometimes', 'string', 'in:'.implode(',', CorrespondenceVocabulary::DEADLINE_STATES)],
            'response_due_at' => ['sometimes', 'nullable', 'date'],
            'response_due_zone' => ['sometimes', 'nullable', 'string', 'max:64'],
            'response_due_citation' => ['sometimes', 'nullable', 'string', 'max:128'],
            'response_due_confidence' => ['sometimes', 'nullable', 'numeric', 'between:0,1'],

            'proof_document_id' => ['sometimes', 'integer'],
            'proof_reference' => ['sometimes', 'string', 'max:128'],
            'proof_party' => ['sometimes', 'string', 'max:255'],
            'proof_received_on' => ['sometimes', 'date'],
            'note' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        [$thread, $problems] = $this->threads->open(
            [...$data, 'legal_entity_id' => (int) $entity->id],
            $request->user(),
        );

        if ($thread === null) {
            return $this->refused($problems);
        }

        // Graded on the way in, so an inbox has a severity to sort by from the first read. The
        // grade is recomputed whenever the deadline is reviewed, because that changes an input.
        $this->threads->grade($thread, $request->user());

        $thread->refresh()->load(self::RELATIONS);

        return response()->json([
            'data' => $this->payload($thread, DocumentDisclosure::visibleTo($request->user())),
        ], 201);
    }

    /** Raise the approval a send needs, so the decider is shown the digest — R23.16. */
    public function requestApproval(Request $request, LegalEntity $entity, LegalCorrespondence $correspondence): JsonResponse
    {
        $this->sameEntity($entity, $correspondence);

        $data = $request->validate(['note' => ['sometimes', 'nullable', 'string', 'max:2000']]);

        [$approval, $problems] = $this->threads->requestSendApproval(
            $correspondence,
            $request->user(),
            $data['note'] ?? null,
        );

        if ($approval === null) {
            return $this->refused($problems);
        }

        return response()->json([
            'data' => [
                'approval_id' => (int) $approval->id,
                'operation' => (string) $approval->operation,
                'status' => (string) $approval->status,
                // The hash the approver is approving. R23.22 asks for it on the dialog, and an
                // approval dialog that does not show what it binds to is a dialog nobody can audit.
                'payload_digest' => (string) $approval->payload_digest,
                'expires_at' => $approval->expires_at?->toIso8601String(),
            ],
        ], 201);
    }

    /** Move a thread — R23.14, with R23.15's proof and R23.16's approval where each applies. */
    public function transition(Request $request, LegalEntity $entity, LegalCorrespondence $correspondence): JsonResponse
    {
        $this->sameEntity($entity, $correspondence);

        $data = $request->validate([
            'to' => ['required', 'string', 'in:'.implode(',', CorrespondenceVocabulary::STATES)],
            'approval_id' => ['sometimes', 'integer'],
            'note' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'proof_document_id' => ['sometimes', 'integer'],
            'proof_reference' => ['sometimes', 'string', 'max:128'],
            'proof_party' => ['sometimes', 'string', 'max:255'],
            'proof_received_on' => ['sometimes', 'date'],
        ]);

        [$thread, $problems] = $this->threads->move(
            $correspondence,
            (string) $data['to'],
            $request->user(),
            array_intersect_key($data, array_flip([
                'proof_document_id', 'proof_reference', 'proof_party', 'proof_received_on',
            ])),
            isset($data['approval_id']) ? (int) $data['approval_id'] : null,
            $data['note'] ?? null,
        );

        if ($thread === null) {
            return $this->refused($problems);
        }

        $thread->load(self::RELATIONS);

        return response()->json(['data' => $this->payload($thread, DocumentDisclosure::visibleTo($request->user()))]);
    }

    /** A person confirms an extracted demand or deadline — R23.7, R23.8. */
    public function review(Request $request, LegalEntity $entity, LegalCorrespondence $correspondence): JsonResponse
    {
        $this->sameEntity($entity, $correspondence);

        $data = $request->validate([
            'field' => ['required', 'string', 'in:requested_action,response_due_at'],
            'saw_value' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ]);

        [$thread, $problems] = $this->threads->reviewExtraction(
            $correspondence,
            (string) $data['field'],
            $request->user(),
            $data['saw_value'] ?? null,
        );

        if ($thread === null) {
            return $this->refused($problems);
        }

        // Reviewing the deadline changes one of the grader's three inputs, so the grade is redone
        // rather than left stating a reason that no longer describes it.
        [$graded] = $this->threads->grade($thread, $request->user());

        $thread = ($graded ?? $thread)->load(self::RELATIONS);

        return response()->json(['data' => $this->payload($thread, DocumentDisclosure::visibleTo($request->user()))]);
    }

    private function sameEntity(LegalEntity $entity, LegalCorrespondence $correspondence): void
    {
        abort_unless((int) $correspondence->legal_entity_id === (int) $entity->id, 404);
    }

    /**
     * One thread as this reader sees it.
     *
     * An allowlist, like every other presenter in this module. The two extraction fields carry
     * their review state beside them rather than being published as settled values, and the
     * authority's reference is masked for a reader without `legal.view_sensitive_parties`: a file
     * number at an authority identifies the business in that authority's own system.
     *
     * @return array<string, mixed>
     */
    private function payload(LegalCorrespondence $thread, DocumentDisclosure $disclosure): array
    {
        $words = $disclosure->parties;

        return [
            'id' => (int) $thread->id,
            'legal_entity_id' => (int) $thread->legal_entity_id,
            'company_id' => $thread->company_id === null ? null : (int) $thread->company_id,
            'jurisdiction_id' => $thread->jurisdiction_id === null ? null : (int) $thread->jurisdiction_id,
            'legal_authority_id' => $thread->legal_authority_id === null ? null : (int) $thread->legal_authority_id,

            'direction' => (string) $thread->direction,
            'classification' => (string) $thread->classification,
            'subject' => $words ? (string) $thread->subject : DocumentDisclosure::MASK,
            'subject_ar' => $words ? (string) $thread->subject_ar : DocumentDisclosure::MASK,
            'authority_reference' => $thread->authority_reference === null
                ? null
                : ($words ? (string) $thread->authority_reference : DocumentDisclosure::MASK),
            'masked' => ! $words,

            'received_on' => $thread->received_on?->toDateString(),
            'issued_on' => $thread->issued_on?->toDateString(),

            'requested_action' => $words ? $thread->requested_action : ($thread->requested_action === null ? null : DocumentDisclosure::MASK),
            'requested_action_ar' => $words ? $thread->requested_action_ar : ($thread->requested_action_ar === null ? null : DocumentDisclosure::MASK),
            'requested_action_citation' => $thread->requested_action_citation,
            'requested_action_confidence' => $thread->requested_action_confidence === null
                ? null
                : (string) $thread->requested_action_confidence,
            'requested_action_reviewed_at' => $thread->requested_action_reviewed_at?->toIso8601String(),
            'demand_actionable' => $thread->demandIsActionable(),

            'response_due_state' => (string) $thread->response_due_state,
            'response_due_at' => $thread->response_due_at?->toIso8601String(),
            'response_due_zone' => $thread->response_due_zone,
            'response_due_citation' => $thread->response_due_citation,
            'response_due_confidence' => $thread->response_due_confidence === null
                ? null
                : (string) $thread->response_due_confidence,
            'response_due_reviewed_at' => $thread->response_due_reviewed_at?->toIso8601String(),
            'deadline_actionable' => $thread->deadlineIsActionable(),

            'severity' => $thread->severity,
            'severity_reason' => $thread->severity_reason,
            'severity_reason_ar' => $thread->severity_reason_ar,
            'severity_inputs' => $thread->severity_inputs,

            'state' => (string) $thread->state,
            'legal_document_id' => $thread->legal_document_id === null ? null : (int) $thread->legal_document_id,
            'replies_to_id' => $thread->replies_to_id === null ? null : (int) $thread->replies_to_id,

            // R23.17, on every payload: there is no transmission here and a client must say so.
            'transmission' => 'blocked',
        ];
    }

    /** @param list<string> $problems */
    private function refused(array $problems): JsonResponse
    {
        return response()->json([
            'message' => 'This correspondence act was refused.',
            'message_ar' => 'رُفض هذا الإجراء على المراسلة.',
            'problems' => $problems,
        ], 422);
    }
}
