<?php

declare(strict_types=1);

namespace App\Domain\Research;

/** What was taken from a paper: its words, or one of the reasons in {@see Why}. Exactly one of the two. */
final readonly class DocumentWords
{
    private function __construct(public ?string $words, public ?string $why, public bool $isCut) {}

    public static function of(string $words, bool $isCut = false): self
    {
        return new self($words, null, $isCut);
    }

    public static function none(string $why): self
    {
        return new self(null, $why, false);
    }
}
