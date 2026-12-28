<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views\Blocks;

use App\Domain\Strategy\Said;

/** A row of figures, the most telling first. */
final readonly class Figures extends Block
{
    /**
     * @param  list<Tile>  $tiles
     */
    public function __construct(string $key, Said $title, public array $tiles, ?Said $says = null)
    {
        parent::__construct($key, $title, $says);
    }

    public function kind(): string
    {
        return 'figures';
    }

    protected function holds(): array
    {
        return ['tiles' => $this->tiles];
    }
}
