<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views\Blocks;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Strategy\Said;

/** Steps people or orders go through. A step nobody measures is told as that and never drawn as nought. */
final readonly class Funnel extends Block
{
    /**
     * @param  list<array{key: string, title: Said, value: Metric, of_before: ?Metric, link: ?string}>  $stages
     */
    public function __construct(string $key, Said $title, public array $stages, ?Said $says = null)
    {
        parent::__construct($key, $title, $says);
    }

    public function kind(): string
    {
        return 'funnel';
    }

    protected function holds(): array
    {
        return ['stages' => $this->stages];
    }
}
