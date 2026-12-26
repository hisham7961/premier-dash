<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Planning;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Strategy\Center\CenterSearch;
use App\Domain\Strategy\Contracts\IsFoundBySearch;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Evidence\EvidenceRead;
use App\Domain\Strategy\Figures\CompanyFigures;
use App\Domain\Strategy\Planning\AlternativesCompared;
use App\Domain\Strategy\Planning\MeasuredBy;
use App\Domain\Strategy\Planning\Needed;
use App\Domain\Strategy\Planning\PlanLinks;
use App\Domain\Strategy\Planning\PlanWriting;
use App\Domain\Strategy\Profile\Purpose;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Said;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Planning\HangOnPlanRequest;
use App\Http\Resources\Strategy\EvidenceAnswer;
use App\Http\Resources\Strategy\PlanAnswer;
use App\Http\Support\PlanFinder;
use App\Http\Support\Refusal;
use App\Models\Budget;
use App\Models\LegalEntity;
use App\Models\StrategyEvidence;
use App\Models\StrategyParty;
use App\Models\StrategyPlan;
use App\Models\StrategyPlanLink;
use App\Models\User;
use App\Providers\StrategyServiceProvider;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What a plan is written with: figures, people, budgets, offers and evidence that are there; plans side by side; and what hangs on one. */
final class PlanMaterialController extends Controller
{
    public const MOST_SIDE_BY_SIDE = 4;

    public function __construct(private readonly PlanFinder $find, private readonly PlanLinks $links) {}

    public function show(Request $request, LegalEntity $entity, CompanyFigures $figures): JsonResponse
    {
        $who = $this->find->knows($entity, $request);

        // The page of a record that can hang on a plan asks for the places and nothing else.
        if ($request->query('only') === 'places') {
            return response()->json(['data' => ['places' => PlanLinks::places($who)]]);
        }

        $reader = PlanFinder::reader($request);
        $holds = static fn (User $one, string $permission): bool => CompanyAuthority::holdsForEntity($one, $permission, (int) $entity->id);
        $named = static fn (array $statements): array => array_map(static fn (Statement $one): array => ['key' => $one->key, 'value' => $one->value, 'market' => $one->market, 'standing' => $one->standing], $statements);

        return response()->json(['data' => [
            'is_ready' => $who->isReadyFor(Purpose::PLANNING), 'profile_version' => $who->versionId,
            'figures' => array_values(array_filter(array_map(static fn (string $id): ?array => ! MeasuredBy::exists($id) || ! Needed::holds($reader, $figures->needs($who->company, [$id]), (int) $entity->id) ? null : [
                'id' => $id, 'name' => MeasuredBy::said($id), 'note' => MeasuredBy::note($id), 'unit' => MeasuredBy::unit($id), 'over' => MeasuredBy::spans($id), 'more_is_better' => MeasuredBy::moreIsBetter($id), 'family' => MeasuredBy::family($id),
            ], $figures->offered($entity)))),
            'people' => User::query()->with(['role', 'permissionOverrides'])->where('is_active', true)->orderBy('name')->get()->filter(static fn (User $one): bool => $holds($one, Permissions::STRATEGY_VIEW))->map(PlanAnswer::person(...))->values()->all(),
            'offers' => $named($who->offers()), 'segments' => $named($who->segments()), 'markets' => $named($who->markets()), 'goals' => $named($who->goals()), 'limits' => $named($who->limits()),
            'budgets' => PlanWriting::budgetsFor($who, $reader)->orderByDesc('period_start')->orderByDesc('id')->limit(100)->get()->map(static fn (Budget $one): array => [
                'id' => (int) $one->id, 'measure' => $one->measure, 'scope' => $one->scope, 'member' => $one->member_label, 'from' => $one->period_start->toDateString(), 'to' => $one->period_end->toDateString(), 'amount' => $one->amount, 'currency' => $one->currency_code,
            ])->all(),
            'parties' => StrategyParty::query()->where('state', StrategyParty::CONFIRMED)->orderBy('name')->limit(200)->get()->map(static fn (StrategyParty $one): array => ['id' => (int) $one->id, 'name' => $one->name])->all(),
            'can_hang' => array_map((new CenterSearch(app()->tagged(IsFoundBySearch::class), StrategyServiceProvider::PARTS))->called(...), $this->links->kindNames()),
            'places' => PlanLinks::places($who),
        ]]);
    }

