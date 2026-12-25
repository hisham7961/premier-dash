<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Rivals;

use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Profile\Purpose;
use App\Domain\Strategy\Rivals\Comparison;
use App\Domain\Strategy\Rivals\ItemMatches;
use App\Domain\Strategy\Rivals\OurOffer;
use App\Domain\Strategy\Rivals\OurOffers;
use App\Domain\Strategy\Rivals\RivalBook;
use App\Domain\Strategy\Said;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Rivals\CompareRequest;
use App\Http\Requests\Strategy\Rivals\DecideMatchRequest;
use App\Http\Resources\Strategy\RivalAnswer;
use App\Http\Support\RivalDesk;
use App\Models\LegalEntity;
use App\Models\StrategyItemMatch;
use App\Models\StrategyParty;
use App\Models\StrategyRivalItem;
use App\Models\StrategyRivalPrice;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Our offers beside theirs: which belong together, what each side asks, and since when. */
final class RivalComparisonController extends Controller
{
    private const MOST_OFFERS = 25;

    private const MOST_RIVALS = 5;

    public function __construct(private readonly RivalDesk $desk, private readonly OurOffers $offers, private readonly Comparison $comparison, private readonly ItemMatches $matches) {}

    public function show(CompareRequest $request, LegalEntity $entity): JsonResponse
    {
        $who = $this->desk->knows($entity);
        $all = $this->mayRead($who, RivalDesk::reader($request));
        $parties = RivalBook::followed()->orderByRaw("case state when 'confirmed' then 0 else 1 end")->orderBy('name')->orderBy('id')->get();
        $chosen = $this->chosen($request, $all, $parties->modelKeys());
        $rivals = $this->rivals($request, $parties, $chosen);
        $rows = $this->comparison->of($who, $chosen, $rivals->modelKeys(), $request->validated('price', StrategyRivalPrice::LIST));

        return response()->json([
            'data' => [
                'rows' => array_map(RivalAnswer::row(...), $rows),
                'rivals' => $rivals->map(static fn (StrategyParty $one): array => ['id' => (int) $one->id, 'name' => $one->name, 'name_ar' => $one->name_ar, 'state' => $one->state])->values()->all(),
            ],
            'meta' => [
                'price' => $request->validated('price', StrategyRivalPrice::LIST), 'readiness' => $who->isReadyFor(Purpose::COMPARISON), 'as_of' => $this->desk->today($entity),
                'offers_to_choose' => array_values(array_map(static fn (OurOffer $one): array => ['key' => $one->key, 'name' => $one->name, 'name_ar' => $one->nameAr, 'kind' => $one->kind, 'has_a_price' => $one->price !== null], $all)),
                'rivals_to_choose' => $parties->map(static fn (StrategyParty $one): array => ['id' => (int) $one->id, 'name' => $one->name, 'name_ar' => $one->name_ar])->all(),
                'notes' => [Said::of('strategy_rivals.compare.realized_is_no_list_price'), Said::of('strategy_rivals.compare.rate_of_the_day')],
            ],
        ]);
    }

    /** One offer of ours and what the chosen competitors asked for theirs over time: one line for each, as each was recorded. */
    public function series(CompareRequest $request, LegalEntity $entity): JsonResponse
    {
        $who = $this->desk->knows($entity);
        $key = $request->validated('offers.0');
        $offer = $this->mayRead($who, RivalDesk::reader($request))[$key ?? ''] ?? throw (new ModelNotFoundException)->setModel(OurOffer::class);
        $rivals = $this->rivals($request, RivalBook::followed()->orderBy('name')->orderBy('id')->get(), [$offer]);
        $row = $this->comparison->of($who, [$offer], $rivals->modelKeys(), $request->validated('price', StrategyRivalPrice::LIST), withRealized: false)[0];
        $since = now()->subMonths((int) $request->validated('months', 12))->toDateString();
        $overTime = $this->comparison->overTime($row, $since, $this->offers->money($who)[1]);
        $lines = [];

        foreach ($row['cells'] as $at => $cell) {
            $item = $cell['item'] ?? null;
            $lines[] = [
                'rival_id' => $cell['party_id'], 'item' => $item instanceof StrategyRivalItem ? ['id' => (int) $item->id, 'name' => $item->name] : null, 'why' => $item === null ? $cell['why'] : [],
                // Each point on the basis both share, where they share one, and as it stood on the page in any case.
                'points' => array_map(static fn (array $point): array => ['price' => RivalAnswer::price($point['price']), 'on_basis' => $point['on_basis']], $overTime['lines'][$at]),
                'basis' => RivalAnswer::pair($cell['pair'] ?? null)['basis'] ?? null,
            ];
        }

        return response()->json(['data' => ['offer' => RivalAnswer::offer($offer), 'ours_on_basis' => $overTime['ours'], 'lines' => $lines, 'since' => $since]]);
    }

