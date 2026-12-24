<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Look;

use App\Domain\Strategy\Discovery\WhatWasRead;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Watching\HowItStands;
use App\Domain\Strategy\Watching\Watchlists;
use App\Domain\Strategy\Watching\WhoCanOwn;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Look\FollowRequest;
use App\Http\Requests\Strategy\Look\TurnWatchedRequest;
use App\Http\Resources\Strategy\EvidenceAnswer;
use App\Http\Support\ListQuery;
use App\Http\Support\LookView;
use App\Http\Support\Refusal;
use App\Jobs\Strategy\LookAgain;
use App\Models\LegalEntity;
use App\Models\StrategySearch;
use App\Models\StrategyWatchChange;
use App\Models\StrategyWatchItem;
use App\Models\StrategyWatchlist;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** One thing that is followed with its history, everything that changed, and how much of what is followed is really seen. */
final class WatchedController extends Controller
{
    private const SORTABLE = ['observed_at' => 'observed_at', 'id' => 'id'];

    /** The changes of one thing that come with it. The others are read a page after the other. */
    private const CHANGES = 50;

    private const LINKS_OF_LAW = '/legal/jurisdictions/';

    public function __construct(private readonly Watchlists $lists, private readonly CompanyKnowledge $knowledge) {}

    public function show(Request $request, LegalEntity $entity, int $item): JsonResponse
    {
        $one = $this->one($entity, $item);

        if ($one === null) {
            return Refusal::notFound('strategy_look');
        }

        return response()->json(['data' => [
            ...LookView::item($one, $request->user()),
            'now' => LookView::value($one, $one->now), 'before' => LookView::value($one, $one->before), 'link' => $one->way === StrategyWatchItem::LAW ? self::LINKS_OF_LAW.$one->country : null,
            'history' => $one->seenChanges()->orderByDesc('observed_at')->orderByDesc('id')->limit(self::CHANGES)->get()->map(static fn (StrategyWatchChange $change): array => LookView::change($change, $one->address))->all(),
            'changes_in_all' => $one->seenChanges()->count(),
            // With their exact words, which are for whoever may see the sources. `withheld` says so to anybody else.
            'searches' => LookView::mayReadWords($request->user(), (int) $entity->id) ? $one->searches()->orderByDesc('id')->limit(10)->get()->map(static fn (StrategySearch $search): array => LookView::search($search))->all() : null,
        ], 'meta' => LookView::choices(WhoCanOwn::of($this->knowledge->of($entity)))]);
    }

    public function update(FollowRequest $request, LegalEntity $entity, int $item): JsonResponse
    {
        $one = $this->one($entity, $item);

        if ($one === null) {
            return Refusal::notFound('strategy_look');
        }

        $said = $request->says();
        $owner = isset($said['owner_id']) ? User::query()->find($said['owner_id']) : null;

        if (isset($said['owner_id']) && ($owner === null || ! WhoCanOwn::isOne($owner, $this->knowledge->of($entity)))) {
            return Refusal::because(['unknown_owner'], 'strategy_look');
        }

        $this->lists->changeItem($one, $said, $request->user());

        return $this->show($request, $entity, $item);
    }

    public function turn(TurnWatchedRequest $request, LegalEntity $entity, int $item): JsonResponse
    {
        $one = $this->one($entity, $item);

        if ($one === null) {
            return Refusal::notFound('strategy_look');
        }

        $problems = $this->lists->turnItem($one, $this->knowledge->of($entity), $request->validated('state'), $request->validated('until'), $request->validated('because'), $request->user());

        return $problems === [] ? $this->show($request, $entity, $item) : Refusal::because($problems, 'strategy_look');
    }

    /** Look now and do not wait for its turn. A worker does it, and the row says when it was looked at. */
    public function look(Request $request, LegalEntity $entity, int $item): JsonResponse
    {
        $one = $this->one($entity, $item);

        if ($one === null) {
            return Refusal::notFound('strategy_look');
        }

        if ($one->watchlist->state !== StrategyWatchlist::WATCHED || in_array($one->state, [StrategyWatchItem::PAUSED, StrategyWatchItem::STOPPED], true)) {
            return Refusal::because(['list_is_not_followed'], 'strategy_look', 409);
        }

        $this->lists->askedToLook($one, $request->user());
        LookAgain::dispatch((int) $entity->id, $item, (int) $request->user()->id);

        return response()->json(['data' => LookView::item($one, $request->user())], 202);
    }

