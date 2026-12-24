<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Markets;

use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Ports\ReadsTheLaw;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\Jurisdiction;
use App\Models\StrategyMarket;
use App\Models\StrategyMarketEntry;

/**
 * The law of a market, asked of the compliance center for every country it sells into.
 *
 * A market is clear only where each of its countries is. One that names no country is one nobody can look up. What is
 * known of a country does not stand for a part of it: a free zone has rules of its own, and the center is asked by
 * country.
 */
final readonly class LawOfMarkets
{
    public function __construct(private ReadsTheLaw $law, private MarketBook $book, private PlaceBook $places) {}

    /** @param  \ArrayObject<string, LegalStanding>|null  $read  what was read already within one answer over many markets */
    public function of(Knowledge $who, StrategyMarket $market, ?string $activity = null, ?\ArrayObject $read = null): MarketLaw
    {
        $read ??= new \ArrayObject;
        $in = [];

        foreach ($this->book->placesOf($market) as $country) {
            $in[$country] = $read[$country.'|'.$activity] ??= $this->law->standing($who->company, $country, $activity);
        }

        $area = $this->book->areaOf($market);

        return new MarketLaw($in, $this->whole($in, $area), $this->places, $area);
    }

    public function ofEntry(Knowledge $who, StrategyMarketEntry $entry, ?\ArrayObject $read = null): MarketLaw
    {
        return $this->of($who, $entry->market, $entry->newest->activity, $read);
    }

    /** @param  array<string, LegalStanding>  $in */
    private function whole(array $in, ?Jurisdiction $area): LegalStanding
    {
        $states = array_values(array_unique(array_map(static fn (LegalStanding $one): string => $one->state, $in)));

        return match (true) {
            $in === [] => new LegalStanding(LegalStanding::NOT_RESEARCHED, conditions: [Said::of('strategy_markets.law.no_country')]),
            count($in) === 1 => $area === null ? array_first($in) : $this->ofAPart(array_first($in), array_key_first($in), $area),
            // Closed or not open to this reader is the same for every country, and has nothing more to say.
            array_intersect($states, [LegalStanding::NOT_PERMITTED, LegalStanding::OFF]) !== [] => array_first($in),
            default => $this->together($in, match (true) {
                in_array(LegalStanding::BLOCKED, $states, true) => LegalStanding::BLOCKED,
                count($states) === 1 => $states[0],
                default => LegalStanding::PARTLY_KNOWN,
            }),
        };
    }

    /** What forbids it in the country forbids it in a part of it. That nothing does says nothing of the part. */
    private function ofAPart(LegalStanding $country, string $code, Jurisdiction $area): LegalStanding
    {
        if (! in_array($country->state, [LegalStanding::CLEAR, LegalStanding::PARTLY_KNOWN], true)) {
            return $country;
        }

        $open = Said::of('strategy_markets.law.of_the_country', ['country' => $this->places->name($code), 'area' => ['en' => $area->name, 'ar' => $area->name_ar ?? $area->name]]);

        return new LegalStanding(LegalStanding::PARTLY_KNOWN, $country->blockers, [$open, ...$country->conditions], $country->costs, $country->references, $country->asOf, $country->oldestOn);
    }

    /** @param  array<string, LegalStanding>  $in */
    private function together(array $in, string $state): LegalStanding
    {
        $blockers = $conditions = $costs = $references = [];

        foreach ($in as $country => $one) {
            $here = fn (Said $said): Said => Said::of('strategy_markets.law.in_country', ['country' => $this->places->name($country), 'text' => $said]);
            array_push($blockers, ...array_map($here, $one->state === LegalStanding::BLOCKED && $one->blockers === [] ? [Said::of('strategy_markets.law.blocked_in')] : $one->blockers));
            array_push($conditions, ...array_map($here, [...($one->state === LegalStanding::NOT_RESEARCHED ? [Said::of('strategy_markets.law.not_known_in')] : []), ...$one->conditions]));
            array_push($costs, ...array_map(static fn (array $cost): array => [...$cost, 'what' => $here($cost['what'])], $one->costs));
            array_push($references, ...$one->references);
        }

        $days = array_filter(array_map(static fn (LegalStanding $one): ?string => $one->oldestOn, $in));

        return new LegalStanding($state, $blockers, $conditions, $costs, array_values(array_unique($references, SORT_REGULAR)), array_first($in)->asOf, $days === [] ? null : min($days));
    }
}
