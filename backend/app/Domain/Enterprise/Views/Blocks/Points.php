<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views\Blocks;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Strategy\Said;

/** Two measures of the same things against each other. */
final readonly class Points extends Block
{
    /**
     * @param  list<array{key: string, title: Said|string, across: Metric, up: Metric, size: ?Metric, tone: ?string, link: ?string}>  $points
     */
    public function __construct(string $key, Said $title, public Said $across, public Said $up, public array $points, public ?Said $size = null, ?Said $says = null)
    {
        parent::__construct($key, $title, $says);
    }

    public function kind(): string
    {
        return 'points';
    }

    protected function holds(): array
    {
        return ['across' => $this->across, 'up' => $this->up, 'size' => $this->size, 'points' => $this->points];
    }
}
