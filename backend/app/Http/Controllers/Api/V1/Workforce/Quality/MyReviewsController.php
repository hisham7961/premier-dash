<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Quality;

use App\Http\Controllers\Controller;
use App\Http\Support\WorkforceReviewView;
use App\Models\WorkforceReview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What waits for the reader to look at it, in every office open to them, the longest waiting first. */
final class MyReviewsController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $most = (int) ($request->validate(['most' => ['sometimes', 'integer', 'min:1', 'max:50']])['most'] ?? 20);
        $mine = WorkforceReview::query()->where('state', WorkforceReview::WAITING)->where('reviewer_user_id', $request->user()->id);
        $shown = (clone $mine)->with(WorkforceReviewView::WITH)->orderBy('created_at')->orderBy('id')->limit($most)->get();
        $lines = WorkforceReviewView::lines($shown);

        return response()->json(['data' => array_map(static fn (array $one, WorkforceReview $of): array => ['office_id' => (int) $of->office_id] + $one, $lines, $shown->values()->all()), 'meta' => ['total' => $mine->count()]]);
    }
}
