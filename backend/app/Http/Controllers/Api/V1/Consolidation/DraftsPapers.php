<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Consolidation;

use App\Http\Support\Consolidation\PaperView;
use App\Models\ConsolidationGroup;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Listing one kind of paper of a group, and answering with one of them. */
abstract class DraftsPapers extends ConsolidationController
{
    protected const FROM = ['effective_from' => ['required', ...self::DAY], 'note' => ['sometimes', 'nullable', 'string', 'max:2000']];

    protected const PER_PAGE = 50;

    public function __construct(protected readonly PaperView $view) {}

    /** @param  class-string<Model>  $model */
    protected function listed(ConsolidationGroup $group, string $model, string $by): JsonResponse
    {
        $page = $model::query()->where('consolidation_group_id', $group->id)->with(PaperView::WITH)->orderByDesc($by)->paginate(self::PER_PAGE);

        return response()->json([
            'data' => array_map($this->view->short(...), $page->items()),
            'meta' => self::pages($page),
        ]);
    }

    /** @param  array{0: Model|null, 1: list<string>}  $done */
    protected function answered(Request $request, array $done, int $status = 200): JsonResponse
    {
        [$paper, $problems] = $done;

        return $paper === null ? self::refused($problems) : $this->shown($request, $paper, $status);
    }

    protected function shown(Request $request, Model $paper, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $this->view->whole($paper->fresh(PaperView::everythingOf($paper)) ?? $paper, self::reader($request))], $status);
    }
}
