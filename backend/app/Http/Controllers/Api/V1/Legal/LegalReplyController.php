<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\Documents\Correspondence\ReplyDrafts;
use App\Domain\Legal\Documents\Correspondence\ReplySources;
use App\Domain\Legal\Documents\Correspondence\StatementSupport;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Http\Controllers\Controller;
use App\Http\Support\LegalCorrespondenceView;
use App\Models\LegalCorrespondence;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Writing the answer to a letter. Preparing, saving, and starting again after it was approved.
 *
 * Every route answers with the letter as it now is, with what each paragraph rests on and which
 * ones rest on nothing.
 */
final class LegalReplyController extends Controller
{
    public function __construct(
        private readonly ReplyDrafts $drafts,
        private readonly LegalCorrespondenceView $view,
    ) {}

    /** Open a reply to a letter, or come back to the one already open. */
    public function store(Request $request, LegalEntity $entity, LegalCorrespondence $correspondence): JsonResponse
    {
        $this->view->admitWriter($entity, $correspondence, $request->user());

        return $this->view->answer($this->drafts->prepare($correspondence, $request->user()), $request->user(), 201);
    }

    /** Save the words as they now stand, as a new version. */
    public function save(Request $request, LegalEntity $entity, LegalCorrespondence $correspondence): JsonResponse
    {
        $this->view->admitWriter($entity, $correspondence, $request->user());

        $data = $request->validate([
            // The version the writer had open, or 0 where there was none.
            'based_on_version' => ['required', 'integer', 'min:0'],
            'paragraphs' => ['required', 'array', 'min:1'],
            'paragraphs.*' => ['array'],
            'paragraphs.*.kind' => ['required', 'string', 'in:'.implode(',', StatementSupport::KINDS)],
            'paragraphs.*.text' => ['sometimes', 'nullable', 'string', 'max:8000'],
            'paragraphs.*.text_ar' => ['sometimes', 'nullable', 'string', 'max:8000'],
            'paragraphs.*.about' => ['sometimes', 'nullable', 'array:for,title,title_ar'],
            'paragraphs.*.about.for' => ['sometimes', 'string', 'max:32'],
            'paragraphs.*.about.title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'paragraphs.*.about.title_ar' => ['sometimes', 'nullable', 'string', 'max:255'],
            'paragraphs.*.rests_on' => ['sometimes', 'array', 'max:20'],
            'paragraphs.*.rests_on.*.kind' => ['required', 'string', 'in:'.implode(',', StatementSupport::SOURCES)],
            'paragraphs.*.rests_on.*.document_id' => ['sometimes', 'nullable', 'integer'],
            'paragraphs.*.rests_on.*.quote' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'paragraphs.*.rests_on.*.rule_version_id' => ['sometimes', 'nullable', 'integer'],
        ]);

        [$draft, $problems] = $this->drafts->save(
            $correspondence,
            array_values($data['paragraphs']),
            (int) $data['based_on_version'],
            $request->user(),
        );

        return $this->view->answer([$draft === null ? null : $correspondence->fresh(), $problems], $request->user(), 201);
    }

    /** What a statement may rest on, for the person choosing. Each is looked at again on saving. */
    public function sources(ReplySources $sources, Request $request, LegalEntity $entity, LegalCorrespondence $correspondence): JsonResponse
    {
        $this->view->admit($entity, $correspondence);

        $documents = $sources->documents($correspondence);
        $disclosure = DocumentDisclosure::visibleTo($request->user());

        return response()->json([
            'data' => [
                'letter' => $correspondence->replies_to_id !== null,
                'case' => $correspondence->isAboutACase(),
                'documents' => $documents
                    ->take(ReplySources::MOST_DOCUMENTS)
                    ->map(static fn (LegalDocument $document): array => $disclosure->mention($document))
                    ->values()
                    ->all(),
                'rules' => $sources->rules($correspondence),
            ],
            'meta' => ['more_documents' => $documents->count() > ReplySources::MOST_DOCUMENTS],
        ]);
    }

    /** Take back an approved reply, to change it as a new one that needs its own approval. */
    public function revise(Request $request, LegalEntity $entity, LegalCorrespondence $correspondence): JsonResponse
    {
        $this->view->admitWriter($entity, $correspondence, $request->user());

        return $this->view->answer($this->drafts->revise($correspondence, $request->user()), $request->user(), 201);
    }

    /** The words of one saved version, as they were. */
    public function version(Request $request, LegalEntity $entity, LegalCorrespondence $correspondence, int $version): JsonResponse
    {
        $this->view->admit($entity, $correspondence);

        $draft = $correspondence->drafts()->with('author:id,name')->where('version', $version)->firstOrFail();

        return response()->json(['data' => $this->view->version($correspondence, $draft, $request->user())]);
    }
}
