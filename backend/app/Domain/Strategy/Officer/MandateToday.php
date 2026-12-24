<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Officer;

use App\Models\StrategyOfficerMandate;

/** What holds today. A mandate whose day has passed lets nothing be done; it never falls back to a wider one. */
final readonly class MandateToday
{
    /** @param  StrategyOfficerMandate|null  $approved  null where the company approved none of its own yet */
    public function __construct(public Terms $terms, public ?StrategyOfficerMandate $approved, public bool $hasEnded) {}

    public function modeOf(string $duty): string
    {
        return $this->hasEnded ? Terms::OFF : $this->terms->modeOf($duty);
    }

    /** How a piece of work is done: as the strictest of all the duties it takes. */
    public function modeOfPart(string $part): string
    {
        $modes = array_map($this->modeOf(...), Duties::allOf($part));

        return match (true) {
            in_array(Terms::OFF, $modes, true) => Terms::OFF,
            in_array(Terms::ASKS, $modes, true) => Terms::ASKS,
            default => Terms::ALONE,
        };
    }
}
