<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views\Blocks;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Strategy\Said;

/** The same measure for several things, the largest first, with a second one beside it where that says more. */
final readonly class Bars extends Block
{
    /**
     * @param  list<array{key: string, title: Said|string, value: Metric, beside: ?Metric, link: ?string}>  $bars
     * @param  ?Said  $rest  what is left out, and how much of it there is
     */
    public function __construct(string $key, Said $title, public Said $measure, public array $bars, public ?Said $second = null, public ?Said $rest = null, ?Said $says = null)
    {
        parent::__construct($key, $title, $says);
    }

    public function kind(): string
    {
        return 'bars';
    }

    protected function holds(): array
    {
        return ['measure' => $this->measure, 'second' => $this->second, 'bars' => $this->bars, 'rest' => $this->rest];
    }
}
