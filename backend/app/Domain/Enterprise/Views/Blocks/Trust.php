<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views\Blocks;

use App\Domain\Enterprise\Views\Covered;
use App\Domain\Strategy\Said;

/** The sources something rests on: how each stands, from when to when, how old it is and what is missing. */
final readonly class Trust extends Block
{
    /**
     * @param  list<Covered>  $sources
     */
    public function __construct(string $key, Said $title, public array $sources, ?Said $says = null)
    {
        parent::__construct($key, $title, $says);
    }

    public function kind(): string
    {
        return 'trust';
    }

    protected function holds(): array
    {
        return ['sources' => $this->sources];
    }
}
