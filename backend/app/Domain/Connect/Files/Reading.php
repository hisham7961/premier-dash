<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files;

use App\Domain\Connect\Files\Bank\Section;
use App\Domain\Connect\Files\Bank\Statements;
use App\Domain\Connect\Files\Shapes\Shaper;
use Closure;
use Generator;

/** One opened file, read as what it is: the statements of a bank, or a table with a shape. */
final readonly class Reading
{
    /** @param  Closure(): iterable<int, array<string, string>>  $lines  of a table */
    private function __construct(private Numbered $numbered, private ?Statements $statements, private ?Closure $lines, private ?Closure $shaper, private ?string $account) {}

    public static function ofStatements(Numbered $numbered, Statements $statements, ?string $account): self
    {
        return new self($numbered, $statements, null, null, $account);
    }

    /** @param  Closure(): Shaper  $shaper  a new one for each reading, for it remembers what it met */
    public static function ofTable(Numbered $numbered, Closure $lines, Closure $shaper): self
    {
        return new self($numbered, null, $lines, $shaper, null);
    }

    /** @return list<Section> the statements in it, none for a table */
    public function sections(): array
    {
        return $this->statements?->sections() ?? [];
    }

    /** @return list<Section> those of the account that was chosen, where the file holds several */
    public function chosen(): array
    {
        return array_values(array_filter($this->sections(), fn (Section $one): bool => $this->account === null || $one->digest === $this->account));
    }

    /**
     * @param  ?Closure(array<string, string>): void  $hears  each line of a table as it stands there
     * @return Generator<int, Found>
     */
    public function rows(?Closure $hears = null): Generator
    {
        return $this->numbered->settle($this->statements !== null ? $this->statements->rows($this->account) : ($this->shaper)()->rows($hears === null ? ($this->lines)() : $this->heard($hears)));
    }

    /** How many movements stood in more than one statement of the file, once its rows were told. */
    public function repeated(): int
    {
        return $this->statements?->repeated() ?? 0;
    }

    /** @return array{rows: int, line: ?int} movements whose number another one has that came in before, once the rows were told */
    public function numberedAgain(): array
    {
        return $this->numbered->again();
    }

    /** @return Generator<int, array<string, string>> */
    private function heard(Closure $hears): Generator
    {
        foreach (($this->lines)() as $line => $cells) {
            $hears($cells);

            yield $line => $cells;
        }
    }
}
