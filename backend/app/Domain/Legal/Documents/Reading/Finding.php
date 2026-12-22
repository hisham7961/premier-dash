<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents\Reading;

/**
 * A clause that was found, with its own words, or the statement that none of its kind was.
 *
 * Built only by {@see ClauseReader}, and the two constructors are the whole vocabulary: there is no
 * way to make one that was found and has no passage, or one that was not found and has words.
 */
final readonly class Finding
{
    private function __construct(
        public string $clause,
        public ?Passage $passage,
        public ?string $statedOn = null,
        public ?int $statedDays = null,
    ) {}

    public static function found(string $clause, Passage $passage, ?string $statedOn = null, ?int $statedDays = null): self
    {
        return new self($clause, $passage, $statedOn, $statedDays);
    }

    public static function notFound(string $clause): self
    {
        return new self($clause, null);
    }
}
