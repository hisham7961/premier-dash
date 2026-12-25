<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Gov;

use App\Http\Resources\Workforce\GovAnswer;
use Illuminate\Http\JsonResponse;

trait TellsHowItIsGoverned
{
    /** @param  list<string>  $problems */
    private function refused(array $problems): JsonResponse
    {
        return response()->json([
            'message' => __(GovAnswer::WORDS.'.not_saved', locale: 'en'), 'message_ar' => __(GovAnswer::WORDS.'.not_saved', locale: 'ar'),
            'problems' => array_values(array_unique($problems)), 'details' => GovAnswer::sentences($problems),
        ], match (true) {
            in_array('not_permitted', $problems, true) => 403,
            array_intersect(['changed_meanwhile', 'state_moved', 'digest_mismatch', 'not_pending'], $problems) !== [] => 409,
            default => 422,
        });
    }
}
