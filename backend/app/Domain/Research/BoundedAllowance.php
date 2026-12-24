<?php

declare(strict_types=1);

namespace App\Domain\Research;

/**
 * An allowance that knows its bounds from the start and keeps count by itself.
 *
 * A unit nobody named has none: no money and no search is spent because a bound was forgotten. What is
 * known only afterwards, as the length of a page, may go over by that one page and ends it there.
 */
final class BoundedAllowance implements Allowance
{
    private ?string $usedUp = null;

    /** @var array<string, int> */
    private array $taken = [];

    /** @param  array<string, int>  $bounds  unit => how much of it */
    public function __construct(private readonly array $bounds) {}

    /** Enough for so many pages, each as large and as slow as this installation lets one be. */
    public static function forPages(int $pages, int $renders = 0): self
    {
        return new self([
            self::PAGES => $pages,
            self::BYTES => $pages * max(1, (int) config('premier.research.max_bytes')),
            self::SECONDS => ($pages + $renders) * 2 * max(1, (int) config('premier.research.timeout_seconds')),
            self::RENDERS => $renders,
        ]);
    }

    public function take(string $unit, int $amount): bool
    {
        if ($this->usedUp !== null) {
            return false;
        }

        $this->taken[$unit] = ($this->taken[$unit] ?? 0) + max(0, $amount);

        if ($this->taken[$unit] > ($this->bounds[$unit] ?? 0)) {
            $this->usedUp = $unit;
        }

        return $this->usedUp === null;
    }

    public function why(): ?string
    {
        return $this->usedUp;
    }

    public function taken(string $unit): int
    {
        return $this->taken[$unit] ?? 0;
    }
}
