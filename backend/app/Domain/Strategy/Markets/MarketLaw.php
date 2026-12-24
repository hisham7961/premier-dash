<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Markets;

use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Said;
use App\Models\Jurisdiction;

/** What the compliance center holds of the places of one market: of each country by itself, and of all of them as one. */
final readonly class MarketLaw
{
    /**
     * @param  array<string, LegalStanding>  $in  by the two letters of each country; none where the market names none
     * @param  LegalStanding  $whole  clear only where every country is
     * @param  Jurisdiction|null  $area  the part of a country it is about, of which only the country was asked
     */
    public function __construct(public array $in, public LegalStanding $whole, private PlaceBook $places, private ?Jurisdiction $area = null) {}

    /** @return list<array{what: string, said: Said}> every country whose law is not clear, by name where there are several */
    public function inTheWay(): array
    {
        $say = static fn (string $what, string $sentence, array $with = []): array => ['what' => $what, 'said' => Said::of('strategy_markets.holds_back.'.$sentence, $with)];

        // With the compliance center closed to this reader, one sentence says so for every place.
        if (in_array($this->whole->state, [LegalStanding::NOT_PERMITTED, LegalStanding::OFF], true)) {
            $what = $this->whole->state === LegalStanding::NOT_PERMITTED ? 'law_not_shown' : 'law_not_known';

            return [$say($what, $what)];
        }

        if ($this->in === []) {
            return [$say('law_not_known', 'law_of_no_country')];
        }

        $told = [];

        foreach ($this->in as $country => $standing) {
            if ($standing->state === LegalStanding::CLEAR && $this->area === null) {
                continue;
            }

            $what = $standing->state === LegalStanding::BLOCKED ? 'law_blocks_it' : 'law_not_known';
            $told[] = match (true) {
                $standing->state === LegalStanding::CLEAR => $say($what, 'law_of_the_area', ['country' => $this->places->name($country), 'area' => ['en' => $this->area->name, 'ar' => $this->area->name_ar ?? $this->area->name]]),
                count($this->in) === 1 => $say($what, $what),
                default => $say($what, $what.'_in', ['country' => $this->places->name($country)]),
            };
        }

        return $told;
    }
}
