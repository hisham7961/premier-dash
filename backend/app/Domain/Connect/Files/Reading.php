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
    private function __construct(private ?Statements $statements, private ?Closure $lines, private ?Closure $shaper, private ?string $account) {}

    public static function ofStatements(Statements $statements, ?string $account): self
    {
        return new self($statements, null, null, $account);
    }

    /** @param  Closure(): Shaper  $shaper  a new one for each reading, for it remembers what it met */
    public static function ofTable(Closure $lines, Closure $shaper): self
    {
        return new self(null, $lines, $shaper, null);
    }

    /** @return list<Section> the statements in it, none for a table */
    public function sections(): array
    {
        return $this->statements?->sections() ?? [];
    }

    /** @return Generator<int, Found> */
    public function rows(): Generator
    {
        return $this->statements !== null ? $this->statements->rows($this->account) : ($this->shaper)()->rows(($this->lines)());
    }
}