    /** The evidence that is kept for this company, to choose from for a point or an assumption. */
    public function evidence(Request $request, LegalEntity $entity): JsonResponse
    {
        $asked = $request->validate(['kind' => ['nullable', Rule::in(EvidenceKind::ALL)], 'words' => ['nullable', 'string', 'max:100']]);
        $page = StrategyEvidence::query()->when(isset($asked['kind']), static fn (Builder $query): Builder => $query->where('kind', $asked['kind']))
            ->when(isset($asked['words']), static fn (Builder $query): Builder => $query->whereRaw('said::text ilike ?', ['%'.addcslashes($asked['words'], '%_\\').'%']))
            ->whereNotIn('id', StrategyEvidence::query()->whateverItNeeds()->whereNotNull('supersedes_id')->select('supersedes_id'))->orderByDesc('id')->paginate(25);

        return response()->json(['data' => EvidenceAnswer::of(new EvidenceRead(collect($page->items()), false))['rows'], 'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'per_page' => $page->perPage(), 'last_page' => $page->lastPage()]]);
    }

    /** Up to four ways side by side. Nothing is ranked, and nothing is added up over currencies. */
    public function compare(Request $request, LegalEntity $entity, AlternativesCompared $compared): JsonResponse
    {
        $asked = $request->validate(['plans' => ['required', 'array', 'min:2', 'max:'.self::MOST_SIDE_BY_SIDE], 'plans.*' => ['integer', 'min:1', 'distinct']]);
        $plans = StrategyPlan::query()->with('inForce')->whereKey($asked['plans'])->get();
        abort_if($plans->count() !== count($asked['plans']), 404);
        $who = $this->find->knows($entity, $request);

        return response()->json(['data' => [
            'plans' => $plans->sortBy(static fn (StrategyPlan $one): int|false => array_search((int) $one->id, array_map(intval(...), $asked['plans']), true))
                ->map(fn (StrategyPlan $one): array => $compared->one($who, $one, $version = $this->find->version($one), $this->find->lawOf($who, $version), PlanFinder::reader($request)))->values()->all(),
            'note' => Said::of('strategy_plans.compared.note'),
        ]]);
    }

    public function links(Request $request, LegalEntity $entity, int $plan): JsonResponse
    {
        $found = $this->find->plan($plan);

        return response()->json(['data' => ['items' => PlanLinks::itemsOf($found), 'links' => $this->links->on($this->find->knows($entity, $request), $found, PlanFinder::reader($request))]]);
    }

    public function hang(HangOnPlanRequest $request, LegalEntity $entity, int $plan): JsonResponse
    {
        $says = $request->validated();
        [$link, $problems] = $this->links->hangById($this->find->knows($entity, $request), $says['kind'], (int) $says['record_id'], $this->find->plan($plan), $says['item'], $says['item_key'], $says['role'], $says['because'] ?? null, PlanFinder::reader($request));

        return $link === null ? Refusal::because($problems, 'strategy_plans') : $this->links($request, $entity, $plan)->setStatusCode(201);
    }

    public function takeOff(Request $request, LegalEntity $entity, int $plan, int $link): JsonResponse
    {
        $this->links->takeOff(StrategyPlanLink::query()->where('strategy_plan_id', $this->find->plan($plan)->id)->findOrFail($link), PlanFinder::reader($request));

        return $this->links($request, $entity, $plan);
    }
}
