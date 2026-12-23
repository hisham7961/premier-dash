<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Calendar\WorkingDays;
use App\Domain\Legal\Documents\Correspondence\CorrespondenceSearch;
use App\Domain\Legal\Documents\Correspondence\ResponseDeadline;
use App\Domain\Legal\Documents\Correspondence\StatementSupport;
use App\Domain\Legal\Documents\CorrespondenceThread;
use App\Domain\Legal\Documents\CorrespondenceVocabulary;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Domain\Legal\EntityBooks;
use App\Http\Controllers\Controller;
use App\Http\Support\LegalCorrespondenceView;
use App\Http\Support\LegalDocumentDelivery;
use App\Http\Support\LegalDocumentView;
use App\Http\Support\ListAcross;
use App\Models\LegalCorrespondence;
use App\Models\LegalCorrespondenceRequirement;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Letters from and to authorities: the inbox, one letter, and what may be done to it.
 *
 * Nothing here sends anything. "Sent" is recorded after a person has sent it, against an approval
 * of exactly what they sent, and every answer that carries a letter says that transmission is
 * blocked, so that no client can draw a button that appears to send.
 */
final class LegalCorrespondenceController extends Controller
{
    private const PROOF = ['proof_document_id', 'proof_reference', 'proof_party', 'proof_received_on'];

    public function __construct(
        private readonly CorrespondenceThread $letters,
        private readonly LegalCorrespondenceView $view,
        private readonly CompanyContext $companies,
        private readonly CorrespondenceSearch $search = new CorrespondenceSearch,
    ) {}

    /** The words a client needs before it can draw an inbox. A catalogue, not data. */
    public function vocabulary(): JsonResponse
    {
        return response()->json([
            'data' => [
                'directions' => CorrespondenceVocabulary::DIRECTIONS,
                'classifications' => CorrespondenceVocabulary::CLASSIFICATIONS,
                'classification_labels' => CorrespondenceVocabulary::classificationLabels(),
                'severities' => CorrespondenceVocabulary::SEVERITIES,
                'severity_labels' => CorrespondenceVocabulary::severityLabels(),
                'states' => CorrespondenceVocabulary::STATES,
                'state_labels' => CorrespondenceVocabulary::stateLabels(),
                'transitions' => CorrespondenceVocabulary::TRANSITIONS,
                'external_states' => CorrespondenceVocabulary::EXTERNAL,
                'terminal_states' => CorrespondenceVocabulary::TERMINAL,
                'deadline_states' => CorrespondenceVocabulary::DEADLINE_STATES,
                'deadline_state_labels' => CorrespondenceVocabulary::deadlineStateLabels(),
                'deadline_positions' => ResponseDeadline::POSITIONS,
                'requirement_states' => LegalCorrespondenceRequirement::STATES,
                'paragraph_kinds' => StatementSupport::KINDS,
                'unsupported_reasons' => StatementSupport::REASONS,
                'due_soon_days' => CorrespondenceSearch::SOON_DAYS,
                'send_approval_operation' => ApprovalOperation::CORRESPONDENCE_SEND,
            ],
            'meta' => [
                'transmission' => 'blocked',
                'note' => 'This platform does not send official replies. A reply is recorded as sent after a person has sent it, and only against an approval of the exact text.',
                'note_ar' => 'لا ترسل هذه المنصة الردود الرسمية. يُسجَّل الرد مرسلاً بعد أن يرسله شخص، وبشرط وجود اعتماد للنص نفسه.',
                'draft_note' => 'A draft is prepared to be checked. It is not legal advice.',
                'draft_note_ar' => 'المسودة معدّة للمراجعة، وليست استشارة قانونية.',
            ],
        ]);
    }

