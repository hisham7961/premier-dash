<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views\Blocks;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Strategy\Said;

/** From one amount to another, each step with its sign. A step that is not known is named and leaves the end unknown. */
final readonly class Steps extends Block
{
    /**
     * @param  list<array{key: string, title: Said, value: Metric, share: ?string, link: ?string}>  $steps  signed amounts
     */
    public function __construct(string $key, Said $title, public Said $fromTitle, public Metric $from, public array $steps, public Said $toTitle, public Metric $to, ?Said $says = null)
    {
        parent::__construct($key, $title, $says);
    }

    public function kind(): string
    {
        return 'steps';
    }

    protected function holds(): array
    {
        return ['from' => ['title' => $this->fromTitle, 'value' => $this->from], 'steps' => $this->steps, 'to' => ['title' => $this->toTitle, 'value' => $this->to]];
    }
}
