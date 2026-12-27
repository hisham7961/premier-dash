<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Technology;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * How what is subscribed by the month went from one moment to another, in one currency, and the people behind it.
 *
 * `opening + new + more + back + moved_in - less - paused - lost - moved_out - unclear = closing`, always.
 */
final readonly class Moved
{
    public const UP = ['new', 'more', 'back', 'moved_in'];

    public const DOWN = ['less', 'paused', 'lost', 'moved_out', 'unclear'];

    /**
     * @param  array<string, BigDecimal>  $amounts  by the parts above, each without a sign
     * @param  array<string, int>  $counts  subscriptions by the same parts, and `opening`, `closing`, `trials`
     * @param  array{opening: int, closing: int, lost: int, paused: int}  $people  subscribers, each once however many subscriptions they hold
     * @param  array{unpriced: int, unturned: int, inferred: int, nameless: int}  $unknown  subscriptions that are not in the amounts, or not for certain
     */
    public function __construct(public BigDecimal $opening, public BigDecimal $closing, public array $amounts, public array $counts, public array $people, public array $unknown) {}

    /** Of a hundred subscribers there were at the beginning, how many left. Null where there was nobody at the beginning. */
    public function churn(): ?BigDecimal
    {
        return $this->people['opening'] === 0 ? null : self::share(BigDecimal::of($this->people['lost']), BigDecimal::of($this->people['opening']));
    }

    /** What is left of the amount at the beginning, without anything new: at most a hundred. */
    public function keptOfRevenue(): ?BigDecimal
    {
        return $this->opening->isPositive() ? self::share($this->opening->minus($this->given()), $this->opening) : null;
    }

    /** The same with what those who were there at the beginning pay more. It can be above a hundred. */
    public function keptWithMore(): ?BigDecimal
    {
        return $this->opening->isPositive() ? self::share($this->opening->minus($this->given())->plus($this->amounts['more']), $this->opening) : null;
    }

    private function given(): BigDecimal
    {
        return $this->amounts['less']->plus($this->amounts['paused'])->plus($this->amounts['lost'])->plus($this->amounts['unclear']);
    }

    private static function share(BigDecimal $part, BigDecimal $whole): BigDecimal
    {
        return $part->multipliedBy(100)->dividedBy($whole, 6, RoundingMode::HalfUp);
    }
}
