<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Files;

use App\Domain\Support\ArtifactClass;

/**
 * One table inside a package: what it is called, what kind of document it is, and its rows.
 *
 * `appendix` is for a table nobody reads down, such as the ids of ten thousand entries. It is in the
 * package as a file and named in the index, and left out of the copy made for reading.
 */
final readonly class BundledTable
{
    /**
     * @param  string  $name  the file's own name, without a number or an extension
     * @param  array<string, array{0: string, 1: string}>  $columns  column id to its heading and its type
     * @param  iterable<int, array<string, string|int|null>>  $rows  each keyed by column id
     * @param  list<string>  $notes
     */
    public function __construct(
        public string $name,
        public string $title,
        public array $columns,
        public iterable $rows,
        public array $notes = [],
        public string $class = ArtifactClass::WORKPAPER,
        public bool $appendix = false,
    ) {}

    /** @return list<string> */
    public function headings(): array
    {
        return array_column(array_values($this->columns), 0);
    }

    /** @return list<string> */
    public function types(): array
    {
        return array_column(array_values($this->columns), 1);
    }

    /** @return \Generator<int, list<string|int|null>> */
    public function lines(): \Generator
    {
        $ids = array_keys($this->columns);

        foreach ($this->rows as $row) {
            yield array_map(static fn (string $id): string|int|null => $row[$id] ?? null, $ids);
        }
    }
}
