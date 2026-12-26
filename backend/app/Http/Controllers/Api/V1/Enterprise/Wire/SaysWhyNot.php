<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Wire;

use App\Domain\Connect\Life\NotSo;
use App\Http\Support\Refusal;
use Closure;
use Illuminate\Http\JsonResponse;

/** What a desk refuses, in words a person can act on. */
trait SaysWhyNot
{
    /** @param  Closure(): JsonResponse  $does */
    private function unlessRefused(Closure $does): JsonResponse
    {
        try {
            return $does();
        } catch (NotSo $not) {
            return Refusal::because($not->problems, 'enterprise_wire', $not->problems === ['changed_meanwhile'] ? 409 : 422);
        }
    }
}
