<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views\Blocks;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Strategy\Said;
use JsonSerializable;

/** One figure with what it was before. Whether more is better is said by who knows the figure, or not at all. */
final readonly class Tile implements JsonSerializable
{
    /** @param  list<?string>  $course  a small line of the last steps, null where one is not known */
    public function __construct(public string $key, public Said $title, public Metric $value, public ?Metric $before = null, public ?Metric $change = null, public ?bool $isMoreBetter = null, public array $course = [], public ?string $link = null, public ?Said $says = null) {}

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return ['key' => $this->key, 'title' => $this->title, 'value' => $this->value, 'before' => $this->before, 'change' => $this->change, 'is_more_better' => $this->isMoreBetter, 'course' => $this->course, 'link' => $this->link, 'says' => $this->says];
    }
}
