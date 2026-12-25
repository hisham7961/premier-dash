<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Rivals;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Comparable\ComparablePrices;
use App\Domain\Intelligence\Comparable\Measure;
use App\Domain\Intelligence\Comparable\PricePair;
use App\Domain\Intelligence\Comparable\StatedPrice;
use App\Domain\Money\Money;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\StrategyItemMatch;
use App\Models\StrategyRivalItem;
use App\Models\StrategyRivalPrice;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * Our offers beside those of competitors, on one basis or with the reason why there is none.
 *
 * List price is laid beside list price. What they ask for a time stands beside it, and what our customers
 * really paid stands apart from both.
 */
final readonly class Comparison
{
    /** Over how many days our realized price is worked out. */
    public const REALIZED_DAYS = 90;

    /** Fewer of them have no middle that says where we stand. */
    private const LEAST_FOR_A_PLACE = 3;

    public function __construct(private OurOffers $offers, private ComparablePrices $prices, private EntityClock $clock) {}

    /**
     * @param  list<OurOffer>  $offers
     * @param  list<int>  $partyIds
     * @param  'list'|'offer'  $priceKind  which of their prices is laid beside ours
     * @return list<array<string, mixed>> one row for each of our offers, in their order
     */
    public function of(Knowledge $who, array $offers, array $partyIds, string $priceKind = StrategyRivalPrice::LIST, bool $withRealized = true): array
    {
        [$currency, $companyId] = $this->offers->money($who);
        $today = $this->clock->today($who->company)->toDateString();
        $matches = $this->matches(array_map(static fn (OurOffer $one): string => $one->key, $offers), $partyIds);
        $looks = self::looks($matches->pluck('strategy_rival_item_id')->unique()->values()->all());
        $days = DateRange::of(CarbonImmutable::parse($today)->subDays(self::REALIZED_DAYS - 1), CarbonImmutable::parse($today));
        $rows = [];

        foreach ($offers as $offer) {
            $best = array_map(static fn (int $partyId): ?StrategyItemMatch => self::best($matches->where('offer_key', $offer->key)->filter(static fn (StrategyItemMatch $one): bool => (int) $one->item->strategy_party_id === $partyId)), $partyIds);
            $laidIn = fn (?string $in): array => array_map(fn (int $partyId, ?StrategyItemMatch $match): array => ['party_id' => $partyId] + ($match === null
                ? ['state' => 'nothing_like_it', 'why' => [Said::of('strategy_rivals.compare.nothing_like_it')]]
                : $this->judged($offer, $match, self::chosen($looks[(int) $match->strategy_rival_item_id] ?? [], $today, $offer->price?->place), $priceKind, $in, $companyId, $today)), $partyIds, $best);
            $cells = $laidIn($currency);

            // Where a rate is known for some of the days only, the row stands in the currency ours is stated in:
            // prices asked for in one currency are not split by the day they were seen on.
            if (count(array_unique(array_map(static fn (array $cell): ?string => $cell['pair']?->theirs?->currency, self::thatCompare($cells)))) > 1) {
                $cells = array_map(static fn (array $here, array $there): array => ($there['pair'] ?? null) === null ? $here : $there, $cells, $laidIn($offer->price->amount->currency));
            }

            $told = $this->amongThem($cells);
            $rows[] = [
                'offer' => $offer, 'currency' => $told['currency'] ?? $currency, 'price' => $offer->price,
                'why_no_price' => $offer->price === null ? Said::of('strategy_rivals.compare.no_price_of_ours') : null,
                'realized' => $withRealized ? $this->offers->realized($who, $offer, $days) : [], 'realized_days' => $days,
                'cells' => $told['cells'], 'among' => $told['among'],
            ];
        }

        return $rows;
    }

    /**
     * What theirs came to over time on the basis both share, each on the day it was seen, and what ours comes to
     * beside them. These are lines, and no comparison with a price of ours of another day. They have one currency:
     * the one the row stands in, or the one ours is stated in where more of the readings lie on the lines so.
     *
     * @param  array<string, mixed>  $row  one of {@see of}
     * @return array{ours: ?Money, lines: list<list<array{price: StrategyRivalPrice, on_basis: ?Money}>>} one line for each cell
     */
    public function overTime(array $row, string $since, ?int $companyId): array
    {
        $offer = $row['offer'];
        $seen = array_map(static fn (array $cell): array => isset($cell['item']) ? StrategyRivalPrice::query()->where('strategy_rival_item_id', $cell['item']->id)->where('seen_on', '>=', $since)->orderBy('seen_on')->orderBy('id')->limit(2000)->get()->all() : [], $row['cells']);
        $told = ['count' => -1, 'currency' => null, 'pairs' => array_map(static fn (array $prices): array => array_map(static fn (): ?PricePair => null, $prices), $seen)];

        foreach (array_unique(array_filter([$row['currency'], $offer->price?->amount->currency])) as $currency) {
            $pairs = array_map(fn (array $cell, array $prices): array => array_map(fn (StrategyRivalPrice $price): ?PricePair => $this->onItsDay($offer, $cell['item'], $price, $cell['match']->verdict, $currency, $companyId), $prices), $row['cells'], $seen);
            $count = count(array_filter(array_merge(...$pairs)));
            $told = $count > $told['count'] ? ['count' => $count, 'currency' => $currency, 'pairs' => $pairs] : $told;
        }

        $beside = array_filter([...array_map(static fn (array $cell): ?PricePair => $cell['pair'] ?? null, $row['cells']), ...array_reverse(array_merge(...$told['pairs']))]);

        return [
            'ours' => array_find($beside, static fn (PricePair $one): bool => $one->ours?->currency === $told['currency'])?->ours,
            'lines' => array_map(static fn (array $prices, array $pairs): array => array_map(static fn (StrategyRivalPrice $price, ?PricePair $pair): array => ['price' => $price, 'on_basis' => $pair?->theirs], $prices, $pairs), $seen, $told['pairs']),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $cells
     * @return list<array<string, mixed>>
     */
    private static function thatCompare(array $cells): array
    {
        return array_values(array_filter($cells, static fn (array $cell): bool => ($cell['pair'] ?? null) instanceof PricePair));
    }

    /**
     * What the last look at each place and seller found, of every item.
     *
     * @param  list<int>  $itemIds
     * @return array<int, list<StrategyRivalPrice>>
     */
    public static function looks(array $itemIds): array
    {
        return StrategyRivalPrice::query()->whereIn('strategy_rival_item_id', $itemIds)->ofTheLastDay()->orderBy('id')->get()
            ->groupBy('strategy_rival_item_id')->map(static fn (Collection $of): array => $of->values()->all())->all();
    }

    /**
     * One price of each kind out of the last looks. One that holds in the place it is asked for goes before one
     * of anywhere else, and of several sellers on one day it is the lowest that nothing speaks against.
     *
     * @param  list<StrategyRivalPrice>  $looks
     * @return array<string, StrategyRivalPrice>
     */
    public static function chosen(array $looks, string $today, ?string $place = null): array
    {
        $rank = static fn (StrategyRivalPrice $one): array => [
            $place !== null && $one->place !== null && $one->place !== $place ? 1 : 0, $one->holdsOn($today) ? 0 : 1, $one->doubts === [] ? 0 : 1, $place !== null && $one->place === null ? 1 : 0, $one->daysSince($today),
        ];
        $found = [];

        foreach ($looks as $one) {
            $before = $found[$one->kind] ?? null;
            $goes = $before === null ? -1 : $rank($one) <=> $rank($before);

            if ($goes < 0 || ($goes === 0 && $one->currency === $before->currency && bccomp((string) $one->amount, (string) $before->amount, 6) < 0)) {
                $found[$one->kind] = $one;
            }
        }

        return $found;
    }

    /**
     * The last price of each kind of each item, wherever it was seen.
     *
     * @param  list<int>  $itemIds
     * @return array<int, array<string, StrategyRivalPrice>>
     */
    public static function latest(array $itemIds, string $today): array
    {
        return array_map(static fn (array $of): array => self::chosen($of, $today), self::looks($itemIds));
    }

    /** The two on the basis both share and in this one currency, as if ours had been stated on the day theirs was seen. */
    private function onItsDay(OurOffer $offer, StrategyRivalItem $item, StrategyRivalPrice $price, string $verdict, string $currency, ?int $companyId): ?PricePair
    {
        if ($offer->price === null) {
            return null;
        }

        $ours = $offer->price;
        $thatDay = new StatedPrice($ours->amount, $price->seen_on->toDateString(), $ours->measure, $ours->period, $ours->place, $ours->tax, $ours->shipping, $ours->shippingAmount, $ours->isSure);
        $pair = $this->prices->between($thatDay, self::stated($item, $price), $currency, $companyId, isTheSamePack: $verdict === StrategyItemMatch::EXACT && self::hasOurNumber($offer, $item));

        return $pair->compares() && $pair->theirs?->currency === $currency ? $pair : null;
    }

    public static function stated(StrategyRivalItem $item, StrategyRivalPrice $price): StatedPrice
    {
        return new StatedPrice(
            Money::of((string) $price->amount, $price->currency), $price->seen_on->toDateString(), Items::measureOf($item), $item->period, $price->place, $price->tax, $price->shipping,
            $price->shipping_amount === null ? null : Money::of((string) $price->shipping_amount, $price->currency), $price->doubts === [],
        );
    }

    /** @return PricePair|null null where they show no price of this kind */
    private function pair(OurOffer $offer, StrategyRivalItem $item, ?StrategyRivalPrice $price, string $verdict, ?string $currency, ?int $companyId): ?PricePair
    {
        if ($price === null || $offer->price === null || $currency === null) {
            return null;
        }

        return $this->prices->between($offer->price, self::stated($item, $price), $currency, $companyId, isTheSamePack: $verdict === StrategyItemMatch::EXACT && self::hasOurNumber($offer, $item));
    }

    /**
     * Whether the two compare today, and if not, why. Whoever lays a price of theirs beside one of ours asks
     * here, so that no page says of a pair what another refuses.
     *
     * @param  array<string, StrategyRivalPrice>  $prices  as {@see chosen} gives them for the place of our offer
     * @return array<string, mixed>
     */
    public function judged(OurOffer $offer, StrategyItemMatch $match, array $prices, string $priceKind, ?string $currency, ?int $companyId, string $today): array
    {
        $item = $match->item;
        $price = $prices[$priceKind] ?? null;
        $pair = $this->pair($offer, $item, $price, $match->verdict, $currency, $companyId);
        $why = $limits = [];

        if ($match->verdict === StrategyItemMatch::REFUSED) {
            $why[] = Said::of($match->state === StrategyItemMatch::REFUSED ? 'strategy_rivals.compare.a_person_refused' : 'strategy_rivals.compare.units_differ');
        }

        if ($price === null) {
            $why[] = Said::of($priceKind === StrategyRivalPrice::OFFER ? 'strategy_rivals.compare.no_offer_now' : (isset($prices[StrategyRivalPrice::FROM]) ? 'strategy_rivals.compare.only_a_range' : 'strategy_rivals.compare.no_price_of_theirs'));
        } elseif ($offer->price === null) {
            $why[] = Said::of('strategy_rivals.compare.no_price_of_ours');
        } elseif ($currency === null) {
            $why[] = Said::of('strategy_rivals.compare.no_money_settled');
        }

        // The scope of a service stands in no number and no name.
        if ($offer->kind === StrategyRivalItem::SERVICE && $match->state !== StrategyItemMatch::CONFIRMED) {
            $why[] = Said::of('strategy_rivals.compare.scope_not_looked_at');
        }

        // What a person said, they said of the two as they stood on that day.
        if (ItemMatches::isToBeLookedAtAgain($match, $offer)) {
            match (true) {
                $match->state === StrategyItemMatch::REFUSED => $limits[] = Said::of('strategy_rivals.compare.changed_since'),
                $offer->kind === StrategyRivalItem::SERVICE => $why[] = Said::of('strategy_rivals.compare.scope_changed_since'),
                OfferMatcher::judge($offer, $item) === null => $why[] = Said::of('strategy_rivals.compare.no_longer_alike'),
                default => $limits[] = Said::of('strategy_rivals.compare.changed_since'),
            };
        }

        $item->gone_since === null || $why[] = Said::of('strategy_rivals.compare.no_longer_shown', ['day' => WrittenDay::day($item->gone_since->toDateString())]);

        if ($price !== null) {
            foreach ($price->whyNotOn($today) as $one) {
                $why[] = Said::of('strategy_rivals.compare.'.$one, match ($one) {
                    'not_seen_lately' => ['days' => $price->daysSince($today)], 'not_yet' => ['day' => WrittenDay::day($price->valid_from->toDateString())], 'no_longer_holds' => ['day' => WrittenDay::day($price->valid_until->toDateString())],
                });
            }

            ! ($price->rate_age > 7) || $limits[] = Said::of('strategy_rivals.compare.old_rate', ['days' => $price->rate_age]);
            $price->seller === null || OfferMatcher::fold($price->seller) === OfferMatcher::fold($item->party->name) || $limits[] = Said::of('strategy_rivals.compare.sold_by', ['seller' => $price->seller]);
        }

        $match->state !== StrategyItemMatch::SUGGESTED || $limits[] = Said::of('strategy_rivals.compare.nobody_looked_at_the_match');
        $match->verdict !== StrategyItemMatch::SUBSTITUTE || $limits[] = Said::of('strategy_rivals.compare.a_substitute');
        $offer->limits === $item->limits || $offer->kind === StrategyRivalItem::PRODUCT || $limits[] = Said::of('strategy_rivals.compare.limits_differ');
        $why = [...$why, ...array_map(static fn (string $one): Said => Said::of('strategy_rivals.compare.'.$one), $pair->why ?? [])];
        $compares = $why === [] && $pair !== null;

        return [
            'state' => $compares ? 'compares' : 'refused', 'match' => $match, 'item' => $item, 'prices' => $prices,
            'pair' => $compares ? $pair : null, 'why' => $why,
            'limits' => [...$limits, ...array_map(static fn (string $one): Said => Said::of('strategy_rivals.compare.'.$one), $pair->limits ?? [])],
            'differences' => self::differences($offer, $item),
        ];
    }

    /**
     * Where we stand among those that compare, on the basis and in the currency that most of them share.
     *
     * @param  list<array<string, mixed>>  $cells
     * @return array{cells: list<array<string, mixed>>, among: array<string, mixed>, currency: ?string}
     */
    private function amongThem(array $cells): array
    {
        $byBasis = [];

        foreach ($cells as $at => $cell) {
            if (($cell['pair'] ?? null) instanceof PricePair) {
                $byBasis[$cell['pair']->basis.' '.$cell['pair']->theirs?->currency][$at] = $cell['pair']->theirs;
            }
        }

        uasort($byBasis, static fn (array $a, array $b): int => count($b) <=> count($a));
        $shared = array_first($byBasis) ?? [];
        $among = ComparablePrices::among($shared);

        foreach ($among['far_off'] as $at) {
            $cells[$at]['is_far_off'] = true;
            $cells[$at]['limits'][] = Said::of('strategy_rivals.compare.far_off');
        }

        $pair = $shared === [] ? null : $cells[array_key_first($shared)]['pair'];
        $isEnough = $among['counted'] >= self::LEAST_FOR_A_PLACE;

        return ['cells' => $cells, 'currency' => $pair?->theirs?->currency, 'among' => [
            'basis' => $pair?->basis, 'counted' => $among['counted'], 'middle' => $isEnough ? $among['middle'] : null, 'low' => $among['low'], 'high' => $among['high'],
            'percent' => $isEnough && $pair?->ours !== null ? ComparablePrices::percent($among['middle'], $pair->ours) : null,
            'why_none' => $isEnough ? null : Said::of('strategy_rivals.compare.too_few', ['count' => $among['counted'], 'least' => self::LEAST_FOR_A_PLACE]),
        ]];
    }

    /** What sets the two apart beside the price, as far as both sides say it. @return list<Said> */
    private static function differences(OurOffer $offer, StrategyRivalItem $item): array
    {
        $found = [];
        $there = Items::measureOf($item);

        if ($offer->measure !== null && $there !== null && $offer->measure->kind === $there->kind && ! $offer->measure->isAsMuchAs($there)) {
            $found[] = Said::of('strategy_rivals.difference.size', ['ours' => self::sized($offer->measure), 'theirs' => self::sized($there)]);
        }

        if ($offer->brand !== null && $item->brand !== null && OfferMatcher::fold($offer->brand) !== OfferMatcher::fold($item->brand)) {
            $found[] = Said::of('strategy_rivals.difference.brand', ['ours' => $offer->brand, 'theirs' => $item->brand]);
        }

        if ($offer->period !== null && $item->period !== null && $offer->period !== $item->period) {
            $found[] = Said::of('strategy_rivals.difference.period', ['ours' => Said::of('strategy_rivals.periods.'.$offer->period), 'theirs' => Said::of('strategy_rivals.periods.'.$item->period)]);
        }

        if ($offer->features !== [] && $item->features !== []) {
            $fold = static fn (array $all): array => array_combine(array_map(OfferMatcher::fold(...), $all), $all);
            [$here, $theirs] = [$fold($offer->features), $fold($item->features)];

            foreach (['only_ours' => array_diff_key($here, $theirs), 'only_theirs' => array_diff_key($theirs, $here)] as $which => $features) {
                $features === [] || $found[] = Said::of('strategy_rivals.difference.'.$which, ['features' => implode(', ', array_slice(array_values($features), 0, 8))]);
            }
        }

        return $found;
    }

    public static function sized(Measure $measure): Said
    {
        return Said::of('strategy_rivals.measures.'.$measure->kind.($measure->pack > 1 ? '_pack' : ''), ['amount' => $measure->amount, 'pack' => $measure->pack]);
    }

    private static function hasOurNumber(OurOffer $offer, StrategyRivalItem $item): bool
    {
        return isset($offer->identifiers['gtin'], $item->identifiers['gtin']) && OfferMatcher::number('gtin', $offer->identifiers['gtin']) === OfferMatcher::number('gtin', $item->identifiers['gtin']);
    }

    /**
     * What a person confirmed goes before what was worked out, the same article before a substitute.
     *
     * @param  Collection<int, StrategyItemMatch>  $matches
     */
    private static function best(Collection $matches): ?StrategyItemMatch
    {
        return $matches->sortBy(static fn (StrategyItemMatch $one): array => [
            array_search($one->verdict, [StrategyItemMatch::EXACT, StrategyItemMatch::SUBSTITUTE, StrategyItemMatch::REFUSED], true),
            $one->state === StrategyItemMatch::CONFIRMED ? 0 : 1, $one->item->gone_since === null ? 0 : 1,
            array_search($one->confidence['level'], Confidence::ALL, true), $one->id,
        ])->first();
    }

    /**
     * @param  list<string>  $keys
     * @param  list<int>  $partyIds
     * @return Collection<int, StrategyItemMatch>
     */
    private function matches(array $keys, array $partyIds): Collection
    {
        return StrategyItemMatch::query()->with('item.party')->whereIn('offer_key', $keys)
            ->whereHas('item', static fn ($item) => $item->whereIn('strategy_party_id', $partyIds))->orderBy('id')->get();
    }
}
