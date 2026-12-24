<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Discovery;

/** One search: its words with where each comes from, in a language, for a place. */
final readonly class Question
{
    /** @param  list<AskedWord>  $parts */
    public function __construct(public array $parts, public string $kind, public string $language, public ?string $country = null) {}

    public function words(): string
    {
        return implode(' ', array_map(static fn (AskedWord $one): string => trim($one->text), $this->parts));
    }
}
