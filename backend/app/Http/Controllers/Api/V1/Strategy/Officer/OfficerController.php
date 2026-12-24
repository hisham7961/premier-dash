<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Officer;

use App\Domain\Strategy\Officer\Pausing;
use App\Domain\Strategy\Officer\Rounds;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Officer\AnswerStepRequest;
use App\Http\Requests\Strategy\Officer\ListRunsRequest;
use App\Http\Requests\Strategy\Officer\PauseOfficerRequest;
use App\Http\Resources\Strategy\OfficerAnswer;
use App\Http\Support\Refusal;
use App\Jobs\Strategy\TakeATurn;
use App\Models\LegalEntity;
use App\Models\StrategyOfficerRun;
use App\Models\StrategyOfficerStep;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What the officer of a company does, did and waits for; pausing, stopping and letting it go on. */
final class OfficerController extends Controller
{
    private const WORDS = 'strategy_cso';

    public function __construct(private readonly OfficerAnswer $answer) {}

    public function show(Request $request, LegalEntity $entity): JsonResponse
    {
        return response()->json(['data' => $this->answer->officer($entity, $request->user())]);
    }

    public function runs(ListRunsRequest $request, LegalEntity $entity): JsonResponse
    {
        $runs = StrategyOfficerRun::query()->where('legal_entity_id', $entity->id)->with(['stoppedBy', 'mandate'])->orderByDesc('on_day')
            ->paginate((int) ($request->validated('per_page') ?? 20), page: (int) ($request->validated('page') ?? 1));

        return response()->json([
            'data' => $this->answer->runs($runs->getCollection()),
            'meta' => ['page' => $runs->currentPage(), 'per_page' => $runs->perPage(), 'total' => $runs->total(), 'last_page' => $runs->lastPage()],
        ]);
    }

    public function run(Request $request, LegalEntity $entity, StrategyOfficerRun $run): JsonResponse
    {
        return response()->json(['data' => [...$this->answer->runs(collect([$run]))[0], 'steps' => $this->answer->steps($run, $request->user())]]);
    }

    public function answer(AnswerStepRequest $request, LegalEntity $entity, StrategyOfficerStep $step, Rounds $rounds): JsonResponse
    {
        $problems = $rounds->answer($step, $request->boolean('yes'), $request->user());

        if ($problems !== []) {
            return Refusal::because($problems, self::WORDS, in_array('step_does_not_wait', $problems, true) ? 409 : 422);
        }

        if ($request->boolean('yes')) {
            TakeATurn::go((int) $entity->id, $rounds->plan((int) $entity->id));
        }

        return response()->json(['data' => $this->answer->step($step->refresh(), $request->user())]);
    }

    public function pause(PauseOfficerRequest $request, LegalEntity $entity, Pausing $pausing): JsonResponse
    {
        return $this->after($pausing->pause((int) $entity->id, $request->validated('until'), $request->validated('because'), $request->user()), $request, $entity);
    }

    public function stop(PauseOfficerRequest $request, LegalEntity $entity, Pausing $pausing): JsonResponse
    {
        return $this->after($pausing->stop((int) $entity->id, $request->validated('because'), $request->user()), $request, $entity);
    }

    public function resume(Request $request, LegalEntity $entity, Pausing $pausing): JsonResponse
    {
        return $this->after($pausing->goOn((int) $entity->id, $request->user()), $request, $entity);
    }

    /** @param  list<string>  $problems */
    private function after(array $problems, Request $request, LegalEntity $entity): JsonResponse
    {
        return $problems === [] ? $this->show($request, $entity) : Refusal::because($problems, self::WORDS);
    }
}
