<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Marketing;

use App\Domain\Analytics\Support\Metric;
use Brick\Math\BigDecimal;

/** One time a budget was changed, once or several times within two weeks, and the days around it. */
final readonly class Disrupted
{
    /**
     * @param  non-empty-list<array{day: string, was: string, is: string}>  $changes
     * @param  bool  $wasUnsteady  the days before had a change of their own not long ago, so they are no quiet ground
     * @param  ?array{0: string, 1: string}  $ground  the first and last day everything is compared with
     * @param  array<string, array{from: ?string, to: ?string, days: int, of: array<string, Metric>, against: array<string, Metric>, moved: array<string, ?BigDecimal>, verdict: string}>  $spans  `during` where it was changed more than once, and `after`; every amount is that of a day
     */
    public function __construct(public array $changes, public bool $wasUnsteady, public ?array $ground, public array $spans) {}

    public function first(): string
    {
        return $this->changes[0]['day'];
    }

    public function last(): string
    {
        return $this->changes[count($this->changes) - 1]['day'];
    }

    public function isRepeated(): bool
    {
        return count($this->changes) > 1;
    }

    /** Whether it stands again where it stood. That says nothing of whether its results do. */
    public function isBack(): bool
    {
        return $this->isRepeated() && BigDecimal::of($this->changes[0]['was'])->isEqualTo($this->changes[count($this->changes) - 1]['is']);
    }

    /** What the last span with an answer says, or that there is too little. */
    public function verdict(): string
    {
        foreach ([$this->spans['after']['verdict'], $this->spans['during']['verdict'] ?? Disruption::TOO_LITTLE] as $one) {
            if ($one !== Disruption::TOO_LITTLE) {
                return $one;
            }
        }

        return Disruption::TOO_LITTLE;
    }
}
