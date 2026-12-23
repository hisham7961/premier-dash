<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Working;

use App\Domain\Consolidation\Reason;
use Brick\Math\BigDecimal;

/**
 * Something added up, or the reasons it cannot be.
 *
 * One part without a figure leaves the total without one. A total of what happens to be known would
 * read as the whole of it.
 */
final readonly class Total
{
    /** @param  list<array{code: string, with: array<string, scalar|null>}>  $missing */
    public function __construct(private BigDecimal $known, public array $missing = []) {}

    public static function nought(): self
    {
        return new self(BigDecimal::zero());
    }

    /** @param  iterable<Part>  $parts */
    public static function of(iterable $parts): self
    {
        $sum = BigDecimal::zero();
        $missing = [];

        foreach ($parts as $part) {
            $part->amount === null ? $missing[] = $part->missing : $sum = $sum->plus($part->amount);
        }

        return new self($sum, Reason::together(...$missing));
    }

    public function amount(): ?BigDecimal
    {
        return $this->missing === [] ? $this->known : null;
    }

    public function plus(self $other): self
    {
        return new self($this->known->plus($other->known), Reason::together($this->missing, $other->missing));
    }

    public function minus(self $other): self
    {
        return new self($this->known->minus($other->known), Reason::together($this->missing, $other->missing));
    }

    public function times(BigDecimal $by): self
    {
        return new self($this->known->multipliedBy($by), $this->missing);
    }

    /** @return array{amount: string|null, missing: list<array{code: string, with: array<string, scalar|null>}>} */
    public function kept(): array
    {
        $amount = $this->amount();

        return ['amount' => $amount === null ? null : (string) $amount->strippedOfTrailingZeros(), 'missing' => $this->missing];
    }
}
