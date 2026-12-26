<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files;

use App\Domain\Connect\Contracts\ReadsAFile;
use Generator;

/** A workbook. A formula is what its author's program last wrote beside it, and nothing where it wrote nothing; it is never worked out and no link in it is followed. */
final readonly class Xlsx implements ReadsAFile
{
    private Table $table;

    public function __construct(?int $headingsAt = null, ?int $sheet = null)
    {
        $this->table = new Table('xlsx', $headingsAt, $sheet);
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
