<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal\Concerns;

use App\Domain\Legal\Refusal;
use Illuminate\Http\JsonResponse;

/** One answer to a refused act: nothing was changed, and why, in both languages. */
trait SaysWhyRefused
{
    /** @param  list<string>  $problems */
    private function refused(array $problems): JsonResponse
    {
        return response()->json([
            'message' => __('monitoring.it_was_refused'),
            'problems' => $problems,
            'refusals' => Refusal::explain($problems),
        ], in_array('not_permitted', $problems, true) ? 403 : 422);
    }
}