    /**
     * Every letter this reader reaches, whichever entity it belongs to. Asked of all their companies in
     * `entities`, each line names its company and the counts are kept company by company.
     */
    public function search(Request $request, ListAcross $lists): JsonResponse
    {
        if (! $request->filled('entities')) {
            return $this->listing($request, null);
        }

        return $lists->over($request, fn (array $companies, int $off): JsonResponse => $this->listing($request, null, $companies, $off));
    }

    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        return $this->listing($request, $entity);
    }

    public function show(Request $request, LegalEntity $entity, LegalCorrespondence $correspondence): JsonResponse
    {
        $this->view->admit($entity, $correspondence);

        return $this->view->answer([$correspondence, []], $request->user());
    }

    /** Record a letter that came, with the proof that it did, or open one of ours. */
    public function store(Request $request, LegalEntity $entity): JsonResponse
    {
        $data = $request->validate([
            'direction' => ['required', 'string', 'in:'.implode(',', CorrespondenceVocabulary::DIRECTIONS)],
            'classification' => ['required', 'string', 'in:'.implode(',', CorrespondenceVocabulary::CLASSIFICATIONS)],
            'subject' => ['required_without:subject_ar', 'nullable', 'string', 'max:255'],
            'subject_ar' => ['required_without:subject', 'nullable', 'string', 'max:255'],
            ...self::described($entity),
            'replies_to_id' => ['sometimes', 'nullable', 'integer'],

            'requested_action' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'requested_action_citation' => ['sometimes', 'nullable', 'string', 'max:128'],
            'requested_action_confidence' => ['sometimes', 'nullable', 'numeric', 'between:0,1'],

            'response_due_state' => ['sometimes', 'string', 'in:'.implode(',', CorrespondenceVocabulary::DEADLINE_STATES)],
            'response_due_at' => ['sometimes', 'nullable', 'date'],
            'response_due_zone' => ['sometimes', 'nullable', 'timezone:all'],
            'response_due_citation' => ['sometimes', 'nullable', 'string', 'max:128'],
            'response_due_confidence' => ['sometimes', 'nullable', 'numeric', 'between:0,1'],

            ...self::proof(),
            'note' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        // An answer to a letter about a report of harm is about that report too.
        $answered = $data['direction'] === CorrespondenceVocabulary::OUTGOING && isset($data['replies_to_id'])
            ? LegalCorrespondence::query()->openToWhoeverAsks()->where('legal_entity_id', $entity->id)->find((int) $data['replies_to_id'])
            : null;

        if ($answered instanceof LegalCorrespondence) {
            $this->view::mayWrite($answered, $request->user());
        }

        // A letter called one thing is called that in both languages until somebody says otherwise.
        $data['subject'] ??= $data['subject_ar'];
        $data['subject_ar'] ??= $data['subject'];

        [$letter, $problems] = $this->letters->open([...$data, 'legal_entity_id' => (int) $entity->id], $request->user());

        if ($letter === null) {
            return $this->view::refused($problems);
        }

        if (! $letter->isOutgoing()) {
            [$letter] = $this->letters->grade($letter, $request->user());
        }

        return response()->json(['data' => $this->view->detail($letter, $request->user()) + ['transmission' => 'blocked']], 201);
    }

    /** Correct what is recorded about a letter, or attach the paper to it. */
    public function update(Request $request, LegalEntity $entity, LegalCorrespondence $correspondence): JsonResponse
    {
        $this->view->admitWriter($entity, $correspondence, $request->user());

        $data = $request->validate([
            'classification' => ['sometimes', 'string', 'in:'.implode(',', CorrespondenceVocabulary::CLASSIFICATIONS)],
            'subject' => ['sometimes', 'nullable', 'string', 'max:255'],
            'subject_ar' => ['sometimes', 'nullable', 'string', 'max:255'],
            ...self::described($entity),
        ]);

        // As when it was recorded: what is left of its two names is what it is called in both languages.
        $called = [...$correspondence->only(['subject', 'subject_ar']), ...array_intersect_key($data, ['subject' => true, 'subject_ar' => true])];

        foreach (['subject' => 'subject_ar', 'subject_ar' => 'subject'] as $one => $other) {
            if (array_key_exists($one, $data)) {
                $data[$one] ??= $called[$other];
            }
        }

        return $this->view->answer($this->letters->amend($correspondence, $data, $request->user()), $request->user());
    }

    /** Ask for the approval a letter needs before anybody sends it. */
    public function requestApproval(Request $request, LegalEntity $entity, LegalCorrespondence $correspondence): JsonResponse
    {
        $this->view->admitWriter($entity, $correspondence, $request->user());

        $data = $request->validate(['note' => ['sometimes', 'nullable', 'string', 'max:2000']]);

        [$approval, $problems] = $this->letters->requestSendApproval($correspondence, $request->user(), $data['note'] ?? null);

        if ($approval === null) {
            return $this->view::refused($problems);
        }

        return response()->json([
            'data' => [
                'approval_id' => (int) $approval->id,
                'operation' => (string) $approval->operation,
                'status' => (string) $approval->status,
                // What the approval is bound to. Whoever decides sends it back.
                'payload_digest' => (string) $approval->payload_digest,
                'expires_at' => $approval->expires_at?->toIso8601String(),
            ],
            'meta' => ['transmission' => 'blocked'],
        ], 201);
    }

    /** Move a letter, with the proof and the approval where the move needs them. */
    public function transition(Request $request, LegalEntity $entity, LegalCorrespondence $correspondence): JsonResponse
    {
        $this->view->admit($entity, $correspondence);

        $data = $request->validate([
            'to' => ['required', 'string', 'in:'.implode(',', CorrespondenceVocabulary::STATES)],
            'approval_id' => ['sometimes', 'integer'],
            'note' => ['sometimes', 'nullable', 'string', 'max:2000'],
            ...self::proof(),
        ]);

        return $this->view->answer($this->letters->move(
            $correspondence,
            (string) $data['to'],
            $request->user(),
            array_intersect_key($data, array_flip(self::PROOF)),
            isset($data['approval_id']) ? (int) $data['approval_id'] : null,
            $data['note'] ?? null,
        ), $request->user());
    }

    /** Settle what a letter asks for, by when or how much: confirm it, correct it, or say it gives none. */
    public function review(Request $request, LegalEntity $entity, LegalCorrespondence $correspondence): JsonResponse
    {
        $this->view->admit($entity, $correspondence);

        $data = $request->validate([
            'field' => ['required', 'string', 'in:requested_action,response_due_at,stated_amount'],
            'saw_value' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'value' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'zone' => ['sometimes', 'nullable', 'timezone:all'],
            'none' => ['sometimes', 'boolean'],
        ]);

        [$letter, $problems] = $this->letters->reviewExtraction(
            $correspondence,
            (string) $data['field'],
            $request->user(),
            $data['saw_value'] ?? null,
            ['value' => $data['value'] ?? null, 'zone' => $data['zone'] ?? null, 'none' => $request->boolean('none')],
        );

        // The deadline is one of the things the grade comes from.
        return $this->view->answer(
            $letter === null || $letter->isOutgoing() ? [$letter, $problems] : $this->letters->grade($letter, $request->user()),
            $request->user(),
        );
    }

    /** Fetch one paper of this letter's file: the letter, a receipt, an enclosure. */
    public function evidence(
        LegalDocumentView $documents,
        LegalDocumentDelivery $delivery,
        Request $request,
        LegalEntity $entity,
        LegalCorrespondence $correspondence,
        LegalDocument $document,
    ): StreamedResponse|JsonResponse {
        $this->view->admit($entity, $correspondence);
        abort_unless($this->view->holds($correspondence, $document), 404);
        $documents->admit($entity, $document);

        return $delivery->hand($document, $request->user(), ['correspondence_id' => (int) $correspondence->id]);
    }

    /** @param  list<LegalEntity>|null  $several  where several companies were asked about by name */
    private function listing(Request $request, ?LegalEntity $entity, ?array $several = null, int $off = 0): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['sometimes', 'nullable', 'string', 'min:2', 'max:100'],
            'direction' => ['sometimes', 'string', 'in:'.implode(',', CorrespondenceVocabulary::DIRECTIONS)],
            'classification' => ['sometimes', 'string', 'in:'.implode(',', CorrespondenceVocabulary::CLASSIFICATIONS)],
            'severity' => ['sometimes', 'string', 'in:'.implode(',', CorrespondenceVocabulary::SEVERITIES)],
            'state' => ['sometimes', 'string', 'in:'.implode(',', CorrespondenceVocabulary::STATES)],
            'authority_id' => ['sometimes', 'integer'],
            'jurisdiction_id' => ['sometimes', 'integer'],
            'deadline' => ['sometimes', 'string', 'in:'.implode(',', ResponseDeadline::POSITIONS)],
            'due_within_days' => ['sometimes', 'integer', 'min:0', 'max:3650'],
            'due_from' => ['sometimes', 'date_format:Y-m-d'],
            'due_to' => ['sometimes', 'date_format:Y-m-d'],
            'live' => ['sometimes', 'boolean'],
            'unanswered' => ['sometimes', 'boolean'],
            'awaiting_review' => ['sometimes', 'boolean'],
            // Nobody has settled the day; a reply of ours that has not left. Each is one of the
            // counts above the list, and a count has to open the rows it counted.
            'deadline_open' => ['sometimes', 'boolean'],
            'in_preparation' => ['sometimes', 'boolean'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.CorrespondenceSearch::MAX_PER_PAGE],
        ]);

        foreach (['live', 'unanswered', 'awaiting_review', 'deadline_open', 'in_preparation'] as $flag) {
            if (array_key_exists($flag, $filters)) {
                // A box that is not ticked asks nothing, so it narrows nothing.
                $filters[$flag] = $request->boolean($flag) ?: null;
            }
        }

        $page = (int) ($filters['page'] ?? 1);
        $perPage = (int) ($filters['per_page'] ?? CorrespondenceSearch::PER_PAGE);
        unset($filters['page'], $filters['per_page']);

        $reader = $request->user();
        $entityId = $entity === null ? null : (int) $entity->id;
        $companies = $this->companies->grantedIds();
        $disclosure = DocumentDisclosure::visibleTo($reader);
        $found = $this->search->page($filters, $disclosure, $companies, $entityId, $page, $perPage);
        $place = isset($filters['jurisdiction_id']) ? (int) $filters['jurisdiction_id'] : null;
        $next = $this->search->next($companies, $entityId, $place);
        // Read once for the page: many letters count by the weekend and holidays of one place.
        $calendar = new WorkingDays;
        $first = $next === null ? null : array_intersect_key(
            $this->view->row($next, $reader, $calendar),
            array_flip(['id', 'legal_entity_id', 'subject', 'subject_ar', 'masked', 'authority', 'deadline', 'severity']),
        );

        $rows = $found['rows']
            ->load(LegalCorrespondenceView::RELATIONS)
            ->map(function (LegalCorrespondence $letter) use ($reader, $filters, $calendar): array {
                $row = $this->view->row($letter, $reader, $calendar);

                return isset($filters['q']) && ! isset($row['withheld'])
                    ? $row + ['matched_in' => self::matchedIn($letter)]
                    : $row;
            })
            ->all();

        return response()->json([
            'data' => $several === null ? $rows : ListAcross::naming($several, $rows),
            'meta' => [
                'legal_entity_id' => $entityId,
                'total' => $found['total'],
                'per_page' => $perPage,
                'current_page' => $page,
                'last_page' => max(1, (int) ceil($found['total'] / $perPage)),
                'withheld_count' => $found['withheld'],
                'not_searched_count' => $found['not_searched'],
                'without_words_count' => $found['without_words'],
                'parties_visible' => $disclosure->parties,
                ...($several === null
                    ? ['summary' => $this->search->summary($companies, $entityId, $place)]
                    : ListAcross::about(ListAcross::counting($several, $this->search->summaryOfEach(ListAcross::numbers($several), $companies, $place)), $off)),
                'next_to_answer' => $first === null || $several === null ? $first : ListAcross::naming($several, [$first])[0],
                'transmission' => 'blocked',
            ],
        ]);
    }

    /** @return list<string> */
    private static function matchedIn(LegalCorrespondence $letter): array
    {
        return array_values(array_filter(
            ['subject', 'reference', 'demand', 'text'],
            static fn (string $place): bool => (bool) $letter->getAttribute('matched_'.$place),
        ));
    }

    /** @return array<string, list<mixed>> what is recorded about a letter, whoever wrote it */
    private static function described(LegalEntity $entity): array
    {
        return [
            'company_id' => ['sometimes', 'nullable', 'integer'],
            'jurisdiction_id' => ['sometimes', 'nullable', 'integer'],
            'authority_id' => ['sometimes', 'nullable', 'integer'],
            'authority_reference' => ['sometimes', 'nullable', 'string', 'max:128'],
            'received_on' => ['sometimes', 'nullable', 'date'],
            'issued_on' => ['sometimes', 'nullable', 'date'],
            'legal_document_id' => ['sometimes', 'nullable', 'integer'],
            'requested_action_ar' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'stated_amount' => ['sometimes', 'nullable', 'decimal:0,6'],
            'stated_currency' => ['sometimes', 'nullable', ...EntityBooks::currencyRules($entity)],
        ];
    }

    /** @return array<string, list<mixed>> */
    private static function proof(): array
    {
        return [
            'proof_document_id' => ['sometimes', 'integer'],
            'proof_reference' => ['sometimes', 'nullable', 'string', 'max:128'],
            'proof_party' => ['sometimes', 'nullable', 'string', 'max:255'],
            'proof_received_on' => ['sometimes', 'nullable', 'date'],
        ];
    }
}
