<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyContext;
use App\Domain\Ai\Attachments\AttachmentRefused;
use App\Domain\Ai\Attachments\Attachments;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Domain\Legal\Documents\DocumentExpiry;
use App\Domain\Legal\Documents\DocumentRegister;
use App\Domain\Legal\EntityBooks;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * §22's document centre on the wire.
 *
 * ## This controller is where the two modules meet, and that is deliberate
 *
 * Taking the bytes in is `Attachments::store*()`'s job, in `Domain\Ai` — this application's one
 * uploader, and §22 forbids a second. Deciding what the bytes *are* is `DocumentRegister`'s, in
 * `Domain\Legal`. `ARCHITECTURE.md` §2 lets `Legal` import `Access`, `Approvals` and `Money` and
 * nothing else, so the legal domain cannot call the uploader itself. The composition therefore
 * belongs to the HTTP layer, which is where it is allowed to be — the same arrangement the risk
 * forecast uses for the two domains it joins.
 *
 * ## Two gates on every read, both re-evaluated every time
 *
 * `legal.view` plus the resolved legal-entity scope reaches the row; the reader must *also* still
 * hold every company the file was scoped to when it arrived. R22.15 asks for a revoked grant to
 * withhold the document "from listings, old conversations, links, exports and any index", and the
 * second gate is what makes revocation retroactive. A document a reader may no longer open is
 * withheld in place, not dropped: a row that vanished would read as a business with no contracts.
 *
 * ## There is no link, and no public path
 *
 * R22.19. {@see download()} is the only way to the bytes, it authenticates, it re-checks the hash
 * before it streams, and it writes exactly one audit row. No `Storage::url()`, no
 * `temporaryUrl()`, no disk with public visibility.
 */
final class LegalDocumentController extends Controller
{
    /** Everything the presenter reads; it queries for nothing itself. */
    private const RELATIONS = ['attachment', 'jurisdiction:id,name,name_ar', 'authority:id,name,name_ar'];

    public function __construct(
        private readonly DocumentRegister $register,
        private readonly Attachments $attachments,
        private readonly CompanyContext $companies,
        private readonly DocumentExpiry $expiry = new DocumentExpiry,
        private readonly AuditLogger $audit = new AuditLogger,
    ) {}

    /** The vocabulary a client needs before it can draw a filing cabinet. A catalogue, not data. */
    public function vocabulary(): JsonResponse
    {
        return response()->json([
            'data' => [
                'categories' => DocumentCategory::CATEGORIES,
                'category_labels' => DocumentCategory::labels(),
                'expirable_categories' => DocumentCategory::EXPIRABLE,
                'sensitive_categories' => DocumentCategory::NAMES_A_PARTY,
                'states' => LegalDocument::STATES,
                'provenances' => LegalDocument::PROVENANCES,
                'authoritative_provenances' => LegalDocument::AUTHORITATIVE,
                'expiry_positions' => DocumentExpiry::POSITIONS,
                'default_expiry_window_days' => DocumentExpiry::DEFAULT_WINDOW_DAYS,
            ],
            'meta' => [
                'note' => 'An expiry date is what the document says. Whether a lapse creates a duty is the obligation engine\'s answer, not this one.',
                'note_ar' => 'تاريخ الانتهاء هو ما يذكره المستند. أمّا إن كان انقضاؤه يُنشئ واجباً فذلك جواب محرّك الالتزامات لا هذا.',
            ],
        ]);
    }

    /** 404 for an entity out of scope, never 403: a 403 would confirm the entity exists. */
    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        $filters = $request->validate([
            'classification' => ['sometimes', 'string', 'in:'.implode(',', DocumentCategory::CATEGORIES)],
            'state' => ['sometimes', 'string', 'in:'.implode(',', LegalDocument::STATES)],
            'expiring_within_days' => ['sometimes', 'integer', 'min:0', 'max:3650'],
            'authoritative_expiry' => ['sometimes', 'boolean'],
        ]);

        $disclosure = DocumentDisclosure::visibleTo($request->user());
        $allowed = $this->companyScope($request);

