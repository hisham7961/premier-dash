<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Studio;

use App\Http\Resources\Workforce\StudioAnswer;
use App\Http\Support\Refusal;
use Illuminate\Http\JsonResponse;

trait TellsTheStudio
{
    /** @param  list<string>  $problems */
    private function refused(array $problems): JsonResponse
    {
        return Refusal::because($problems, StudioAnswer::WORDS, match (true) {
            in_array('not_permitted', $problems, true) => 403,
            in_array('changed_meanwhile', $problems, true) => 409,
            default => 422,
        });
    }
}
