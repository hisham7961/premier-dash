<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Ties;

use App\Domain\Fabric\Identity\DecisionRefused;
use App\Http\Support\Refusal;
use Closure;
use Illuminate\Http\JsonResponse;

/** What every decision about money is answered with: what stands now, or why it was not done. */
trait AnswersOrSaysWhyNot
{
    /** @param  Closure(): array<string, mixed>  $does */
    private function unlessRefused(Closure $does, int $status = 200): JsonResponse
    {
        try {
            return response()->json(['data' => $does()], $status);
        } catch (DecisionRefused $not) {
            return Refusal::because([$not->why], 'enterprise_ties', $not->status);
        }
    }
}
