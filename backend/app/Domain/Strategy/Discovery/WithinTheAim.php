<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Discovery;

use App\Domain\Research\Allowance;

/**
 * What one run may still take: what its own aim allows, and inside that what the budget of the company gives.
 *
 * It counts from where the run stopped, so that carrying on tomorrow gives it nothing twice.
 */
final class WithinTheAim implements Allowance
{
    private const OF_THE_AIM = [Allowance::PAGES, Allowance::SEARCHES, Allowance::RENDERS];

    private ?string $own = null;

    /**
     * @param  array<string, int>  $limits
     * @param  array<string, int>  $taken
     */
    public function __construct(private readonly Allowance $budget, private readonly array $limits, private array $taken = []) {}

    public function take(string $unit, int $amount): bool
    {
        if (in_array($unit, self::OF_THE_AIM, true) && ($this->taken[$unit] ?? 0) + $amount > ($this->limits[$unit] ?? 0)) {
            $this->own = $unit.'_of_this_run';

            return false;
        }

        if (! $this->budget->take($unit, $amount)) {
            return false;
        }

        $this->taken[$unit] = ($this->taken[$unit] ?? 0) + $amount;

        return true;
    }

    public function why(): ?string
    {
        return $this->budget->why() ?? $this->own;
    }

    /** Whether it is the run that has what it asked for, and not the budget that has no more. */
    public function isItsOwnEnd(): bool
    {
        return $this->own !== null && $this->budget->why() === null;
    }

    public function hasLeft(string $unit): bool
    {
        return ($this->taken[$unit] ?? 0) < ($this->limits[$unit] ?? 0);
    }

    /** @return array<string, int> */
    public function taken(): array
    {
        return $this->taken;
    }
}
