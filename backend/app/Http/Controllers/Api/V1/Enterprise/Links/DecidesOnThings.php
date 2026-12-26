<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Links;

use App\Domain\Enterprise\Things\ReviewDesk;
use App\Domain\Fabric\Identity\Decision;
use App\Domain\Fabric\Identity\DecisionRefused;
use App\Http\Requests\Enterprise\Links\DecideRequest;
use App\Http\Support\Refusal;
use App\Models\FabricEntityChange;
use Closure;
use Illuminate\Http\JsonResponse;

/** What every decision about things is answered with: what was done, or why it was not. */
trait DecidesOnThings
{
    /** @param  Closure(): (FabricEntityChange|list<FabricEntityChange>)  $does */
    private function unlessRefused(Closure $does): JsonResponse
    {
        try {
            $done = $does();
        } catch (DecisionRefused $not) {
            return Refusal::because([$not->why], 'enterprise_links', $not->status);
        }

        return response()->json(['data' => is_array($done) ? array_map(ReviewDesk::changed(...), $done) : ReviewDesk::changed($done)]);
    }

    private static function decision(DecideRequest $request): Decision
    {
        return new Decision($request->user(), $request->validated('why'), $request->integer('lock_version'));
    }
}
