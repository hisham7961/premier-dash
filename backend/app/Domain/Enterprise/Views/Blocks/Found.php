<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views\Blocks;

use App\Domain\Strategy\Said;

/** What the guardians found here and is open. */
final readonly class Found extends Block
{
    /**
     * @param  list<array{id: int, title: Said|string, severity: string, state: string, since: string, value: mixed, link: string}>  $found
     */
    public function __construct(string $key, Said $title, public array $found, public int $all = 0, ?Said $says = null)
    {
        parent::__construct($key, $title, $says);
    }

    public function kind(): string
    {
        return 'found';
    }

    protected function holds(): array
    {
        return ['found' => $this->found, 'all' => $this->all];
    }
}
