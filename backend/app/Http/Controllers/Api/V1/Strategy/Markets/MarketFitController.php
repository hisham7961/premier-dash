<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Markets;

use App\Domain\Strategy\Markets\MarketComparison;
use App\Domain\Strategy\Markets\MarketFacts;
use App\Domain\Strategy\Markets\MarketTopic;
use App\Domain\Strategy\Markets\OfferAtHand;
use App\Domain\Strategy\Markets\OfferFit;
use App\Domain\Strategy\Markets\StockAtHand;
use App\Domain\Strategy\Profile\Purpose;
use App\Domain\Strategy\Said;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Markets\AskMarketsRequest;
use App\Http\Requests\Strategy\Markets\TryMarginsRequest;
use App\Http\Resources\Strategy\MarketAnswer;
use App\Http\Support\MarketDesk;
use App\Http\Support\Refusal;
use App\Models\LegalEntity;
use App\Models\StrategyMarket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Markets beside each other, and what the company sells tried at one of them. */
final class MarketFitController extends Controller
{
    public function __construct(private readonly MarketDesk $desk, private readonly OfferFit $fit, private readonly MarketAnswer $answer) {}

    public function compare(AskMarketsRequest $request, LegalEntity $entity, MarketComparison $comparison): JsonResponse
    {
        $who = $this->desk->knows($entity, $request);
        $by = $request->validated();
        // The offer is what they are compared for here, and not what they are narrowed by.
        $all = $this->desk->narrowed($who, array_diff_key($by, ['offer' => true]))->reject(static fn (StrategyMarket $one): bool => $one->state !== StrategyMarket::FOLLOWED && $one->state !== StrategyMarket::SUGGESTED && ! isset($by['state']) && ! isset($by['markets']))->values();
        $markets = $all->take(MarketComparison::MOST);
        $read = new \ArrayObject;
        $told = $comparison->of($who, $markets, $markets->mapWithKeys(fn (StrategyMarket $one): array => [(int) $one->id => $this->desk->lawOf($who, $one, read: $read)->whole])->all(), $by['offer'] ?? null);

        return response()->json(['data' => [
            'currency' => $told['currency'], 'on' => $told['on'], 'offer_key' => $told['offer_key'], 'order' => $told['order'],
            'markets' => array_map(fn (array $one): array => [
                'market' => $this->answer->market($one['market'], $who, MarketDesk::reader($request)), 'score' => $one['score'], 'law' => $one['law'], 'has_to_hold' => $one['has_to_hold'],
                'sure' => $one['sure'], 'assumed_parts' => $one['assumed_parts'],
                'raw' => array_map(static fn (array $raw): array => [
                    'measure' => MarketAnswer::coded('measures', $raw['measure']), 'year' => $raw['year'], 'facts' => array_map(MarketAnswer::fact(...), $raw['facts']), 'in_one_currency' => $raw['in_one_currency'], 'sources_disagree' => $raw['disagree'], 'is_a_guess' => $raw['is_a_guess'], 'why_not' => $raw['why_not'],
                ], $one['raw']),
            ], $told['markets']),
        ], 'meta' => ['total' => $all->count(), 'shown' => $markets->count(), 'most' => MarketComparison::MOST, 'readiness' => $who->isReadyFor(Purpose::MARKET)]]);
    }

    public function offers(Request $request, LegalEntity $entity, int $market): JsonResponse
    {
        $found = $this->desk->market($market);
        $who = $this->desk->knows($entity, $request);
        $facts = static fn (array $all): array => array_map(MarketAnswer::fact(...), $all);

        return response()->json([
            'data' => array_map(static fn (array $one): array => [...$one, 'asked_for' => $facts($one['asked_for']), 'problems' => $facts($one['problems']), 'ours' => $one['ours'] === null ? null : [
                ...$one['ours'], 'stands' => $one['ours']['stands'] === null ? null : MarketAnswer::coded('stands', $one['ours']['stands']),
            ]], $this->fit->of($who, $found)),
            'meta' => ['readiness' => $who->isReadyFor(Purpose::MARKET), 'capacity' => ($capacity = $this->fit->capacity($who)), 'capacity_is_open' => $capacity === [] ? Said::of('strategy_markets.open.no_capacity_said') : null],
        ]);
    }

    /** What the warehouse holds of the offers chosen. The rights on the figures are asked where they are read. */
    public function stock(Request $request, LegalEntity $entity, int $market, StockAtHand $stock): JsonResponse
    {
        $this->desk->market($market);
        $who = $this->desk->knows($entity, $request);
        $asked = $request->validate(['offers' => ['required', 'array', 'min:1', 'max:'.StockAtHand::MOST], 'offers.*' => ['string', 'max:200', 'distinct']])['offers'];
        $chosen = array_intersect_key(OfferAtHand::of($who), array_flip($asked));

        return count($chosen) < count($asked) ? Refusal::because(['offer_not_found'], 'strategy_markets') : response()->json(['data' => $stock->of($who, array_values($chosen))]);
    }

    public function margins(TryMarginsRequest $request, LegalEntity $entity, int $market, MarketFacts $facts): JsonResponse
    {
        $found = $this->desk->market($market);
        $who = $this->desk->knows($entity, $request);
        $says = $request->validated();
        $offer = OfferAtHand::of($who)[$says['offer_key']] ?? null;

        if ($offer === null) {
            return Refusal::because(['offer_not_found'], 'strategy_markets');
        }

        $band = $this->fit->band($who, $found, $offer, $facts->current()->where('strategy_market_id', $market)->where('topic', MarketTopic::PRICES)->get());
        $prices = isset($says['prices']) && $says['prices'] !== []
            ? array_map(static fn (string $one): array => ['name' => $one, 'amount' => $one], $says['prices'])
            : ($band === null ? [] : array_map(static fn (string $one): array => ['name' => $one, 'amount' => $band[$one]], ['low', 'middle', 'high']));

        if ($prices === []) {
            return Refusal::because(['no_price_to_try'], 'strategy_markets');
        }

        return response()->json(['data' => [
            'offer' => $offer->told(), 'seen' => $band, 'tried' => $this->fit->margins($who, $prices, $says['prices'] ?? [] ? $says['currency'] : $band['currency'], $says['costs']),
            'rests_on' => array_count_values(array_column($says['costs'], 'basis')),
        ]]);
    }
}
