<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views\Blocks;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Strategy\Said;

/** What became of those who began together, by how long ago that was. */
final readonly class Cohorts extends Block
{
    /**
     * @param  list<string>  $after  how many steps after the beginning
     * @param  list<array{began: string, number: int, values: list<?Metric>}>  $rows  null is a step that has not come yet
     */
    public function __construct(string $key, Said $title, public string $every, public array $after, public array $rows, ?Said $says = null)
    {
        parent::__construct($key, $title, $says);
    }

    public function kind(): string
    {
        return 'cohorts';
    }

    protected function holds(): array
    {
        return ['every' => $this->every, 'after' => $this->after, 'rows' => $this->rows];
    }
}
