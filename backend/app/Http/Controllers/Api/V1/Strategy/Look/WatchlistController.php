<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Look;

use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Watching\HowItStands;
use App\Domain\Strategy\Watching\Watchlists;
use App\Domain\Strategy\Watching\WhoCanOwn;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Look\FollowRequest;
use App\Http\Requests\Strategy\Look\TurnWatchedRequest;
use App\Http\Requests\Strategy\Look\WatchlistRequest;
use App\Http\Support\LookView;
use App\Http\Support\Refusal;
use App\Models\LegalEntity;
use App\Models\StrategyFind;
use App\Models\StrategyParty;
use App\Models\StrategyWatchChange;
use App\Models\StrategyWatchItem;
use App\Models\StrategyWatchlist;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The lists of what a company follows outside. */
final class WatchlistController extends Controller
{
    public function __construct(private readonly Watchlists $lists, private readonly CompanyKnowledge $knowledge) {}

    public function index(LegalEntity $entity): JsonResponse
    {
        $lists = StrategyWatchlist::query()->where('legal_entity_id', $entity->id)->with(['party', 'owner'])->orderByRaw("state = 'stopped'")->orderByRaw('created_by is null')->orderBy('id')->get();
        $items = StrategyWatchItem::query()->where('legal_entity_id', $entity->id)->orderBy('id')->get()->groupBy('strategy_watchlist_id');

        return response()->json([
            'data' => $lists->map(static fn (StrategyWatchlist $one): array => LookView::list($one, $items->get($one->id, collect())->all()))->all(),
            'meta' => [
                'owners' => WhoCanOwn::of($this->knowledge->of($entity)), 'about' => LookView::all('list_about', StrategyWatchlist::ABOUT), 'kinds' => LookView::all('watched', StrategyWatchItem::KINDS), 'states' => LookView::all('list_states', StrategyWatchlist::STATES),
                'priorities' => LookView::all('priorities', StrategyWatchlist::PRIORITIES), 'tells_from' => LookView::all('tells_from', StrategyWatchlist::TELLS_FROM), 'stands' => LookView::all('stands', HowItStands::ALL),
            ],
        ]);
    }

    public function store(WatchlistRequest $request, LegalEntity $entity): JsonResponse
    {
        $said = $request->says();
        $problem = $this->isOf($entity, $said);

        return $problem ?? response()->json(['data' => $this->whole($this->lists->make($this->knowledge->of($entity), $said, $request->user()))], 201);
    }

    public function show(LegalEntity $entity, int $watchlist): JsonResponse
    {
        $list = $this->one($entity, $watchlist);

        return $list === null ? Refusal::notFound('strategy_look') : response()->json(['data' => $this->whole($list)]);
    }

    public function update(WatchlistRequest $request, LegalEntity $entity, int $watchlist): JsonResponse
    {
        $list = $this->one($entity, $watchlist);

        if ($list === null) {
            return Refusal::notFound('strategy_look');
        }

        $said = $request->says();
        $problem = $this->isOf($entity, $said);

        if ($problem !== null) {
            return $problem;
        }

        $problems = $this->lists->change($list, $said, $request->integer('version'), $request->user());

        return $problems === [] ? $this->show($entity, $watchlist) : Refusal::because($problems, 'strategy_look', 409);
    }

    public function turn(TurnWatchedRequest $request, LegalEntity $entity, int $watchlist): JsonResponse
    {
        $list = $this->one($entity, $watchlist);

        if ($list === null) {
            return Refusal::notFound('strategy_look');
        }

        $this->lists->turn($list, $request->validated('state'), $request->validated('because'), $request->user());

        return $this->show($entity, $watchlist);
    }

