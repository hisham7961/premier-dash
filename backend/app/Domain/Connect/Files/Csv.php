<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files;

use App\Domain\Connect\Contracts\ReadsAFile;
use Generator;

/** Values between commas, semicolons, tabs or bars, in UTF-8. Whatever a cell says is text. */
final readonly class Csv implements ReadsAFile
{
    private Table $table;

    public function __construct(?int $headingsAt = null)
    {
        $this->table = new Table('csv', $headingsAt);
    }

    /** @return list<string> */
    public function headings(string $path): array
    {
        return $this->table->headings($path)['headings'];
    }

    public function rows(string $path): Generator
    {
        return $this->table->rows($path);
    }
}