    public function matches(Request $request, LegalEntity $entity): JsonResponse
    {
        $asked = $request->validate([
            'state' => ['sometimes', Rule::in([StrategyItemMatch::SUGGESTED, StrategyItemMatch::CONFIRMED, StrategyItemMatch::REFUSED])], 'verdict' => ['sometimes', Rule::in([StrategyItemMatch::EXACT, StrategyItemMatch::SUBSTITUTE, StrategyItemMatch::REFUSED])],
            'rival' => ['sometimes', 'integer', 'min:1'], 'offer' => ['sometimes', 'string', 'max:200'],
        ]);
        [$told, $withheld] = $this->matches->toldTo(RivalDesk::reader($request), $this->desk->knows($entity));
        $page = StrategyItemMatch::query()->with(['item.party', 'decidedBy', 'thoseThatWent.decidedBy'])->whereNotIn('offer_key', $withheld)->whereHas('item.party', static fn (Builder $party): Builder => $party->whereIn('state', [StrategyParty::SUGGESTED, StrategyParty::CONFIRMED]))
            ->when(isset($asked['state']), static fn (Builder $some): Builder => $some->where('state', $asked['state']))
            ->when(isset($asked['verdict']), static fn (Builder $some): Builder => $some->where('verdict', $asked['verdict']))
            ->when(isset($asked['offer']), static fn (Builder $some): Builder => $some->where('offer_key', $asked['offer']))
            ->when(isset($asked['rival']), static fn (Builder $some): Builder => $some->whereHas('item', static fn (Builder $item): Builder => $item->where('strategy_party_id', StrategyParty::whichCountsFor((int) $asked['rival']))))
            ->orderByRaw("case state when 'suggested' then 0 else 1 end, case verdict when 'exact' then 0 when 'substitute' then 1 else 2 end")->orderBy('offer_name')->orderBy('id')->paginate(RivalDesk::size($request, 50));

        return response()->json(['data' => array_map(static fn (StrategyItemMatch $one): array => RivalAnswer::match($one, $told[$one->offer_key] ?? null), $page->items()), 'meta' => RivalDesk::pages($page)]);
    }

    /** What a person says of an offer of ours and an item of theirs, whether it was suggested or not. */
    public function decide(DecideMatchRequest $request, LegalEntity $entity): JsonResponse
    {
        $by = RivalDesk::reader($request);
        $who = $this->desk->knows($entity);
        $offer = $this->mayRead($who, $by)[$request->validated('offer')] ?? throw (new ModelNotFoundException)->setModel(OurOffer::class);
        $item = StrategyRivalItem::query()->whereHas('party')->findOrFail(StrategyRivalItem::whichCountsFor((int) $request->validated('item')));
        $match = $this->matches->decide($who, $offer, $item, $request->validated('verdict'), $request->validated('because'), $by);

        return response()->json(['data' => RivalAnswer::match($match->load(['item.party', 'decidedBy', 'thoseThatWent.decidedBy']), $offer)]);
    }

    /** @return array<string, OurOffer> */
    private function mayRead(Knowledge $who, User $reader): array
    {
        return array_filter($this->offers->of($who), fn (OurOffer $one): bool => $this->offers->mayRead($reader, $who, $one));
    }

    /**
     * Those that were asked for, or those that have something of a competitor beside them.
     *
     * @param  array<string, OurOffer>  $all
     * @param  list<int>  $partyIds
     * @return list<OurOffer>
     */
    private function chosen(CompareRequest $request, array $all, array $partyIds): array
    {
        $keys = $request->validated('offers');

        if ($keys !== null) {
            if (array_diff($keys, array_keys($all)) !== []) {
                throw (new ModelNotFoundException)->setModel(OurOffer::class);
            }

            return array_map(static fn (string $key): OurOffer => $all[$key], $keys);
        }

        $beside = $this->somethingBeside($partyIds)->distinct()->pluck('offer_key')->flip();
        $some = array_filter($all, static fn (OurOffer $one): bool => isset($beside[$one->key]) && ($request->validated('kind') === null || $one->kind === $request->validated('kind')));

        return array_slice(array_values($some), 0, self::MOST_OFFERS);
    }

    /**
     * Those that were asked for, or the first of those that have something beside these offers of ours.
     *
     * @param  Collection<int, StrategyParty>  $parties
     * @param  list<OurOffer>  $offers
     * @return Collection<int, StrategyParty>
     */
    private function rivals(CompareRequest $request, Collection $parties, array $offers): Collection
    {
        $ids = array_values(array_unique(array_map(static fn (mixed $one): int => StrategyParty::whichCountsFor((int) $one), $request->validated('rivals', []))));

        if ($ids === []) {
            $beside = $this->somethingBeside($parties->modelKeys())->whereIn('offer_key', array_map(static fn (OurOffer $one): string => $one->key, $offers))
                ->with('item')->get()->map(static fn (StrategyItemMatch $one): int => (int) $one->item->strategy_party_id)->flip();

            // The others follow in the order they were in.
            return $parties->sortByDesc(static fn (StrategyParty $one): bool => $beside->has((int) $one->id))->take(self::MOST_RIVALS)->values();
        }

        if (array_diff($ids, $parties->modelKeys()) !== []) {
            throw (new ModelNotFoundException)->setModel(StrategyParty::class);
        }

        return $parties->sortBy(static fn (StrategyParty $one): int => (int) array_search($one->id, $ids, true))->only($ids)->values();
    }

    /**
     * What of these competitors stands beside an offer of ours, unless somebody said that it does not belong there.
     *
     * @param  list<int>  $partyIds
     * @return Builder<StrategyItemMatch>
     */
    private function somethingBeside(array $partyIds): Builder
    {
        return StrategyItemMatch::query()->where('verdict', '!=', StrategyItemMatch::REFUSED)
            ->whereHas('item', static fn (Builder $item): Builder => $item->whereIn('strategy_party_id', $partyIds)->whereNull('gone_since'));
    }
}
