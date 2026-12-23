<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Ai\Attachments\AcceptedTypes;
use App\Domain\Ai\Attachments\AttachmentRefused;
use App\Domain\Ai\Attachments\Attachments;
use App\Domain\Ai\Attachments\Limits;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Domain\Legal\Documents\DocumentExpiry;
use App\Domain\Legal\Documents\DocumentRegister;
use App\Domain\Legal\Documents\DocumentSearch;
use App\Domain\Legal\Documents\Reading\Clause;
use App\Domain\Legal\EntityBooks;
use App\Http\Controllers\Controller;
use App\Http\Support\LegalDocumentDelivery;
use App\Http\Support\LegalDocumentView;
use App\Http\Support\ListAcross;
use App\Jobs\ReadAttachment;
use App\Jobs\ReadLegalDocument;
use App\Models\LegalDocument;
use App\Models\LegalDocumentLink;
use App\Models\LegalEntity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
 * ## Two gates on every route, both re-evaluated every time
 *
 * `legal.view` plus the resolved legal-entity scope reaches the row; the reader must *also* still
 * hold every company the file was scoped to when it arrived. {@see LegalDocumentView::admit()} asks
 * the second, and it is what makes a revocation reach a file that was stored before it. A list
 * withholds such a document in place, because a row that vanished would read as a business with no
 * contracts. A search leaves it out, because a row that came back would say the word was in it.
 *
 * ## There is no link, and no public path
 *
 * R22.19. {@see download()} is the only way to the bytes, it authenticates, it re-checks the hash of
 * what it is about to hand over, and it writes exactly one audit row. No `Storage::url()`, no
 * `temporaryUrl()`, no disk with public visibility.
 */
final class LegalDocumentController extends Controller
{
    public function __construct(
        private readonly DocumentRegister $register,
        private readonly Attachments $attachments,
        private readonly CompanyContext $companies,
        private readonly LegalDocumentView $view,
        private readonly LegalDocumentDelivery $delivery,
        private readonly DocumentSearch $search = new DocumentSearch,
    ) {}

    /** The vocabulary a client needs before it can draw a filing cabinet. A catalogue, not data. */
    public function vocabulary(): JsonResponse
    {
        return response()->json([
            'data' => [
                'categories' => DocumentCategory::CATEGORIES,
                'category_labels' => DocumentCategory::labels(),
                // Those a missing end date is worth remarking on, and all an end date is asked for.
                'expirable_categories' => DocumentCategory::EXPIRABLE,
                'may_end_categories' => DocumentCategory::MAY_END,
                'sensitive_categories' => DocumentCategory::NAMES_A_PARTY,
                'states' => LegalDocument::STATES,
                'provenances' => LegalDocument::PROVENANCES,
                'authoritative_provenances' => LegalDocument::AUTHORITATIVE,
                'expiry_positions' => DocumentExpiry::POSITIONS,
                'default_expiry_window_days' => DocumentExpiry::DEFAULT_WINDOW_DAYS,
                'clause_labels' => Clause::labels(),
                'risky_clauses' => Clause::RISKY,
                'link_kinds' => array_keys(LegalDocumentLink::KINDS),
                'accepted_extensions' => AcceptedTypes::extensions(asRecord: true),
                'max_bytes' => Limits::bytes(),
            ],
            'meta' => [
                'note' => 'An expiry date is what the document says. Whether a lapse creates a duty is the obligation engine\'s answer, not this one.',
                'note_ar' => 'تاريخ الانتهاء هو ما يذكره المستند. أمّا إن كان انقضاؤه يُنشئ واجباً فذلك جواب محرّك الالتزامات لا هذا.',
            ],
        ]);
    }

    /**
     * Every document this reader reaches, whichever entity it belongs to. Asked of all their companies in
     * `entities`, each line names its company and the counts are kept company by company.
     */
    public function search(Request $request, ListAcross $lists): JsonResponse
    {
        if (! $request->filled('entities')) {
            return $this->listing($request, null);
        }

        return $lists->over($request, fn (array $companies, int $off): JsonResponse => $this->listing($request, null, $companies, $off));
    }

