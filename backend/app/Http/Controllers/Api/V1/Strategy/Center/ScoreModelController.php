<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Center;

use App\Domain\Strategy\Said;
use App\Domain\Strategy\Scoring\ChangeOfWeights;
use App\Domain\Strategy\Scoring\ScoreDesk;
use App\Domain\Strategy\Scoring\ScoreModel;
use App\Domain\Strategy\Scoring\ScoreModels;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\ProposeWeightsRequest;
use App\Http\Support\Refusal;
use App\Models\LegalEntity;
use App\Models\StrategyScoreModel;
use App\Models\StrategyScoreProposal;
use Illuminate\Http\JsonResponse;

/** What each score of the center is made of for one company, how that came about, and how somebody asks for something else. */
final class ScoreModelController extends Controller
{
    public function __construct(private readonly ScoreModels $models, private readonly ScoreDesk $desk, private readonly ChangeOfWeights $changes) {}

    public function index(LegalEntity $entity): JsonResponse
    {
        $versions = StrategyScoreModel::query()->with('changedBy')->orderByDesc('version')->get()->groupBy('model');
        $waits = StrategyScoreProposal::query()->with('proposedBy')->where('state', StrategyScoreProposal::PROPOSED)->get()->keyBy('model');

        return response()->json(['data' => array_map(function (ScoreModel $declared) use ($entity, $versions, $waits): array {
            [$model, $version] = $this->desk->inForce($declared->key, $entity);
            // One that was added after the company set its own weights has none yet, and is asked for like the others.
            $weights = $model->weights + array_fill_keys(array_keys(array_diff_key($declared->weights, $model->weights)), '0');

            return [
                'key' => $model->key,
                'name' => $model->nameIn('en'),
                'name_ar' => $model->nameIn('ar'),
                'version' => $version,
                'least_coverage' => $model->leastCoverage,
                'parts' => array_map(static fn (string $part, string $weight): array => [
                    'key' => $part, 'name' => $model->partIn($part, 'en'), 'name_ar' => $model->partIn($part, 'ar'), 'weight' => $weight,
                ], array_keys($weights), array_values($weights)),
                'history' => $versions->get($model->key)?->map(static fn (StrategyScoreModel $one): array => [
                    'version' => $one->version, 'weights' => $one->weights, 'least_coverage' => $one->least_coverage,
                    'because' => $one->because, 'by' => $one->changedBy?->name, 'since' => $one->created_at->toIso8601String(),
                ])->values()->all() ?? [],
                'proposal' => $waits->has($model->key) ? self::proposal($waits->get($model->key)) : null,
            ];
        }, array_values($this->models->all()))]);
    }

    public function propose(ProposeWeightsRequest $request, LegalEntity $entity, string $model): JsonResponse
    {
        [$proposal, $problems] = $this->changes->propose(
            $entity, $model, $request->validated('weights'), $request->validated('least_coverage'), $request->validated('because'), $request->user(),
        );

        return $proposal === null ? Refusal::because($problems, 'strategy_core') : response()->json(['data' => self::proposal($proposal)], 201);
    }

    /** @return array<string, mixed> */
    private static function proposal(StrategyScoreProposal $one): array
    {
        return [
            'id' => (int) $one->id, 'approval_id' => $one->approval_id === null ? null : (int) $one->approval_id, 'version' => $one->instead_of + 1,
            'weights' => $one->weights, 'least_coverage' => $one->least_coverage, 'changes' => $one->changes, 'because' => $one->because,
            'state' => $one->state, 'state_said' => Said::of('strategy_core.score.states.'.$one->state), 'by' => $one->proposedBy?->name, 'at' => $one->created_at->toIso8601String(),
        ];
    }
}
