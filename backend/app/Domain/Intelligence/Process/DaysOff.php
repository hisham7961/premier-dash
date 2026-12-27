<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Process;

use Carbon\CarbonImmutable;

/**
 * The days nobody works where a company is, so that what waited over a Friday and a feast is not told as slow.
 *
 * A day counts whole or not at all: the hours of an office are not known here. Where the week of a place or a year of its
 * feasts is not on record, nothing is said by working days.
 */
final readonly class DaysOff
{
    /** @var list<int> */
    private array $begins;

    /** @var list<int> what was off before each of them, in seconds */
    private array $before;

    /** @var list<int> */
    private array $ends;

    /**
     * @param  list<string>  $days  `2026-05-01`, on the clock of the company
     */
    public function __construct(public string $zone, array $days = [], public bool $isKnown = true)
    {
        sort($days);
        [$begins, $before, $ends, $sum] = [[], [], [], 0];

        foreach (array_unique($days) as $day) {
            $from = CarbonImmutable::parse($day, $zone);
            $begins[] = $from->getTimestamp();
            $before[] = $sum;
            $ends[] = $from->addDay()->getTimestamp();
            $sum += end($ends) - end($begins);
        }

        [$this->begins, $this->before, $this->ends] = [$begins, $before, $ends];
    }

    public static function notKnown(string $zone): self
    {
        return new self($zone, [], false);
    }

    /** Seconds from one moment to another that fall on days people work, or null where nobody knows which those are. */
    public function working(int $from, int $to): ?int
    {
        return $this->isKnown ? max(0, $to - $from - ($this->offUntil($to) - $this->offUntil($from))) : null;
    }

    private function offUntil(int $at): int
    {
        // The last day off that began before this moment.
        [$low, $high] = [0, count($this->begins)];

        while ($low < $high) {
            $middle = intdiv($low + $high, 2);
            $this->begins[$middle] <= $at ? $low = $middle + 1 : $high = $middle;
        }

        return $low === 0 ? 0 : $this->before[$low - 1] + min($at, $this->ends[$low - 1]) - $this->begins[$low - 1];
    }
}
