<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Domain\Legal\Documents\DocumentPrivilege;
use App\Domain\Legal\ProblemSentences;
use App\Http\Controllers\Controller;
use App\Http\Support\LegalDocumentView;
use App\Models\LegalCase;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Making a document privileged and lifting it, and the privileged papers of one case.
 *
 * All three ask for the key that lets a person see one. Somebody without it would lose sight of
 * what they had just marked, and could not be told what they were lifting. Marking and lifting also
 * ask, as the paper's own page does, whether they hold every company the file came under.
 */
class LegalDocumentPrivilegeController extends Controller
{
    private const SENTENCES = [
        'missing:reason' => ['Say why.', 'اذكر السبب.'],
        'case_not_found' => ['No case with that number belongs to this company.', 'لا توجد قضية بهذا الرقم لهذه الشركة.'],
        'already_privileged' => ['This document is already privileged.', 'هذا المستند يتمتع بالسرية القانونية أصلاً.'],
        'not_privileged' => ['This document is not privileged.', 'هذا المستند لا يتمتع بالسرية القانونية.'],
    ];

    public function __construct(private readonly DocumentPrivilege $privilege, private readonly LegalDocumentView $papers) {}

    public function ofCase(LegalEntity $entity, LegalCase $case): JsonResponse
    {
        abort_unless((int) $case->legal_entity_id === (int) $entity->id, 404);

        return response()->json([
            'data' => LegalDocument::query()
                ->where('legal_entity_id', $entity->id)
                ->where('privileged_for_case_id', $case->id)
                ->with(['privilegedBy:id,name', LegalDocument::FILED_UNDER])
                ->orderByDesc('id')
                ->get()
                ->map($this->marked(...))
                ->all(),
        ]);
    }

    public function mark(Request $request, LegalEntity $entity, LegalDocument $document): JsonResponse
    {
        $this->papers->admit($entity, $document);

        $asked = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
            'legal_case_id' => ['sometimes', 'nullable', 'integer'],
        ]);

        return $this->answer(...$this->privilege->mark(
            $document, $asked['reason'], isset($asked['legal_case_id']) ? (int) $asked['legal_case_id'] : null, $request->user(),
        ));
    }

    public function lift(Request $request, LegalEntity $entity, LegalDocument $document): JsonResponse
    {
        $this->papers->admit($entity, $document);

        return $this->answer(...$this->privilege->lift(
            $document, $request->validate(['reason' => ['required', 'string', 'max:500']])['reason'], $request->user(),
        ));
    }

    /**
     * @param  list<string>  $problems
     * @param  int|null  $copies  how many redacted copies were marked with it
     */
    private function answer(?LegalDocument $document, array $problems, ?int $copies = null): JsonResponse
    {
        if ($document === null) {
            return response()->json([
                'error' => 'unprocessable',
                'problems' => $problems,
                'details' => ProblemSentences::explain(self::SENTENCES, ['This was not accepted.', 'لم يُقبل هذا.'], $problems),
            ], 422);
        }

        return response()->json(['data' => [
            ...$this->marked($document->load('privilegedBy:id,name')),
            ...($copies === null ? [] : ['redacted_copies_marked' => $copies]),
        ]]);
    }

    /** @return array<string, mixed> */
    private function marked(LegalDocument $document): array
    {
        $kind = DocumentCategory::labels()[$document->classification] ?? null;
        // Filed under a company they do not hold, it is said to be there and what it is about is not.
        $words = $this->papers->reaches($document);

        return [
            'id' => (int) $document->id,
            'title' => $words ? $document->title : DocumentDisclosure::MASK,
            'title_ar' => $words ? $document->title_ar : DocumentDisclosure::MASK,
            'classification' => $document->classification,
            'classification_label' => $kind['en'] ?? null,
            'classification_label_ar' => $kind['ar'] ?? null,
            'version' => (int) $document->version,
            'is_redacted_copy' => $document->redacted_from_id !== null,
            'is_privileged' => $document->privileged_at !== null,
            'privileged_at' => $document->privileged_at?->toIso8601String(),
            'privileged_by' => $document->privilegedBy?->name,
            'privilege_reason' => $words || $document->privilege_reason === null ? $document->privilege_reason : DocumentDisclosure::MASK,
            'legal_case_id' => $document->privileged_for_case_id,
        ];
    }
}
