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
    /** What all reading needs. The other units bound only what is asked for by them. */
    private const OF_EVERYTHING = [self::PAGES, self::BYTES, self::SECONDS];

    private ?string $usedUp = null;

    private bool $isOver = false;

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
        if ($this->isOver) {
            return false;
        }

        $all = ($this->taken[$unit] ?? 0) + max(0, $amount);
        $isEnough = $all <= ($this->bounds[$unit] ?? 0);
        $needsAll = in_array($unit, self::OF_EVERYTHING, true);

        // A page was read by the time its length is known. A search that was refused was not made.
        if ($isEnough || $needsAll) {
            $this->taken[$unit] = $all;
        }

        if (! $isEnough) {
            $this->usedUp = $unit;
            $this->isOver = $needsAll;
        }

        return $isEnough;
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
