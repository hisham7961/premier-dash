<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Ai\Attachments\AttachmentRefused;
use App\Domain\Reporting\MissingPdfBrowser;
use App\Http\Controllers\Controller;
use App\Http\Support\LegalDocumentView;
use App\Http\Support\RedactedCopies;
use App\Http\Support\Refusal;
use App\Http\Support\RoomView;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Making a copy of a paper with passages taken out of it.
 *
 * Reading the words of a paper is being given the paper, so both routes cost what taking its file
 * away costs.
 */
final class RedactedCopyController extends Controller
{
    public function __construct(
        private readonly RedactedCopies $copies,
        private readonly LegalDocumentView $view,
    ) {}

    /** The words of the latest reading, to choose from. */
    public function words(Request $request, LegalEntity $entity, LegalDocument $document): JsonResponse
    {
        /** @var User $reader */
        $reader = $request->user();

        if (($refused = $this->refusal($entity, $document, $reader)) !== null) {
            return $refused;
        }

        [$words, $problems] = $this->copies->show($document, $reader);

        return response()->json([
            'data' => [
                'id' => (int) $document->id,
                'title' => $document->title,
                'title_ar' => $document->title_ar,
                'version' => (int) $document->version,
                'words' => $words,
            ],
            'meta' => RedactedCopies::choices() + [
                'recognised' => $words === null ? null : RedactedCopies::warning($document),
                'in_the_way' => Refusal::notes($problems, RoomView::WORDS),
            ],
        ])->withHeaders(['Cache-Control' => 'no-store, private']);
    }

    public function store(Request $request, LegalEntity $entity, LegalDocument $document): JsonResponse
    {
        /** @var User $by */
        $by = $request->user();

        if (($refused = $this->refusal($entity, $document, $by)) !== null) {
            return $refused;
        }

        $asked = $request->validate([
            'passages' => ['present', 'array', 'max:'.RedactedCopies::MOST_PASSAGES],
            'passages.*.text' => ['required', 'string', 'max:2000'],
            'passages.*.kind' => ['required', Rule::in(RedactedCopies::KINDS)],
            'reason' => ['present', 'nullable', 'string', 'max:500'],
            'title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'title_ar' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        try {
            [$copy, $problems] = $this->copies->make($by, $document, array_values($asked['passages']), (string) $asked['reason'], $asked);
        } catch (AttachmentRefused $refused) {
            throw $refused->asValidation(app()->getLocale());
        } catch (MissingPdfBrowser) {
            return response()->json(MissingPdfBrowser::answer(), 503);
        }

        return $copy === null
            ? Refusal::because($problems, RoomView::WORDS)
            : response()->json(['data' => $this->view->detail($copy, $by)], 201);
    }

    private function refusal(LegalEntity $entity, LegalDocument $document, User $reader): ?JsonResponse
    {
        $this->view->admit($entity, $document);

        return $this->view->mayHandOn($document, $reader) ? null : Refusal::because(['words_withheld'], RoomView::WORDS, 403);
    }
}
