<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Profile\Books;

use App\Domain\Strategy\Profile\Facts\FactBook;
use App\Domain\Strategy\Said;

/** What one look into the books came to: how much is new, and what could not be read, or only in part, and why. */
final class Looked implements \JsonSerializable
{
    /** @var array<string, int> */
    private array $counts = [FactBook::NEW => 0, FactBook::KNOWN => 0, FactBook::TURNED_DOWN => 0];

    /** @var array<string, Said> */
    private array $couldNot = [];

    /** @var array<string, array<int, int>> how many there are, by what was looked for and the set of books */
    private array $inPart = [];

    public function count(string $as): void
    {
        $this->counts[$as]++;
    }

    public function could(string $not, Said $why): void
    {
        $this->couldNot[$not] = Said::of('strategy_know.not_read', ['what' => Said::of('strategy_know.looked_for.'.$not), 'why' => $why]);
    }

    /** Only the first of a long list were read. The others are there and are told of. */
    public function onlyTheFirst(string $of, int $books, int $read, int $all): void
    {
        $this->inPart[$of][$books] = $all;
        $this->couldNot[$of.' of '.$books] = Said::of('strategy_know.read_in_part', ['what' => Said::of('strategy_know.looked_for.'.$of), 'read' => $read, 'all' => $all]);
    }

    /** How many there are in a set of books of which only the first were read, or null where all of them were. */
    public function outOf(string $of, int $books): ?int
    {
        return $this->inPart[$of][$books] ?? null;
    }

    /** @return array<string, int> */
    public function counts(): array
    {
        return $this->counts;
    }

    /** @return list<Said> */
    public function couldNot(): array
    {
        return array_values($this->couldNot);
    }

    /** @return array{new: int, known: int, turned_down: int, could_not: list<Said>} */
    public function jsonSerialize(): array
    {
        return [...$this->counts, 'could_not' => $this->couldNot()];
    }
}
