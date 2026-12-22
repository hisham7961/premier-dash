<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Domain\Legal\Documents\DocumentLinks;
use App\Http\Controllers\Controller;
use App\Http\Support\LegalDocumentView;
use App\Models\LegalDocument;
use App\Models\LegalDocumentLink;
use App\Models\LegalEntity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Which other records of the same legal person a document bears on. */
final class LegalDocumentLinkController extends Controller
{
    public function __construct(
        private readonly DocumentLinks $links,
        private readonly LegalDocumentView $view,
    ) {}

    /** The records of one kind that a document of this entity could be linked to. */
    public function targets(Request $request, LegalEntity $entity): JsonResponse
    {
        $data = $request->validate(['kind' => ['required', 'string', 'in:'.implode(',', array_keys(LegalDocumentLink::KINDS))]]);

        return response()->json([
            'data' => $this->links->candidates((int) $entity->id, $data['kind'], DocumentDisclosure::visibleTo($request->user())),
        ]);
    }

    public function store(Request $request, LegalEntity $entity, LegalDocument $document): JsonResponse
    {
        $this->view->admit($entity, $document);

        $data = $request->validate([
            'kind' => ['required', 'string', 'in:'.implode(',', array_keys(LegalDocumentLink::KINDS))],
            'record_id' => ['required', 'integer', 'min:1'],
            'note' => ['sometimes', 'nullable', 'string', 'max:2000'],
            // For an obligation: file it as the evidence as well, once the stored copy checks out.
            'as_evidence' => ['sometimes', 'boolean'],
        ]);

        [$link, $problems] = $this->links->link(
            $document,
            $data['kind'],
            (int) $data['record_id'],
            $data['note'] ?? null,
            $request->boolean('as_evidence'),
            $request->user(),
        );

        return $link === null
            ? self::refused($problems)
            : response()->json(['data' => $this->view->detail($document, $request->user())], 201);
    }

    public function destroy(Request $request, LegalEntity $entity, LegalDocument $document, LegalDocumentLink $link): JsonResponse
    {
        $this->view->admit($entity, $document);
        abort_unless((int) $link->legal_document_id === (int) $document->id, 404);

        [$removed, $problems] = $this->links->unlink($link, $request->user());

        return $removed
            ? response()->json(['data' => $this->view->detail($document, $request->user())])
            : self::refused($problems);
    }

    /** @param  list<string>  $problems */
    private static function refused(array $problems): JsonResponse
    {
        return response()->json([
            'message' => 'That link could not be made.',
            'message_ar' => 'تعذّر إنشاء هذا الربط.',
            'problems' => $problems,
        ], 422);
    }
}
