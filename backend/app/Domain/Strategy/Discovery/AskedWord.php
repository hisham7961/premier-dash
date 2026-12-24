<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Discovery;

/** One part of the words of a search, and why it stands in them. */
final readonly class AskedWord
{
    /** Marked as public in the profile. `key` names the statement. */
    public const PROFILE = 'profile';

    /** Typed by a person who asked. */
    public const TYPED = 'typed';

    /** A word everybody uses for this kind of thing. */
    public const VOCABULARY = 'vocabulary';

    public const PLACE = 'place';

    public function __construct(public string $text, public string $from, public ?string $key = null) {}

    /** @return array{text: string, from: string, key: string|null} */
    public function toKept(): array
    {
        return get_object_vars($this);
    }

    /** @param  array{text: string, from: string, key?: string|null}  $kept */
    public static function fromKept(array $kept): self
    {
        return new self($kept['text'], $kept['from'], $kept['key'] ?? null);
    }
}
