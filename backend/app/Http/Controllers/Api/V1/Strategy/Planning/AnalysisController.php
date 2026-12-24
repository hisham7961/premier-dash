<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Planning;

use App\Domain\Intelligence\Feasibility\InvalidProjectPlan;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Planning\AnalysisDesk;
use App\Domain\Strategy\Planning\AnalysisLook;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Planning\AddPointRequest;
use App\Http\Requests\Strategy\Planning\ChangeAnalysisRequest;
use App\Http\Requests\Strategy\Planning\DecidePointRequest;
use App\Http\Requests\Strategy\Planning\OpenAnalysisRequest;
use App\Http\Resources\Strategy\AnalysisAnswer;
use App\Http\Resources\Strategy\EvidenceAnswer;
use App\Http\Support\PlanFinder;
use App\Http\Support\Refusal;
use App\Models\LegalEntity;
use App\Models\StrategyAnalysis;
use App\Models\StrategyAnalysisItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The analyses a strategy stands on, point by point with what is behind each. */
final class AnalysisController extends Controller
{
    private const WORDS = 'strategy_plans';

    public function __construct(private readonly PlanFinder $find, private readonly AnalysisDesk $desk, private readonly AnalysisAnswer $answer) {}

    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        $asked = $request->validate(['kind' => ['nullable', Rule::in(StrategyAnalysis::KINDS)], 'state' => ['nullable', Rule::in([StrategyAnalysis::LIVE, StrategyAnalysis::ENDED, 'all'])], 'plan' => ['nullable', 'integer', 'min:1']]);
        $state = $asked['state'] ?? StrategyAnalysis::LIVE;
        $page = StrategyAnalysis::query()->with(['plan', 'madeBy'])->when($state !== 'all', static fn (Builder $query): Builder => $query->where('state', $state))
            ->when(isset($asked['kind']), static fn (Builder $query): Builder => $query->where('kind', $asked['kind']))
            ->when(isset($asked['plan']), static fn (Builder $query): Builder => $query->where('strategy_plan_id', $asked['plan']))
            ->orderBy('kind')->orderByDesc('id')->paginate(50);

        return response()->json(['data' => array_map(AnalysisAnswer::row(...), $page->items()), 'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'per_page' => $page->perPage(), 'last_page' => $page->lastPage()]]);
    }

    public function store(OpenAnalysisRequest $request, LegalEntity $entity): JsonResponse
    {
        $says = $request->validated();
        $plan = isset($says['plan_id']) ? $this->find->plan((int) $says['plan_id']) : null;
        $analysis = $this->desk->open($this->find->knows($entity, $request), $says['kind'], $says['name'], $says['frame'] ?? [], $plan, PlanFinder::reader($request));

        return $this->show($request, $entity, (int) $analysis->id)->setStatusCode(201);
    }

    public function show(Request $request, LegalEntity $entity, int $analysis): JsonResponse
    {
        return response()->json(['data' => $this->answer->whole($this->find->knows($entity, $request), $this->find->analysis($analysis), PlanFinder::reader($request))]);
    }

    public function update(ChangeAnalysisRequest $request, LegalEntity $entity, int $analysis): JsonResponse
    {
        $this->desk->change($this->find->analysis($analysis), $request->validated(), PlanFinder::reader($request));

        return $this->show($request, $entity, $analysis);
    }

    /** Let the figures and the book of parties say what they have to say to it. */
    public function look(Request $request, LegalEntity $entity, int $analysis, AnalysisLook $look): JsonResponse
    {
        $found = $this->find->analysis($analysis);

        if ($found->state !== StrategyAnalysis::LIVE) {
            return Refusal::because(['analysis_is_over'], self::WORDS);
        }

        $told = $look->look($this->find->knows($entity, $request), $found, PlanFinder::reader($request));

        return response()->json(['data' => [...$told, 'analysis' => $this->answer->whole($this->find->knows($entity, $request), $found->refresh(), PlanFinder::reader($request))]]);
    }

    public function add(AddPointRequest $request, LegalEntity $entity, int $analysis): JsonResponse
    {
        $found = $this->find->analysis($analysis);
        $insteadOf = $request->validated('instead_of') === null ? null : $this->find->point($found, (int) $request->validated('instead_of'));

        try {
            [$item, $problems] = $this->desk->add($this->find->knows($entity, $request), $found, $request->validated(), PlanFinder::reader($request), $insteadOf);
        } catch (InvalidProjectPlan $e) {
            // @redaction-exempt A sentence of the engine about a field of the calculation, written here and never by a server.
            return response()->json(['message' => $e->getMessage(), 'message_ar' => $e->arabic, 'errors' => ['says.project.'.$e->field => [$e->getMessage()]], 'errors_ar' => ['says.project.'.$e->field => [$e->arabic]]], 422);
        }

        return $item === null ? Refusal::because($problems, self::WORDS) : $this->show($request, $entity, $analysis)->setStatusCode(201);
    }

    public function decide(DecidePointRequest $request, LegalEntity $entity, int $analysis, int $item): JsonResponse
    {
        $problems = $this->desk->decide($this->find->point($this->find->analysis($analysis), $item), $request->validated('decision') === 'keep', $request->validated('because'), PlanFinder::reader($request));

        return $problems === [] ? $this->show($request, $entity, $analysis) : Refusal::because($problems, self::WORDS);
    }

    public function evidence(Request $request, LegalEntity $entity, int $analysis, int $item, EvidenceDesk $evidence): JsonResponse
    {
        return response()->json(['data' => EvidenceAnswer::of($evidence->of($this->find->point($this->find->analysis($analysis), $item), PlanFinder::reader($request)))]);
    }

    /** What was left out or replaced, with who did it and why. */
    public function history(LegalEntity $entity, int $analysis): JsonResponse
    {
        return response()->json(['data' => $this->find->analysis($analysis)->items()->with('decidedBy')->whereIn('state', [StrategyAnalysisItem::REPLACED, StrategyAnalysisItem::LEFT_OUT])->orderByDesc('id')->limit(200)->get()->map(AnalysisAnswer::point(...))->all()]);
    }
}
