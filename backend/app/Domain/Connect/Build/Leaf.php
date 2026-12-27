<?php

declare(strict_types=1);

namespace App\Domain\Connect\Build;

/** One place of an answer that holds a value, or a list of rows: how it is called and what kind of thing stands there, never the thing itself unless whoever reads it asks for the example. */
final readonly class Leaf
{
    /**
     * @param  string  $kind  `text`, `amount`, `number`, `flag`, `moment`, `day`, `unix`, `ms`, `currency`, `address`, `list` or `nothing`
     * @param  list<string>  $words  what it may be, where a description lists that
     * @param  ?string  $says  the words it stands in
     */
    public function __construct(public string $place, public string $kind, public ?string $example = null, public array $words = [], public ?string $source = null, public ?string $says = null) {}

    public function name(): string
    {
        return trim((string) array_last(preg_split('/\.(?=(?:[^"]*"[^"]*")*[^"]*$)/', $this->place) ?: [$this->place]), '"');
    }
}