    /** 404 for an entity out of scope, never 403: a 403 would confirm the entity exists. */
    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        return $this->listing($request, $entity);
    }

    public function show(Request $request, LegalEntity $entity, LegalDocument $document): JsonResponse
    {
        $this->view->admit($entity, $document);
        $this->view->viewed($document, $request->user());

        return response()->json(['data' => $this->view->detail($document, $request->user())]);
    }

    /**
     * Record a document, with or without an uploaded original.
     *
     * The file is optional and the omission is honest rather than lax: an owner who holds a paper
     * licence and has not scanned it still needs its expiry on a screen, and refusing the record
     * would mean the platform's answer to "when does the trade licence end" is silence. What is not
     * optional is that a recorded original can only arrive through the one pipeline.
     *
     * Nothing but the file has to be given. Its name stands until somebody writes a better one, and
     * the kind of paper is suggested from what it says and marked as a suggestion.
     */
    public function store(Request $request, LegalEntity $entity): JsonResponse
    {
        $data = $request->validate([
            'classification' => ['required_without:file', 'string', 'in:'.implode(',', DocumentCategory::CATEGORIES)],
            'title' => ['required_without_all:title_ar,file', 'nullable', 'string', 'max:255'],
            'title_ar' => ['sometimes', 'nullable', 'string', 'max:255'],
            'reference' => ['sometimes', 'nullable', 'string', 'max:128'],
            'jurisdiction_id' => ['sometimes', 'nullable', 'integer'],
            'authority_id' => ['sometimes', 'nullable', 'integer'],
            'issued_on' => ['sometimes', 'nullable', 'date'],
            'expires_on' => ['sometimes', 'nullable', 'date'],
            'expiry_provenance' => ['sometimes', 'nullable', 'string'],
            'expiry_citation' => ['sometimes', 'nullable', 'string', 'max:128'],
            'expiry_confidence' => ['sometimes', 'nullable', 'numeric', 'between:0,1'],
            'classification_method' => ['sometimes', 'nullable', 'string', 'max:32'],
            'classification_version' => ['sometimes', 'nullable', 'string', 'max:32'],
            'classification_confidence' => ['sometimes', 'nullable', 'numeric', 'between:0,1'],
            'supersedes_id' => ['sometimes', 'integer'],
            // How long a file is kept is a separate authority with its own route. Refused here, and
            // not ignored, so nobody believes they set it.
            'retain_until' => ['prohibited'],
            // Filing the same file a second time is allowed and is never an accident.
            'allow_duplicate' => ['sometimes', 'boolean'],

            /*
             * No `mimes:` or `mimetypes:` rule, deliberately. `AcceptedTypes` is this application's
             * one allowlist and it decides from a `fileinfo` byte-sniff rather than from what the
             * client claimed; a validation rule here would be a second list that disagrees with it,
             * which R22.11 names as a top duplication risk.
             */
            'file' => ['sometimes', 'file'],
        ]);

        $attachment = null;
        $file = $request->file('file');

        if ($file !== null) {
            $already = $file->isValid()
                ? $this->view->mentions($this->register->holding((int) $entity->id, (string) hash_file('sha256', (string) $file->getRealPath())), $request->user())
                : [];

            // The version being replaced holding this same file is refused by the register, which
            // can say so more exactly.
            $already = array_values(array_filter($already, static fn (array $other): bool => $other['id'] !== (int) ($data['supersedes_id'] ?? 0)));

            if ($already !== [] && ! $request->boolean('allow_duplicate')) {
                return response()->json([
                    'message' => 'This file is already on record.',
                    'message_ar' => 'هذا الملف مسجَّل من قبل.',
                    'problems' => ['duplicate:file'],
                    'same_file_as' => $already,
                ], 409);
            }

            try {
                $attachment = $this->attachments->storeForLegalEntity(
                    (int) $entity->id,
                    $request->user(),
                    EntityBooks::verifiedCompanies($entity),
                    $file,
                );
            } catch (AttachmentRefused $refused) {
                // The refusal already carries its bilingual reason; `asValidation()` puts it where
                // a client reads every other field error.
                throw $refused->asValidation(app()->getLocale());
            }
        }

        // A paper called one thing is called that in both languages until somebody says otherwise.
        $name = $data['title'] ?? $data['title_ar'] ?? pathinfo((string) $attachment?->original_name, PATHINFO_FILENAME);

        [$document, $problems] = $this->register->record(
            [
                ...$data,
                'title' => $data['title'] ?? $name,
                'title_ar' => $data['title_ar'] ?? $name,
                'legal_entity_id' => (int) $entity->id,
            ],
            $request->user(),
            $attachment,
            $attachment?->hasBeenRead() === true ? ReadLegalDocument::readingOf($attachment) : null,
        );

        if ($document === null) {
            // The bytes arrived and the legal record did not, so the orphan goes. Leaving it would
            // put a file on the disk that nothing points at and no retention rule reaches.
            $attachment?->letGo();

            return self::refused($problems);
        }

        if ($attachment !== null) {
            ReadAttachment::soon($attachment, $request->user());
        }

        return response()->json(['data' => $this->view->detail($document, $request->user())], 201);
    }

    /** Correct what the register says, or settle what kind of paper this is. */
    public function update(Request $request, LegalEntity $entity, LegalDocument $document): JsonResponse
    {
        $this->view->admit($entity, $document);

        $data = $request->validate([
            'classification' => ['sometimes', 'string', 'in:'.implode(',', DocumentCategory::CATEGORIES)],
            'title' => ['sometimes', 'string', 'max:255'],
            'title_ar' => ['sometimes', 'string', 'max:255'],
            'reference' => ['sometimes', 'nullable', 'string', 'max:128'],
            'jurisdiction_id' => ['sometimes', 'nullable', 'integer'],
            'authority_id' => ['sometimes', 'nullable', 'integer'],
            'issued_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'expires_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ]);

        [$updated, $problems] = $this->register->amend($document, $data, $request->user());

        return $this->answered($updated, $problems, $request);
    }

    /** A person stands behind an extracted expiry date — R22.8. */
    public function verifyExpiry(Request $request, LegalEntity $entity, LegalDocument $document): JsonResponse
    {
        $this->view->admit($entity, $document);

        $data = $request->validate(['expires_on' => ['required', 'date_format:Y-m-d']]);

        [$updated, $problems] = $this->register->verifyExpiry($document, $data['expires_on'], $request->user());

        return $this->answered($updated, $problems, $request);
    }

    /** Place or lift a legal hold — R22.17. */
    public function hold(Request $request, LegalEntity $entity, LegalDocument $document): JsonResponse
    {
        $this->view->admit($entity, $document);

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

        return $this->answered($updated, $problems, $request);
    }

    /** Say how long the file is kept, or that nothing has decided it. */
    public function retention(Request $request, LegalEntity $entity, LegalDocument $document): JsonResponse
    {
        $this->view->admit($entity, $document);

        $data = $request->validate(['retain_until' => ['present', 'nullable', 'date_format:Y-m-d']]);

        [$updated, $problems] = $this->register->setRetention($document, $data['retain_until'], $request->user());

        return $this->answered($updated, $problems, $request);
    }

    /** Take a document out of use without replacing it. The file and its history stay. */
    public function retire(Request $request, LegalEntity $entity, LegalDocument $document): JsonResponse
    {
        $this->view->admit($entity, $document);

        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);

        [$updated, $problems] = $this->register->retire($document, $data['reason'], $request->user());

        return $this->answered($updated, $problems, $request);
    }

    /** The only way to the bytes. Everything it checks and records is in {@see LegalDocumentDelivery}. */
    public function download(Request $request, LegalEntity $entity, LegalDocument $document): StreamedResponse|JsonResponse
    {
        $this->view->admit($entity, $document);

        return $this->delivery->hand($document, $request->user());
    }

    /** @param  list<LegalEntity>|null  $several  where several companies were asked about by name */
    private function listing(Request $request, ?LegalEntity $entity, ?array $several = null, int $off = 0): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['sometimes', 'nullable', 'string', 'min:2', 'max:100'],
            'classification' => ['sometimes', 'string', 'in:'.implode(',', DocumentCategory::CATEGORIES)],
            'state' => ['sometimes', 'string', 'in:'.implode(',', LegalDocument::STATES)],
            'authority_id' => ['sometimes', 'integer'],
            'jurisdiction_id' => ['sometimes', 'integer'],
            'expiry' => ['sometimes', 'string', 'in:'.implode(',', DocumentExpiry::POSITIONS)],
            'expiring_within_days' => ['sometimes', 'integer', 'min:0', 'max:3650'],
            'authoritative_expiry' => ['sometimes', 'boolean'],
            'awaiting_review' => ['sometimes', 'boolean'],
            'held' => ['sometimes', 'boolean'],
            'issued_from' => ['sometimes', 'date'],
            'issued_to' => ['sometimes', 'date'],
            'expires_from' => ['sometimes', 'date'],
            'expires_to' => ['sometimes', 'date'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.DocumentSearch::MAX_PER_PAGE],
        ]);

        foreach (['authoritative_expiry', 'awaiting_review', 'held'] as $flag) {
            if (array_key_exists($flag, $filters)) {
                $filters[$flag] = $request->boolean($flag);
            }
        }

        $page = (int) ($filters['page'] ?? 1);
        $perPage = (int) ($filters['per_page'] ?? DocumentSearch::PER_PAGE);
        unset($filters['page'], $filters['per_page']);

        $reader = $request->user();
        $disclosure = DocumentDisclosure::visibleTo($reader);
        $companies = $this->companies->grantedIds();
        $found = $this->search->page($filters, $disclosure, $companies, $entity === null ? null : (int) $entity->id, $page, $perPage);
        $window = isset($filters['expiring_within_days']) ? (int) $filters['expiring_within_days'] : null;
        $place = isset($filters['jurisdiction_id']) ? (int) $filters['jurisdiction_id'] : null;

        $rows = $found['rows']
            ->load(LegalDocumentView::RELATIONS)
            ->map(function (LegalDocument $document) use ($reader, $window, $filters): array {
                $row = $this->view->row($document, $reader, $window);

                return isset($row['withheld']) ? $row : $row
                    + ['to_check' => DocumentSearch::toCheck($document)]
                    + (isset($filters['q']) ? ['matched_in' => self::matchedIn($document)] : []);
            })
            ->all();

        return response()->json([
            'data' => $several === null ? $rows : ListAcross::naming($several, $rows),
            'meta' => [
                'legal_entity_id' => $entity === null ? null : (int) $entity->id,
                'total' => $found['total'],
                'per_page' => $perPage,
                'current_page' => $page,
                'last_page' => max(1, (int) ceil($found['total'] / $perPage)),
                // Documents of companies the reader no longer reaches. Counted whatever the filters,
                // because a count that moved with them would say which kind each one is.
                'withheld_count' => $found['withheld'],
                // Documents whose words this reader may not see, and which a search therefore skipped.
                'not_searched_count' => $found['not_searched'],
                // Documents with no words to look through, of which only the title, the number and the
                // confirmed values were searched.
                'without_words_count' => $found['without_words'],
                'parties_visible' => $disclosure->parties,
                ...($several === null
                    ? ['summary' => $this->search->summary($companies, $entity === null ? null : (int) $entity->id, $place)]
                    : ListAcross::about(ListAcross::counting($several, $this->search->summaryOfEach(ListAcross::numbers($several), $companies, $place)), $off)),
            ],
        ]);
    }

    /** @return list<string> */
    private static function matchedIn(LegalDocument $document): array
    {
        return array_values(array_filter(
            ['title', 'reference', 'text', 'value'],
            static fn (string $place): bool => (bool) $document->getAttribute('matched_'.$place),
        ));
    }

    /** @param  list<string>  $problems */
    private function answered(?LegalDocument $document, array $problems, Request $request): JsonResponse
    {
        return $document === null
            ? self::refused($problems)
            : response()->json(['data' => $this->view->detail($document, $request->user())]);
    }

    /** @param list<string> $problems */
    private static function refused(array $problems): JsonResponse
    {
        return response()->json([
            'message' => 'This document could not be recorded as described.',
            'message_ar' => 'تعذّر تسجيل هذا المستند بالوصف المذكور.',
            'problems' => $problems,
        ], 422);
    }
}
