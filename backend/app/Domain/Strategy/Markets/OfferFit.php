<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Markets;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\Feasibility\ProjectEngine;
use App\Domain\Intelligence\Feasibility\ProjectPlan;
use App\Domain\Money\Money;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Said;
use App\Models\StrategyMarket;
use App\Models\StrategyMarketFact;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;

/** What the company sells, tried at one market: what is asked for there, at which prices, over which channels. */
final readonly class OfferFit
{
    /** Prices of so many days ago still say what is asked now. */
    private const PRICE_DAYS = 365;

    /** Offers a customer pays for again and again, which take a price, a language and a way to pay of the place. */
    private const PAID_BY_PERIOD = ['plan', 'app'];

    /** What the profile says about how much more the company could do. */
    private const CAPACITY = ['stock', 'capacity', 'lead_time', 'logistics', 'manufacturing'];

    public function __construct(private MarketFacts $facts, private InOneCurrency $money, private EntityClock $clock, private PlaceBook $places, private ProjectEngine $engine) {}

    /** @return list<array<string, mixed>> one for each offer, the ones somebody asks for first */
    public function of(Knowledge $who, StrategyMarket $market): array
    {
        $facts = $this->facts->current()->with('enteredBy')->where('strategy_market_id', $market->id)->whereIn('topic', [MarketTopic::DEMAND, MarketTopic::PROBLEMS, MarketTopic::PRICES, MarketTopic::CHANNELS])->orderByDesc('seen_on')->orderByDesc('id')->get();
        $channels = $this->channels($who, $facts->where('topic', MarketTopic::CHANNELS));
        $told = [];

        foreach (OfferAtHand::of($who) as $offer) {
            $ofIt = $facts->filter(static fn (StrategyMarketFact $one): bool => $one->offer_key === $offer->key || SameThing::isOneOf($offer->names(), $one->names));
            $asked = $ofIt->where('topic', MarketTopic::DEMAND)->values();
            $band = $this->band($who, $market, $offer, $facts->where('topic', MarketTopic::PRICES));
            $told[] = [
                'offer' => $offer->told(), 'asked_for' => $asked->all(), 'problems' => $ofIt->where('topic', MarketTopic::PROBLEMS)->values()->all(), 'prices' => $band,
                'ours' => $this->ours($who, $market, $offer, $band), 'channels' => $channels,
                'open' => array_values(array_filter([
                    $asked->isEmpty() ? Said::of('strategy_markets.open.nobody_asks_yet') : null, $band === null ? Said::of('strategy_markets.open.no_price_seen') : null,
                    $offer->askedIn($market->country) === null ? Said::of('strategy_markets.open.no_price_of_ours') : null, $channels['theirs'] === [] ? Said::of('strategy_markets.open.no_channel_seen') : null,
                    in_array($offer->kind, self::PAID_BY_PERIOD, true) && $market->country !== null && ($offer->askedIn($market->country)['country'] ?? null) !== $market->country ? Said::of('strategy_markets.open.no_plan_for_the_place') : null,
                ])),
            ];
        }

        usort($told, static fn (array $one, array $other): int => count($other['asked_for']) <=> count($one['asked_for']));

        return $told;
    }

    /**
     * How much the company could take on, as its profile says it. Nobody works it out here: a limit nobody wrote down
     * is a limit nobody knows.
     *
     * @return list<Statement>
     */
    public function capacity(Knowledge $who): array
    {
        return array_values(array_filter($who->limits(), static fn (Statement $one): bool => $one->saysSomething() && is_array($one->value) && in_array($one->value['kind'] ?? null, self::CAPACITY, true)));
    }

    /**
     * What is asked for one offer there, in one currency: the lowest, the middle and the highest of what was seen.
     * Only prices of the same goods in the same pack stand in it, and none that somebody supposes.
     *
     * @param  Collection<int, StrategyMarketFact>  $facts  the prices of the market, of whatever they are
     * @return array{low: string, middle: string, high: string, currency: string, seen: int, assumed: int, not_added: int, oldest_on: string}|null
     */
    public function band(Knowledge $who, StrategyMarket $market, OfferAtHand $offer, Collection $facts): ?array
    {
        $today = $this->clock->today($who->company);
        $facts = $facts->filter(static fn (StrategyMarketFact $one): bool => $one->unit === MarketTopic::MONEY && $one->seen_on->gte($today->subDays(self::PRICE_DAYS)) && self::isPriceOf($one, $offer));
        [$assumed, $facts] = $facts->partition(static fn (StrategyMarketFact $one): bool => MarketFacts::isAGuess($one, $today->format('Y')));
        // The currency of the place, or the only one that was seen.
        $currency = ($market->country === null ? null : $this->places->currency($market->country)) ?? ($facts->pluck('currency')->unique()->count() === 1 ? $facts->first()->currency : $this->money->of($who));
        $prices = [];
        $left = 0;

        foreach ($facts as $one) {
            foreach (array_filter([$one->value, $one->value_to]) as $amount) {
                $put = $one->currency === $currency ? MarketFacts::plain($amount) : $this->money->put($who, (string) $amount, (string) $one->currency, $currency, $today)['amount'] ?? null;
                $put === null ? $left++ : $prices[] = BigDecimal::of($put);
            }
        }

        if ($prices === []) {
            return null;
        }

        usort($prices, static fn (BigDecimal $one, BigDecimal $other): int => $one->compareTo($other));
        $half = intdiv(count($prices), 2);
        $middle = count($prices) % 2 === 1 ? $prices[$half] : $prices[$half - 1]->plus($prices[$half])->dividedBy(2, 6, RoundingMode::HalfUp);
        $say = static fn (BigDecimal $one): string => (string) MarketFacts::plain((string) $one);

        return [
            'low' => $say($prices[0]), 'middle' => $say($middle), 'high' => $say($prices[count($prices) - 1]), 'currency' => (string) $currency,
            'seen' => count($prices), 'assumed' => $assumed->count(), 'not_added' => $left, 'oldest_on' => $facts->min('seen_on')->toDateString(),
        ];
    }

    /** Of the offer itself, or of goods by the same whole name. The category it belongs to says nothing of a price. */
    private static function isPriceOf(StrategyMarketFact $fact, OfferAtHand $offer): bool
    {
        $ours = array_filter([$offer->name, $offer->nameAr]);

        return $fact->offer_key === $offer->key
            ? $fact->names === [] || array_any($fact->names, static fn (string $name): bool => array_all($ours, static fn (string $our): bool => ! SameThing::areOtherPacks($name, $our)))
            : $fact->offer_key === null && array_any($fact->names, static fn (string $name): bool => array_any($ours, static fn (string $our): bool => SameThing::isOnePiece($name, $our)));
    }

    /**
     * What would be left of each price after what one piece, one month or one job costs. The feasibility engine works
     * it out, as it does for every plan; nothing here multiplies by itself.
     *
     * @param  list<array{name: string, amount: string}>  $prices
     * @param  list<array<string, mixed>>  $costs  name, amount, currency, basis, source
     * @return list<array{name: string, price: string, currency: string, left: Metric, left_percent: Metric, covers_the_cost: bool|null}>
     */
    public function margins(Knowledge $who, array $prices, string $currency, array $costs): array
    {
        $month = $this->clock->today($who->company)->startOfMonth()->toDateString();
        $company = $this->money->companyOf($who);
        $told = [];

        foreach ($prices as $price) {
            $case = $this->engine->work(ProjectPlan::of(['currency' => $currency, 'starts_on' => $month, 'months' => 1, 'rates_on' => $this->clock->today($who->company)->toDateString(), 'lines' => [
                ['key' => 'price', 'name' => $price['name'], 'kind' => 'revenue', 'currency' => $currency, 'basis' => 'assumed', 'amounts' => [$price['amount']]],
                ...array_map(static fn (array $one, int $at): array => array_filter([
                    'key' => 'cost_'.$at, 'name' => $one['name'], 'kind' => 'variable_cost', 'currency' => $one['currency'], 'basis' => $one['basis'], 'source' => $one['source'] ?? null, 'amounts' => [$one['amount']],
                ], static fn (mixed $of): bool => $of !== null), $costs, array_keys($costs)),
            ]]), $company)->base();
            $left = $case->contribution->value;
            $told[] = [
                'name' => $price['name'], 'price' => $price['amount'], 'currency' => $currency, 'left' => $case->contribution, 'left_percent' => $case->contributionMargin,
                'covers_the_cost' => $left instanceof Money ? $left->amount->isPositive() : null,
            ];
        }

        return $told;
    }

    /**
     * @param  array<string, mixed>|null  $band
     * @return array<string, mixed>|null
     */
    private function ours(Knowledge $who, StrategyMarket $market, OfferAtHand $offer, ?array $band): ?array
    {
        $ours = $offer->askedIn($market->country);

        if ($ours === null) {
            return null;
        }

        $there = $band === null ? null : ($ours['currency'] === $band['currency'] ? $ours['amount'] : $this->money->put($who, $ours['amount'], $ours['currency'], $band['currency'], $this->clock->today($who->company))['amount'] ?? null);

        return [...$ours, 'there' => $there, 'stands' => $there === null ? null : match (true) {
            BigDecimal::of($there)->isLessThan($band['low']) => 'below',
            BigDecimal::of($there)->isGreaterThan($band['high']) => 'above',
            default => 'within',
        }];
    }

    /**
     * @param  Collection<int, StrategyMarketFact>  $facts
     * @return array{theirs: list<string>, both: list<string>, not_ours: list<string>, ours: list<string>}
     */
    private function channels(Knowledge $who, Collection $facts): array
    {
        $ours = array_values(array_filter(array_map(static fn (Statement $one): ?string => $one->name('en') ?? $one->name('ar'), $who->channels())));
        $theirs = $facts->flatMap(static fn (StrategyMarketFact $one): array => $one->names)->unique()->values()->all();
        $both = array_values(array_filter($theirs, static fn (string $one): bool => SameThing::isOneOf([$one], $ours)));

        return ['theirs' => $theirs, 'both' => $both, 'not_ours' => array_values(array_diff($theirs, $both)), 'ours' => $ours];
    }
}
