<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views\Blocks;

use App\Domain\Strategy\Said;

/** What somebody can do from here, or where to look next. An act names the address of its own page and is judged there. */
final readonly class Leads extends Block
{
    /**
     * @param  list<array{key: string, title: Said, says: ?Said, link: string}>  $leads
     */
    public function __construct(string $key, Said $title, public array $leads, ?Said $says = null)
    {
        parent::__construct($key, $title, $says);
    }

    /** @param  list<array{key: string, title: Said, says: ?Said, link: string}>  $more */
    public function and(array $more): self
    {
        return new self($this->key, $this->title, [...$this->leads, ...$more], $this->says);
    }

    public function kind(): string
    {
        return 'leads';
    }

    protected function holds(): array
    {
        return ['leads' => $this->leads];
    }
}
