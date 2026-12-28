<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views\Blocks;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Strategy\Said;

/** Parts that really add up to the whole beside them. What is not known is a part of its own. */
final readonly class Shares extends Block
{
    /**
     * @param  list<array{key: string, title: Said|string, value: Metric, share: ?string, link: ?string}>  $parts
     */
    public function __construct(string $key, Said $title, public Metric $whole, public array $parts, ?Said $says = null)
    {
        parent::__construct($key, $title, $says);
    }

    public function kind(): string
    {
        return 'shares';
    }

    protected function holds(): array
    {
        return ['whole' => $this->whole, 'parts' => $this->parts];
    }
}
