<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Contracts;

use App\Domain\Strategy\Figures\Figure;
use App\Domain\Strategy\Said;
use JsonSerializable;

/** One fact of one company that can stand beside the same fact of another: a figure, a score or a count. */
final readonly class PortfolioFact implements JsonSerializable
{
    /**
     * @param  string  $key  the same for every company
     * @param  string|null  $value  a decimal that is no money and no metric, such as a score
     * @param  Said|null  $whyNone  why there is nothing to compare, or beside a figure what has to be known to read it
     * @param  string|null  $coverage  out of 100
     */
    public function __construct(
        public string $key,
        public Said $title,
        public ?Figure $figure = null,
        public ?string $value = null,
        public ?Said $whyNone = null,
        public ?string $asOf = null,
        public ?string $coverage = null,
        public ?string $link = null,
    ) {}

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'key' => $this->key, 'title' => $this->title, 'figure' => $this->figure, 'value' => $this->value, 'why_none' => $this->whyNone,
            'as_of' => $this->asOf, 'coverage' => $this->coverage, 'link' => $this->link,
        ];
    }
}
