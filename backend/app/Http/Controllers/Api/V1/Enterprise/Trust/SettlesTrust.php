<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Trust;

use App\Domain\Fabric\Authority\NotSettled;
use App\Http\Support\Refusal;
use Closure;
use Illuminate\Http\JsonResponse;

/** What every decision about trust is answered with: what was done, or why it was not. */
trait SettlesTrust
{
    /** @param  Closure(): array<string, mixed>  $does */
    private function unlessNotSettled(Closure $does, int $status = 200): JsonResponse
    {
        try {
            return response()->json(['data' => $does()], $status);
        } catch (NotSettled $not) {
            return Refusal::because($not->problems, 'enterprise_trust', array_intersect($not->problems, ['answered_already', 'changed_meanwhile', 'a_change_is_already_waiting']) === [] ? 422 : 409);
        }
    }
}