        $query = LegalDocument::query()
            ->where('legal_entity_id', $entity->id)
            ->with(self::RELATIONS)
            ->orderByDesc('id');

        if (isset($filters['classification'])) {
            $query->ofCategory($filters['classification']);
        }

        if (isset($filters['state'])) {
            $query->where('state', $filters['state']);
        }

        if (($filters['authoritative_expiry'] ?? false) === true) {
            $query->withAuthoritativeExpiry();
        }

        $window = isset($filters['expiring_within_days']) ? (int) $filters['expiring_within_days'] : null;

        $rows = [];
        $withheld = 0;

        foreach ($query->get() as $document) {
            if (! $this->readerStillReaches($document, $allowed)) {
                $withheld++;
                $rows[] = $this->withheldPayload($document);

                continue;
            }

            $expiry = $this->expiry->of($document, null, $window ?? DocumentExpiry::DEFAULT_WINDOW_DAYS);

            if ($window !== null && ! in_array($expiry['position'], [DocumentExpiry::LAPSED, DocumentExpiry::LAPSING], true)) {
                continue;
            }

            $rows[] = $disclosure->payload($document) + ['expiry' => $expiry];
        }

        return response()->json([
            'data' => $rows,
            'meta' => [
                'legal_entity_id' => (int) $entity->id,
                'withheld_count' => $withheld,
                'parties_visible' => $disclosure->parties,
            ],
        ]);
    }

    public function show(Request $request, LegalEntity $entity, LegalDocument $document): JsonResponse
    {
        $this->sameEntity($entity, $document);

        $disclosure = DocumentDisclosure::visibleTo($request->user());

        if (! $this->readerStillReaches($document, $this->companyScope($request))) {
            return response()->json(['data' => $this->withheldPayload($document)], 403);
        }

        $document->load(self::RELATIONS);

        return response()->json([
            'data' => $disclosure->payload($document) + [
                'expiry' => $this->expiry->of($document),
                'version_chain' => $this->chain($document),
                // R22.16: the history, on the document, for a reader who may see the document.
                'access_history' => $this->history($document),
            ],
        ]);
    }

    /**
     * Record a document, with or without an uploaded original.
     *
     * The file is optional and the omission is honest rather than lax: an owner who holds a paper
     * licence and has not scanned it still needs its expiry on a screen, and refusing the record
     * would mean the platform's answer to "when does the trade licence end" is silence. What is not
     * optional is that a recorded original can only arrive through the one pipeline.
     */
    public function store(Request $request, LegalEntity $entity): JsonResponse
    {
        $data = $request->validate([
            'classification' => ['required', 'string', 'in:'.implode(',', DocumentCategory::CATEGORIES)],
            'title' => ['required', 'string', 'max:255'],
            'title_ar' => ['required', 'string', 'max:255'],
            'reference' => ['sometimes', 'nullable', 'string', 'max:128'],
            'jurisdiction_id' => ['sometimes', 'nullable', 'integer'],
            'legal_authority_id' => ['sometimes', 'nullable', 'integer'],
            'issued_on' => ['sometimes', 'nullable', 'date'],
            'expires_on' => ['sometimes', 'nullable', 'date'],
            'expiry_provenance' => ['sometimes', 'nullable', 'string'],
            'expiry_citation' => ['sometimes', 'nullable', 'string', 'max:128'],
            'expiry_confidence' => ['sometimes', 'nullable', 'numeric', 'between:0,1'],
            'classification_method' => ['sometimes', 'nullable', 'string', 'max:32'],
            'classification_version' => ['sometimes', 'nullable', 'string', 'max:32'],
            'classification_confidence' => ['sometimes', 'nullable', 'numeric', 'between:0,1'],
            'retain_until' => ['sometimes', 'nullable', 'date'],
            'supersedes_id' => ['sometimes', 'integer'],

            /*
             * No `mimes:` or `mimetypes:` rule, deliberately. `AcceptedTypes` is this application's
             * one allowlist and it decides from a `fileinfo` byte-sniff rather than from what the
             * client claimed; a validation rule here would be a second list that disagrees with it,
             * which R22.11 names as a top duplication risk.
             */
            'file' => ['sometimes', 'file'],
        ]);

        $attachment = null;

        if ($request->hasFile('file')) {
            try {
                $attachment = $this->attachments->storeForLegalEntity(
                    (int) $entity->id,
                    $request->user(),
                    EntityBooks::verifiedCompanies($entity),
                    $request->file('file'),
                );
            } catch (AttachmentRefused $refused) {
                // The refusal already carries its bilingual reason; `asValidation()` puts it where
                // a client reads every other field error.
                throw $refused->asValidation();
            }
        }

        [$document, $problems] = $this->register->record(
            [...$data, 'legal_entity_id' => (int) $entity->id],
            $request->user(),
            $attachment,
        );

        if ($document === null) {
            // The bytes arrived and the legal record did not, so the orphan goes. Leaving it would
            // put a file on the disk that nothing points at and no retention rule reaches.
            $attachment?->delete();

            return $this->refused($problems);
        }

        $document->load(self::RELATIONS);

        return response()->json([
            'data' => DocumentDisclosure::visibleTo($request->user())->payload($document)
                + ['expiry' => $this->expiry->of($document)],
        ], 201);
    }

    /** A person stands behind an extracted expiry date — R22.8. */
    public function verifyExpiry(Request $request, LegalEntity $entity, LegalDocument $document): JsonResponse
    {
        $this->sameEntity($entity, $document);

        $data = $request->validate(['expires_on' => ['required', 'date_format:Y-m-d']]);

        [$updated, $problems] = $this->register->verifyExpiry($document, $data['expires_on'], $request->user());

        if ($updated === null) {
            return $this->refused($problems);
        }

        $updated->load(self::RELATIONS);

        return response()->json([
            'data' => DocumentDisclosure::visibleTo($request->user())->payload($updated)
                + ['expiry' => $this->expiry->of($updated)],
        ]);
    }

    /** Place or lift a legal hold — R22.17. */
    public function hold(Request $request, LegalEntity $entity, LegalDocument $document): JsonResponse
    {
        $this->sameEntity($entity, $document);

        $data = $request->validate([
            'legal_hold' => ['required', 'boolean'],
            'reason' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        [$updated, $problems] = $this->register->setHold(
            $document,
            (bool) $data['legal_hold'],
            $data['reason'] ?? null,
            $request->user(),
        );

        if ($updated === null) {
            return $this->refused($problems);
        }

        $updated->load(self::RELATIONS);

        return response()->json(['data' => DocumentDisclosure::visibleTo($request->user())->payload($updated)]);
    }

    /**
     * The only way to the bytes — R22.10, R22.19, R22.16.
     *
     * Checks the scope, re-reads the hash, writes one audit row, streams with the disposition and
     * the nosniff header the existing attachment download already sets. The hash check is before
     * the stream and not after: a file whose bytes no longer match what arrived is not evidence,
     * and handing it over while recording a mismatch would be the wrong order of operations.
     */
    public function download(Request $request, LegalEntity $entity, LegalDocument $document): StreamedResponse
    {
        $this->sameEntity($entity, $document);

        abort_unless($this->readerStillReaches($document, $this->companyScope($request)), 403);

        $attachment = $document->attachment;

        abort_if($attachment === null || $attachment->path === null, 404);

        [$intact, $problems] = $this->register->verifyBytes($document);

        if (! $intact) {
            $this->audit->log(
                'legal.document.integrity_failed',
                $document,
                [],
                ['legal_entity_id' => (int) $document->legal_entity_id, 'problems' => $problems],
                $request->user(),
            );

            // 409, not 404 and not 500: the document exists and the reader may have it, but what is
            // on the disk is not what this platform recorded. A named conflict is the honest answer
            // and the only one a screen can explain.
            abort(409, implode(' ', $problems));
        }

        $this->audit->log(
            'legal.document.downloaded',
            $document,
            [],
            [
                'legal_entity_id' => (int) $document->legal_entity_id,
                'classification' => (string) $document->classification,
                'sha256' => (string) $attachment->sha256,
            ],
            $request->user(),
        );

        return Storage::disk($attachment->disk())->download($attachment->path, $attachment->original_name, [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** A document of another legal person is a 404: its existence is not this reader's to learn. */
    private function sameEntity(LegalEntity $entity, LegalDocument $document): void
    {
        abort_unless((int) $document->legal_entity_id === (int) $entity->id, 404);
    }

    /**
     * The already-resolved scope, not a fresh resolution.
     *
     * `ResolveCompanyContext` has run by the time a route reaches here, and resolving again would
     * answer a different question from the one the middleware answered.
     *
     * @return list<int>
     */
    private function companyScope(Request $request): array
    {
        return $this->companies->ids();
    }

    /** @param list<int> $allowed */
    private function readerStillReaches(LegalDocument $document, array $allowed): bool
    {
        $attachment = $document->attachment;

        // A document with no stored original carries no company scope of its own, so the legal
        // entity grant is the whole gate — which is what §29 requires for an entity with no Odoo
        // company at all: the same fail-closed authorisation, not an unscoped exception.
        return $attachment === null || $attachment->stillReadableBy($allowed);
    }

    /**
     * What a reader who has lost the scope sees. An allowlist of the fields that are safe to keep.
     *
     * Built by naming what may go out rather than by removing what may not. `Attachments::listFor()`
     * records why in a comment worth repeating: a denylist there once returned `original_name`
     * verbatim in the very response meant to withhold the file.
     *
     * @return array<string, mixed>
     */
    private function withheldPayload(LegalDocument $document): array
    {
        return [
            'id' => (int) $document->id,
            'legal_entity_id' => (int) $document->legal_entity_id,
            'state' => LegalDocument::WITHHELD_STATE,
            'withheld' => true,
            'reason' => 'This document belongs to a company you no longer reach.',
            'reason_ar' => 'ينتمي هذا المستند إلى شركة لم تعد تصل إليها.',
        ];
    }

    /**
     * The version chain, oldest first, as ids and versions only.
     *
     * Titles are not repeated here: they are masked per document by the disclosure, and a chain
     * that carried them would publish the words a masked row exists to withhold.
     *
     * @return list<array<string, mixed>>
     */
    private function chain(LegalDocument $document): array
    {
        $chain = LegalDocument::query()
            ->where('legal_entity_id', $document->legal_entity_id)
            ->where(function ($query) use ($document): void {
                $query->whereKey($document->id)
                    ->orWhere('supersedes_id', $document->id)
                    ->orWhereKey($document->supersedes_id ?? 0);
            })
            ->orderBy('version')
            ->get(['id', 'version', 'state', 'superseded_at', 'supersedes_id']);

        return $chain->map(static fn (LegalDocument $row): array => [
            'id' => (int) $row->id,
            'version' => (int) $row->version,
            'state' => (string) $row->state,
            'superseded_at' => $row->superseded_at?->toIso8601String(),
        ])->values()->all();
    }

    /**
     * R22.16's access history.
     *
     * Four fields: what happened, who did it, when, and nothing else. The audit row's `context`
     * carries hashes and classifications and is not republished here — a history panel is a list of
     * acts, and widening it into a second read of the audit log would put the trail's own payloads
     * on a screen gated only by `legal.view`.
     *
     * @return list<array<string, mixed>>
     */
    private function history(LegalDocument $document): array
    {
        return AuditLog::query()
            ->where('subject_type', LegalDocument::class)
            ->where('subject_id', (string) $document->id)
            ->orderByDesc('id')
            ->limit(50)
            ->get(['id', 'action', 'actor_label', 'created_at'])
            ->map(static fn (AuditLog $row): array => [
                'action' => (string) $row->action,
                'actor' => $row->actor_label,
                'at' => $row->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();
    }

    /** @param list<string> $problems */
    private function refused(array $problems): JsonResponse
    {
        return response()->json([
            'message' => 'This document could not be recorded as described.',
            'message_ar' => 'تعذّر تسجيل هذا المستند بالوصف المذكور.',
            'problems' => $problems,
        ], 422);
    }
}
