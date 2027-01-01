<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Files;

use Generator;

/**
 * The findings of many checks as somebody reads them on paper: under each check the findings of which one sentence is
 * true stand together, and that sentence heads them. In the order they came, and the sentences in the order they were
 * first said. What a check found is counted on the way, for the first sheet.
 */
final class FoundByCheck
{
    /** So few rows need no headings of their own where the ones before them have the same. */
    private const FEW = 5;

    /** @var array<string, int> how many each check found */
    private array $counts = [];

    private int $together = 0;

    /**
     * @param  iterable<list<string|int|null>>  $rows  the rows of each check after each other
     * @return Generator<int, list<string|int|null>>
     */
    public function ordered(iterable $rows): Generator
    {
        $check = null;
        $said = [];

        foreach ($rows as $row) {
            $row = array_values($row);

            if ($check !== null && (string) $row[0] !== $check) {
                yield from $this->gathered($said);
                $said = [];
            }

            $check = (string) $row[0];
            $said['='.$row[1]][] = $row;
            $this->counts[$check] = ($this->counts[$check] ?? 0) + 1;
        }

        yield from $this->gathered($said);
    }

    /** Whether the rows that come now are so few that they stand under the headings before them. */
    public function areFew(): bool
    {
        return $this->together <= self::FEW;
    }

    /** How many each check found, the most first, each as long as it is many. */
    public function glance(): string
    {
        if (count($this->counts) < 2) {
            return '';
        }

        arsort($this->counts);
        $most = max($this->counts);

        return '<ul class="found">'.implode('', array_map(static fn (string|int $check, int $count): string => '<li><span><bdi>'.e((string) $check).'</bdi><b>'.PaperTable::figure((string) $count).'</b></span>'
            .'<s style="width:'.round(100 * $count / $most, 2).'%"></s></li>', array_keys($this->counts), $this->counts)).'</ul>';
    }

    /**
     * @param  array<string, list<list<string|int|null>>>  $said
     * @return Generator<int, list<string|int|null>>
     */
    private function gathered(array $said): Generator
    {
        foreach ($said as $rows) {
            $this->together = count($rows);

            foreach ($rows as $row) {
                yield $row;
            }
        }
    }
}
