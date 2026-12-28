<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views\Blocks;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Strategy\Said;

/** Rows with columns of one kind each. A sum stands under a column only where adding it up is true. */
final readonly class Table extends Block
{
    /**
     * @param  list<Column>  $columns
     * @param  list<array{key: string, cells: array<string, mixed>, link: ?string, tone: ?string}>  $rows  a cell by the key of its column
     * @param  array<string, Metric>  $sums
     */
    public function __construct(string $key, Said $title, public array $columns, public array $rows, public int $page = 1, public int $pages = 1, public ?int $all = null, public array $sums = [], ?Said $says = null)
    {
        parent::__construct($key, $title, $says);
    }

    public function kind(): string
    {
        return 'table';
    }

    protected function holds(): array
    {
        return ['columns' => $this->columns, 'rows' => $this->rows, 'page' => $this->page, 'pages' => $this->pages, 'all' => $this->all, 'sums' => (object) $this->sums];
    }
}
