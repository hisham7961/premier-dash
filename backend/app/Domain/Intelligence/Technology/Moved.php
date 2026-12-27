<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Technology;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * How what is subscribed by the month went from one moment to another, in one currency, and the people behind it.
 *
 * `opening + new + more + back + moved_in - less - paused - lost - moved_out - unclear = closing`, always.
 *
 * Of whom nobody tells any more how they stand is neither lost nor there. A share of them has two ends: as if all of them
 * were gone, and as if all of them had stayed.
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
     * @param  int  $wentTo  subscribers who are in another project of the company now
     * @param  int  $unclear  subscribers of whom nobody tells any more whether they are there
     * @param  array{kept: BigDecimal, kept_at_most: BigDecimal, pays: BigDecimal, pays_at_most: BigDecimal}  $same  what those who were there at the beginning pay at the end: each at most what they paid, and all of it
     * @param  array{people: int, amount: BigDecimal}  $priced  the subscribers at the end of whom every price is known, and what they pay
     */
    public function __construct(public BigDecimal $opening, public BigDecimal $closing, public array $amounts, public array $counts, public array $people, public array $unknown, public int $wentTo, public int $unclear, public array $same, public array $priced) {}

    /** Of a hundred subscribers there were at the beginning, how many left. Null where there was nobody at the beginning. */
    public function churn(bool $atMost = false): ?BigDecimal
    {
        return $this->people['opening'] === 0 ? null : self::share(BigDecimal::of($this->people['lost'] + ($atMost ? $this->unclear : 0)), BigDecimal::of($this->people['opening']));
    }

    /** What is left of the amount at the beginning, subscriber by subscriber and without anything more: at most a hundred. */
    public function keptOfRevenue(bool $atMost = false): ?BigDecimal
    {
        return $this->opening->isPositive() ? self::share($this->same[$atMost ? 'kept_at_most' : 'kept'], $this->opening) : null;
    }

    /** The same with what those who were there at the beginning pay more. It can be above a hundred. */
    public function keptWithMore(bool $atMost = false): ?BigDecimal
    {
        return $this->opening->isPositive() ? self::share($this->same[$atMost ? 'pays_at_most' : 'pays'], $this->opening) : null;
    }

    private static function share(BigDecimal $part, BigDecimal $whole): BigDecimal
    {
        return $part->multipliedBy(100)->dividedBy($whole, 6, RoundingMode::HalfUp);
    }
}
