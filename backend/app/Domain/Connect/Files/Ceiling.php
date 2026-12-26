<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files;

/** How much of a file is read at most, and for how long. What goes beyond is refused whole and never cut short. */
final class Ceiling
{
    /** What the web server lets through in one request. */
    public const LARGEST_BYTES = 12 * 1024 * 1024;

    public const MOST_ROWS = 250_000;

    public const MOST_COLUMNS = 200;

    /** What a cell of a spreadsheet holds at most. */
    public const LONGEST_CELL = 32_767;

    /** Elements inside each other. The deepest place of a statement that is read is the fourteenth. */
    public const DEEPEST = 24;

    public const MOST_SECONDS = 240;

    private int $rows = 0;

    private readonly int $until;

    public function __construct()
    {
        $this->until = hrtime(true) + self::MOST_SECONDS * 1_000_000_000;
    }

    /** One more row. */
    public function row(int $line): void
    {
        if (++$this->rows > self::MOST_ROWS) {
            throw new FileRefused(FileRefused::TOO_MANY_ROWS, $line);
        }

        if ($this->rows % 256 === 0) {
            $this->time($line);
        }
    }

    public function time(?int $line = null): void
    {
        if (hrtime(true) > $this->until) {
            throw new FileRefused(FileRefused::TOO_LONG, $line);
        }
    }
}
