<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views\Blocks;

use App\Domain\Strategy\Said;

/** What a figure cannot say: what to know, what follows, what it rests on. */
final readonly class Sentences extends Block
{
    /**
     * @param  list<array{said: Said, tone: ?string, link: ?string}>  $sentences
     */
    public function __construct(string $key, Said $title, public array $sentences, ?Said $says = null)
    {
        parent::__construct($key, $title, $says);
    }

    public function kind(): string
    {
        return 'said';
    }

    protected function holds(): array
    {
        return ['sentences' => $this->sentences];
    }
}
