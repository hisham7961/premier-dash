<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Ai\Attachments\Scanning\SetAside;
use App\Http\Controllers\Controller;
use App\Http\Support\ListQuery;
use App\Http\Support\Refusal;
use App\Http\Support\SetAsideView;
use App\Models\AiAttachment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The files the malware scan found something in, and what becomes of each.
 *
 * Takes a permission of its own that no role has as shipped. Nothing here opens such a file, hands it
 * over or says that it is harmless: it is kept shut, or it is destroyed.
 */
final class FilesSetAsideController extends Controller
{
    private const SORTABLE = ['found' => 'ai_attachments.scanned_at'];

    public function __construct(private readonly SetAside $aside, private readonly SetAsideView $view) {}

    public function index(Request $request): JsonResponse
    {
        $page = ListQuery::apply($this->aside->all()->with(['uploader', 'decider', 'legalDocument']), $request, self::SORTABLE, 'found');

        return $this->unkept(response()->json([
            'data' => array_map(fn (AiAttachment $one): array => $this->view->row($one, $request->user()), $page->items()),
            'meta' => ListQuery::meta($page, $request, self::SORTABLE, 'found') + [
                'scanner' => $this->view->scanner(),
                'words' => ['least' => SetAside::LEAST_WORDS, 'most' => SetAside::MOST_WORDS],
            ],
        ]));
    }

    public function decide(Request $request, AiAttachment $attachment): JsonResponse
    {
        if (! $attachment->isQuarantined()) {
            return Refusal::notFound(SetAsideView::WORDS);
        }

        $asked = $request->validate([
            'decision' => ['required', Rule::in([AiAttachment::KEPT, AiAttachment::DESTROYED])],
            'reason' => ['required', 'string', 'min:'.SetAside::LEAST_WORDS, 'max:'.SetAside::MOST_WORDS],
        ]);
        $problems = $this->aside->decide($attachment, $asked['decision'], $asked['reason'], $request->user());

        return $problems === []
            ? $this->unkept(response()->json(['data' => $this->view->row($attachment->refresh(), $request->user())]))
            : Refusal::because($problems, SetAsideView::WORDS);
    }

    /** What was found, and in whose file, stays in no copy on the way. */
    private function unkept(JsonResponse $answer): JsonResponse
    {
        return $answer->header('Cache-Control', 'no-store');
    }
}
