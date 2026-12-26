<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views\Blocks;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Strategy\Said;

/** Two to five things beside each other, by the same questions. Nothing is added up. */
final readonly class Beside extends Block
{
    /**
     * @param  list<array{key: string, title: Said|string, link: ?string}>  $things
     * @param  list<array{key: string, title: Said, values: array<string, Metric>, better: ?string}>  $questions  a value by the key of the thing
     */
    public function __construct(string $key, Said $title, public array $things, public array $questions, ?Said $says = null)
    {
        parent::__construct($key, $title, $says);
    }

    public function kind(): string
    {
        return 'beside';
    }

    protected function holds(): array
    {
        return ['things' => $this->things, 'questions' => $this->questions];
    }
}
