<?php

declare(strict_types=1);

namespace App\Domain\Legal\Packs\Research;

/** One part of an official text, and what is asked of it. Nothing in it is about the business. */
final readonly class PartOfALaw
{
    /**
     * @param  string  $place  what the place is called
     * @param  string  $subject  the subject asked about, in words
     * @param  string  $words  the text itself
     * @param  array<string, string>  $onRecord  the rules the subject already has: kind by name
     */
    public function __construct(
        public string $place,
        public string $subject,
        public string $language,
        public string $words,
        public array $onRecord = [],
    ) {}
}
