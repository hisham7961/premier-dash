<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views\Blocks;

use App\Domain\Strategy\Said;

/** What happened, by the moment it happened. */
final readonly class Timeline extends Block
{
    /**
     * @param  list<array{at: string, title: Said, says: ?Said, tone: ?string, source: ?Said, link: ?string}>  $entries
     */
    public function __construct(string $key, Said $title, public array $entries, ?Said $says = null)
    {
        parent::__construct($key, $title, $says);
    }

    public function kind(): string
    {
        return 'timeline';
    }

    protected function holds(): array
    {
        return ['entries' => $this->entries];
    }
}