    public function follow(FollowRequest $request, LegalEntity $entity, int $watchlist): JsonResponse
    {
        $list = $this->one($entity, $watchlist);

        if ($list === null) {
            return Refusal::notFound('strategy_look');
        }

        if ($list->state === StrategyWatchlist::STOPPED) {
            return Refusal::because(['list_is_not_followed'], 'strategy_look', 409);
        }

        $said = $request->says();
        $problem = $this->isOf($entity, $said);

        if ($problem !== null) {
            return $problem;
        }

        [$item, $problems] = $this->lists->follow($list, $this->knowledge->of($entity), $said, $request->user());

        return $item === null ? Refusal::because($problems, 'strategy_look') : response()->json(['data' => LookView::item($item->refresh()->load(['watchlist', 'owner']))], $item->wasRecentlyCreated ? 201 : 200);
    }

    /** Follow something that was found, on a list of the reader's choice or on the one the center keeps. */
    public function followFind(Request $request, LegalEntity $entity, int $find): JsonResponse
    {
        $one = StrategyFind::query()->where('legal_entity_id', $entity->id)->with('party')->find($find);

        if ($one === null) {
            return Refusal::notFound('strategy_look');
        }

        $said = $request->validate(['watchlist_id' => ['nullable', 'integer', 'min:1']]);
        $who = $this->knowledge->of($entity);
        $list = isset($said['watchlist_id']) ? $this->one($entity, (int) $said['watchlist_id']) : $this->lists->ofTheCenter($who);

        if ($list === null) {
            return Refusal::notFound('strategy_look');
        }

        if ($one->address === null) {
            return Refusal::because(['has_no_address'], 'strategy_look');
        }

        [$item, $problems] = $this->lists->follow($list, $who, [
            'kind' => in_array($one->kind, ['competitor', 'supplier', 'partner', 'product'], true) ? $one->kind : (in_array($one->kind, ['manufacturer', 'distributor'], true) ? 'supplier' : 'site'),
            'name' => $one->party->name ?? $one->name, 'address' => $one->address, 'strategy_party_id' => $one->strategy_party_id, 'strategy_find_id' => (int) $one->id,
        ], $request->user());

        return $item === null ? Refusal::because($problems, 'strategy_look') : response()->json(['data' => LookView::item($item->refresh()->load(['watchlist', 'owner']))], $item->wasRecentlyCreated ? 201 : 200);
    }

    private function one(LegalEntity $entity, int $watchlist): ?StrategyWatchlist
    {
        return StrategyWatchlist::query()->where('legal_entity_id', $entity->id)->with(['party', 'owner'])->find($watchlist);
    }

    /** @return array<string, mixed> */
    private function whole(StrategyWatchlist $list): array
    {
        $items = $list->items()->with(['owner'])->orderByRaw("state = 'stopped'")->orderByDesc('changed_at')->orderBy('id')->get()->each(static fn (StrategyWatchItem $one) => $one->setRelation('watchlist', $list));

        return [
            ...LookView::list($list, $items->all()), 'followed' => $items->map(LookView::item(...))->all(),
            'latest_changes' => StrategyWatchChange::query()->where('legal_entity_id', $list->legal_entity_id)->whereIn('strategy_watch_item_id', $items->modelKeys())->where('observed_at', '>=', CarbonImmutable::now()->subDays(30))
                ->with('item')->orderByDesc('observed_at')->orderByDesc('id')->limit(10)->get()->map(static fn (StrategyWatchChange $one): array => LookView::change($one))->all(),
        ];
    }

    /** @param  array<string, mixed>  $said */
    private function isOf(LegalEntity $entity, array $said): ?JsonResponse
    {
        $party = $said['strategy_party_id'] ?? null;

        if ($party !== null && ! StrategyParty::query()->where('legal_entity_id', $entity->id)->whereKey($party)->exists()) {
            return Refusal::notFound('strategy_look');
        }

        $owner = isset($said['owner_id']) ? User::query()->find($said['owner_id']) : null;

        return isset($said['owner_id']) && ($owner === null || ! WhoCanOwn::isOne($owner, $this->knowledge->of($entity))) ? Refusal::because(['unknown_owner'], 'strategy_look') : null;
    }
}
