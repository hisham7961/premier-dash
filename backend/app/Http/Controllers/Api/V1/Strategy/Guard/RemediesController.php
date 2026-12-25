<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Guard;

use App\Domain\Strategy\Guard\CostOfAWay;
use App\Domain\Strategy\Guard\ForecastBook;
use App\Domain\Strategy\Guard\RemedyDesk;
use App\Domain\Strategy\Ports\StrategyTasks;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Guard\ChooseRemedyRequest;
use App\Http\Requests\Strategy\Guard\CostOfAWayRequest;
use App\Http\Requests\Strategy\Guard\ListRemediesRequest;
use App\Http\Requests\Strategy\Guard\RemedyDoneRequest;
use App\Http\Requests\Strategy\Guard\SayWhyRequest;
use App\Http\Resources\Strategy\GuardAnswer;
use App\Http\Support\Refusal;
use App\Models\LegalEntity;
use App\Models\StrategyForecast;
use App\Models\StrategyRemedy;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What is done about incidents, how far it is, and what came of it; and the forecasts the guardians rest on. */
final class RemediesController extends Controller
{
    private const PER_PAGE = 25;

    private const GOING = [StrategyRemedy::WAITING, StrategyRemedy::APPROVED, StrategyRemedy::UNDERWAY, StrategyRemedy::DONE];

    public function __construct(private readonly RemedyDesk $desk) {}

    public function index(ListRemediesRequest $request, LegalEntity $entity): JsonResponse
    {
        $state = $request->validated('state', 'going');
        $found = StrategyRemedy::query()->with(['holder', 'askedBy', 'costBy', 'incident.holder'])->whereHas('incident')->where('weight', '!=', StrategyRemedy::NOTHING)
            ->when($state !== 'all', static fn ($all) => $all->whereIn('state', $state === 'going' ? self::GOING : [$state]))
            ->when($request->validated('whose') === 'mine', static fn ($all) => $all->where('holder_id', $request->user()->id))
            ->orderByRaw('coalesce(due_on, measure_on) nulls last')->orderByDesc('id')->paginate((int) $request->validated('per_page', self::PER_PAGE));

        return response()->json([
            'data' => array_map(static fn (StrategyRemedy $one): array => [
                ...GuardAnswer::remedy($one, $request->user()), 'incident' => GuardAnswer::incident($one->incident),
            ], $found->items()),
            'meta' => ['total' => $found->total(), 'current_page' => $found->currentPage(), 'per_page' => $found->perPage(), 'last_page' => $found->lastPage()],
        ]);
    }

    public function show(Request $request, LegalEntity $entity, StrategyRemedy $remedy, StrategyTasks $tasks): JsonResponse
    {
        return response()->json(['data' => [...GuardAnswer::remedy($remedy, $request->user()), 'tasks' => $tasks->about($remedy, $request->user())]]);
    }

    public function choose(ChooseRemedyRequest $request, LegalEntity $entity, StrategyRemedy $remedy): JsonResponse
    {
        $id = $request->validated('holder_id');
        $holder = $id === null ? null : User::query()->where('is_active', true)->find($id);

        return $this->after($id !== null && $holder === null ? ['may_not_see_it'] : $this->desk->choose($remedy, $request->user(), $holder, $request->validated('due_on'), $request->validated('because')), $remedy, $request->user());
    }

    public function start(Request $request, LegalEntity $entity, StrategyRemedy $remedy): JsonResponse
    {
        return $this->after($this->desk->start($remedy, $request->user()), $remedy, $request->user());
    }

    public function done(RemedyDoneRequest $request, LegalEntity $entity, StrategyRemedy $remedy): JsonResponse
    {
        return $this->after($this->desk->done($remedy, $request->user(), $request->validated('note'), $request->validated('on')), $remedy, $request->user());
    }

    public function drop(SayWhyRequest $request, LegalEntity $entity, StrategyRemedy $remedy): JsonResponse
    {
        return $this->after($this->desk->drop($remedy, $request->user(), $request->validated('note')), $remedy, $request->user());
    }

    /** Somebody writes down what a way costs, as their word. */
    public function cost(CostOfAWayRequest $request, LegalEntity $entity, StrategyRemedy $remedy, CostOfAWay $costs): JsonResponse
    {
        return $this->after($costs->say($remedy, $request->user(), $request->cost()), $remedy, $request->user());
    }

    public function takeCostBack(Request $request, LegalEntity $entity, StrategyRemedy $remedy, CostOfAWay $costs): JsonResponse
    {
        return $this->after($costs->say($remedy, $request->user(), null), $remedy, $request->user());
    }

    /** What was said of the months ahead, and how far off it was where they are over. */
    public function forecasts(LegalEntity $entity): JsonResponse
    {
        $all = StrategyForecast::query()->orderByDesc('days_from')->orderBy('metric')->orderBy('days_to')->limit(60)->get();

        return response()->json(['data' => [
            'figures' => $all->pluck('metric')->unique()->values()->map(static fn (string $metric): array => ['metric' => $metric, ...ForecastBook::reliability((int) $entity->id, $metric)])->all(),
            'forecasts' => $all->map(GuardAnswer::forecast(...))->all(),
        ]]);
    }

    /** @param  list<string>  $problems */
    private function after(array $problems, StrategyRemedy $remedy, User $reader): JsonResponse
    {
        return $problems === [] ? response()->json(['data' => GuardAnswer::remedy($remedy->refresh()->load(['holder', 'askedBy', 'costBy']), $reader)]) : Refusal::because($problems, 'strategy_guard');
    }
}
