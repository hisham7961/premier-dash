<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal\Concerns;

use App\Domain\Legal\Refusal;
use App\Domain\Legal\Status\StatusView;
use App\Models\LegalObligation;
use Illuminate\Http\JsonResponse;

/**
 * What every act on one obligation has in common: reaching it, being refused, and saying how it
 * stands afterwards.
 */
trait AnswersForAnObligation
{
    /** Through the model's own scope, so one belonging to an entity out of reach is simply not there. */
    private function obligation(int $id): ?LegalObligation
    {
        return LegalObligation::query()->whereKey($id)->first();
    }

    private function notThere(): JsonResponse
    {
        return response()->json(['message' => __('legal.obligation_not_found')], 404);
    }

    /** @param  list<string>  $problems */
    private function refused(array $problems): JsonResponse
    {
        return response()->json([
            'message' => __('monitoring.it_was_refused'),
            'problems' => $problems,
            'reasons' => Refusal::explain($problems),
        ], in_array('not_permitted', $problems, true) ? 403 : 422);
    }

    /** @return array<string, mixed> */
    private function standing(int $id): array
    {
        /** @var LegalObligation $row */
        $row = LegalObligation::query()->with(StatusView::LOADS)->findOrFail($id);

        return [
            'obligation_id' => (int) $row->id,
            'lifecycle_state' => (string) $row->lifecycle_state,
            'owner_id' => $row->owner_id === null ? null : (int) $row->owner_id,
            'status' => StatusView::summary($row),
        ];
    }
}
