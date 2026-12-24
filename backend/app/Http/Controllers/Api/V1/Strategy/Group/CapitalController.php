<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Group;

use App\Domain\Strategy\Center\GroupInView;
use App\Domain\Strategy\Group\CapitalScore;
use App\Domain\Strategy\Group\Comparison;
use App\Domain\Strategy\Group\OptionDesk;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Group\CapitalLaidRequest;
use App\Http\Requests\Strategy\Group\TieRequest;
use App\Http\Resources\Strategy\GroupAnswer;
use App\Http\Support\Refusal;
use App\Models\StrategyCapitalOption;
use App\Models\StrategyCapitalTie;
use Illuminate\Http\JsonResponse;

/** What several companies would use capital for, beside one another. */
final class CapitalController extends Controller
{
    private const PER_PAGE = 50;

    public function __construct(private readonly GroupInView $group) {}

    public function index(): JsonResponse
    {
        $page = StrategyCapitalOption::query()->whereIn('state', StrategyCapitalOption::OPEN)->orderBy('legal_entity_id')->orderBy('id')->paginate(self::PER_PAGE);

        return response()->json([
            'data' => ['options' => array_map(GroupAnswer::option(...), $page->items()), 'weights' => CapitalScore::WEIGHTS],
            'meta' => ['total' => $page->total(), 'current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'last_page' => $page->lastPage()],
            'scope' => GroupAnswer::scope($this->group),
        ]);
    }

    /** Laid in an order without writing anything down. */
    public function laid(CapitalLaidRequest $request, Comparison $comparison): JsonResponse
    {
        $content = CapitalLaidRequest::content($request->validated());

        if (StrategyCapitalOption::query()->whereKey($content['option_ids'])->count() !== count($content['option_ids'])) {
            return Refusal::because(['unknown_option'], 'strategy_group');
        }

        return response()->json([
            'data' => GroupAnswer::worked($comparison->worked($this->group->companies, $content, $request->user()), $content['currency'], $content['available']),
            'scope' => GroupAnswer::scope($this->group),
        ]);
    }

    public function tie(TieRequest $request, OptionDesk $desk): JsonResponse
    {
        $ends = StrategyCapitalOption::query()->whereKey([$request->integer('option_id'), $request->integer('other_option_id')])->get()->keyBy('id');
        [$one, $other] = [$ends->get($request->integer('option_id')), $ends->get($request->integer('other_option_id'))];

        if ($one === null || $other === null) {
            return Refusal::because(['unknown_option'], 'strategy_group');
        }

        [$tie, $problems] = $desk->tie($one, $other, $request->validated('kind'), $request->validated('because'), $request->validated('language'), $request->user());

        return $tie === null ? Refusal::because($problems, 'strategy_group') : response()->json(['data' => GroupAnswer::tie($tie)], $tie->wasRecentlyCreated ? 201 : 200);
    }

    public function untie(TieRequest $request, StrategyCapitalTie $tie, OptionDesk $desk): JsonResponse
    {
        $desk->untie($tie, $request->validated('because'), $request->user());

        return response()->json(['data' => ['id' => (int) $tie->id, 'ended' => true]]);
    }
}
