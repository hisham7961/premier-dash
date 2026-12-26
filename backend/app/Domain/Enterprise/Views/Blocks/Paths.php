<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views\Blocks;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Strategy\Said;

/** Activities and the ways between them, as they really were gone. */
final readonly class Paths extends Block
{
    /**
     * @param  list<array{key: string, title: Said|string, number: int, takes: ?Metric}>  $activities
     * @param  list<array{from: string, to: string, number: int, waits: ?Metric, is_planned: ?bool}>  $ways
     */
    public function __construct(string $key, Said $title, public array $activities, public array $ways, ?Said $says = null)
    {
        parent::__construct($key, $title, $says);
    }

    public function kind(): string
    {
        return 'paths';
    }

    protected function holds(): array
    {
        return ['activities' => $this->activities, 'ways' => $this->ways];
    }
}
