<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\Expansion\PlaceResearch;
use App\Domain\Legal\Expansion\ResearchProblems;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Recording what was found out about one place on one subject.
 *
 * What a place asks of a business belongs to nobody, like a rule or a source, so it is written under
 * the same key as those. It asserts nothing about any company, and it is compared only once the
 * place's rules have been reviewed.
 */
final class ExpansionResearchController extends Controller
{
    public function __construct(private readonly PlaceResearch $research) {}

    public function record(Request $request, int $jurisdiction, string $subject): JsonResponse
    {
        /** @var User $by */
        $by = $request->user();
        [$fact, $problems] = $this->research->record($jurisdiction, $subject, $request->all(), $by);

        if ($fact === null) {
            return response()->json([
                'error' => 'unprocessable',
                'problems' => $problems,
                'details' => ResearchProblems::explain($problems),
            ], 422);
        }

        return response()->json(['data' => [
            'jurisdiction_id' => (int) $fact->jurisdiction_id,
            'dimension' => (string) $fact->dimension,
            'as_of' => $fact->as_of?->toDateString(),
            'recorded_at' => $fact->recorded_at?->toJSON(),
        ]]);
    }
}
