<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Provision;

use App\Http\Resources\Workforce\LayoutAnswer;
use App\Http\Support\Refusal;
use App\Models\WorkforceOffice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** How the desks of the house are refused: not permitted is 403, somebody was quicker is 409, everything else 422. */
trait TellsTheHouse
{
    /** @param  list<string>  $problems */
    private function refused(array $problems): JsonResponse
    {
        return Refusal::because($problems, LayoutAnswer::WORDS, match (true) {
            in_array('not_permitted', $problems, true) => 403,
            array_intersect(['changed_meanwhile', 'another_was_published', 'draft_is_gone'], $problems) !== [] => 409,
            default => 422,
        });
    }

    /** @param  list<string>  $problems */
    private function house(array $problems, Request $request, WorkforceOffice $office, LayoutAnswer $answer): JsonResponse
    {
        return $problems === [] ? response()->json(['data' => $answer->whole($office, $request->user())]) : $this->refused($problems);
    }
}
