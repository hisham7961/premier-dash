<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Agreements;

use Brick\Math\BigDecimal;

/** From how much on something follows, and what: so much of a hundred, one sum, or so much for each piece. */
final readonly class Step
{
    /** @param  bool  $isOver  true where it has to be more than that, and that much alone is not enough */
    public function __construct(public string $from, public ?string $percent = null, public ?string $sum = null, public ?string $each = null, public bool $isOver = false) {}

    public function isReachedBy(BigDecimal $measured): bool
    {
        return $this->isOver ? $measured->isGreaterThan($this->from) : $measured->isGreaterThanOrEqualTo($this->from);
    }

    /** What follows for this much of it. */
    public function gives(BigDecimal $amount, BigDecimal $pieces): BigDecimal
    {
        return match (true) {
            $this->percent !== null => $amount->multipliedBy($this->percent)->withPointMovedLeft(2),
            $this->each !== null => $pieces->multipliedBy($this->each),
            default => BigDecimal::of((string) $this->sum),
        };
    }
}
