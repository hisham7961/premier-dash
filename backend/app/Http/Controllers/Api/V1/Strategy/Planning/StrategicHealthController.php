<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Planning;

use App\Domain\Strategy\Planning\Needed;
use App\Domain\Strategy\Planning\StrategicHealth;
use App\Domain\Strategy\Scoring\ScoreDesk;
use App\Http\Controllers\Controller;
use App\Http\Support\PlanFinder;
use App\Models\LegalEntity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** How well the company is set up for its strategy, part by part, and how that went. */
final class StrategicHealthController extends Controller
{
    public function __construct(private readonly PlanFinder $find, private readonly StrategicHealth $health, private readonly ScoreDesk $desk) {}

    public function show(Request $request, LegalEntity $entity): JsonResponse
    {
        $who = $this->find->knows($entity, $request);
        $told = $this->health->of($who);
        // Worked out for somebody who may not see all of it, it would be another score under the same name.
        $isShown = Needed::holds(PlanFinder::reader($request), $told['needs'], (int) $entity->id);

        return response()->json(['data' => [
            'is_shown' => $isShown, 'score' => $isShown ? $told['score'] : null, 'how' => $told['how'], 'confidence' => $isShown ? $told['confidence'] : null, 'comparable' => $told['comparable'], 'business_model' => $told['business_model'],
            'trend' => $this->desk->trend(StrategicHealth::MODEL, $entity, null, 365), 'needs' => $isShown ? [] : $told['needs'],
        ]]);
    }
}