    public function changes(Request $request, LegalEntity $entity): JsonResponse
    {
        $said = $request->validate([
            ...ListQuery::rules(self::SORTABLE), 'kind' => ['nullable', Rule::in(StrategyWatchChange::KINDS)], 'weight' => ['nullable', Rule::in(StrategyWatchChange::WEIGHTS)], 'watched' => ['nullable', Rule::in(StrategyWatchItem::KINDS)],
            'watchlist_id' => ['nullable', 'integer', 'min:1'], 'item_id' => ['nullable', 'integer', 'min:1'], 'days' => ['nullable', 'integer', 'min:1', 'max:365'],
        ]);
        $found = ListQuery::apply(StrategyWatchChange::query()->where('legal_entity_id', $entity->id)->with('item')
            // One thing is asked about to read its whole history, so it is cut to some days only where they are named.
            ->when($said['days'] ?? (isset($said['item_id']) ? null : 30), static fn (Builder $any, int|string $days): Builder => $any->where('observed_at', '>=', CarbonImmutable::now()->subDays((int) $days)))
            ->when($said['kind'] ?? null, static fn (Builder $any, string $one): Builder => $any->where('kind', $one))
            ->when($said['weight'] ?? null, static fn (Builder $any, string $one): Builder => $any->where('weight', $one))
            ->when($said['item_id'] ?? null, static fn (Builder $any, int $one): Builder => $any->where('strategy_watch_item_id', $one))
            ->when($said['watched'] ?? null, static fn (Builder $any, string $one): Builder => $any->whereHas('item', static fn (Builder $its): Builder => $its->where('kind', $one)))
            ->when($said['watchlist_id'] ?? null, static fn (Builder $any, int $one): Builder => $any->whereHas('item', static fn (Builder $its): Builder => $its->where('strategy_watchlist_id', $one))), $request, self::SORTABLE, 'observed_at');

        return response()->json([
            'data' => array_map(static fn (StrategyWatchChange $one): array => LookView::change($one, $one->item?->address), $found->items()),
            'meta' => [...ListQuery::meta($found, $request, self::SORTABLE, 'observed_at'), 'kinds' => LookView::all('change_kinds', StrategyWatchChange::KINDS), 'weights' => LookView::all('weights', StrategyWatchChange::WEIGHTS)],
        ]);
    }

    public function change(Request $request, LegalEntity $entity, int $change, EvidenceDesk $evidence): JsonResponse
    {
        $one = StrategyWatchChange::query()->where('legal_entity_id', $entity->id)->with('item')->find($change);

        if ($one === null) {
            return Refusal::notFound('strategy_look');
        }

        return response()->json(['data' => [
            ...LookView::change($one, $one->item?->address),
            'evidence' => EvidenceAnswer::of($evidence->of($one, $request->user()), $one->research_page_version_id === null ? [] : WhatWasRead::addresses([(int) $one->research_page_version_id])),
        ]]);
    }

    /** Everything that is followed and how it stands: what is seen on time, what is late, who says no, and what it takes. */
    public function coverage(Request $request, LegalEntity $entity): JsonResponse
    {
        $items = StrategyWatchItem::query()->where('legal_entity_id', $entity->id)->where('state', '!=', StrategyWatchItem::STOPPED)->with(['watchlist', 'owner', 'party'])->orderBy('id')->get()
            ->filter(static fn (StrategyWatchItem $one): bool => $one->watchlist->state !== StrategyWatchlist::STOPPED)->values();
        $now = CarbonImmutable::now();
        $stands = $items->countBy(static fn (StrategyWatchItem $one): string => HowItStands::of($one, $one->watchlist, $now));
        $paid = [];

        foreach ($items as $one) {
            foreach ($one->cost['paid'] ?? [] as $currency => $amount) {
                $paid[$currency] = (string) BigDecimal::of($paid[$currency] ?? '0')->plus($amount);
            }
        }

        $order = array_flip([HowItStands::CANNOT, HowItStands::STALE, HowItStands::HELD, HowItStands::NOT_SEEN_YET, HowItStands::FRESH, HowItStands::PAUSED, HowItStands::SNOOZED, HowItStands::SUGGESTED, HowItStands::STOPPED]);

        return response()->json(['data' => [
            'stands' => array_map(static fn (string $one): array => [...(array) LookView::said('stands', $one), 'count' => (int) ($stands[$one] ?? 0)], array_values(array_diff(HowItStands::ALL, [HowItStands::STOPPED]))),
            'cost' => [
                'pages' => $items->sum(static fn (StrategyWatchItem $one): int => (int) ($one->cost['pages'] ?? 0)), 'searches' => $items->sum(static fn (StrategyWatchItem $one): int => (int) ($one->cost['searches'] ?? 0)),
                'renders' => $items->sum(static fn (StrategyWatchItem $one): int => (int) ($one->cost['renders'] ?? 0)), 'paid' => (object) $paid,
                'pages_expected' => $items->where('state', StrategyWatchItem::WATCHED)->sum(HowItStands::pagesAMonth(...)),
            ],
            'items' => $items->sortBy(static fn (StrategyWatchItem $one): int => $order[HowItStands::of($one, $one->watchlist, $now)])->map(static fn (StrategyWatchItem $any): array => LookView::item($any, $request->user()))->values()->all(),
        ]]);
    }

    private function one(LegalEntity $entity, int $item): ?StrategyWatchItem
    {
        return StrategyWatchItem::query()->where('legal_entity_id', $entity->id)->with(['watchlist', 'owner', 'party'])->find($item);
    }
}
