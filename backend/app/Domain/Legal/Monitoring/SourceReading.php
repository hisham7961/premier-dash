<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring;

use App\Models\LegalSourceText;

/**
 * What came out of a document: its words made safe to keep, or the reason there are none.
 */
final readonly class SourceReading
{
    /**
     * @param  string  $state  one of the states of `LegalSourceText`, never `not_kept`
     * @param  list<string>  $flags  what the text tried to say to an assistant
     * @param  list<int>  $pictures  pages that are pictures, so that what stands on them is not among the words
     * @param  list<string>  $asBefore  the same document in the words earlier readers would have kept of it,
     *                                  where they differ: what is on record from then is compared with these
     */
    private function __construct(
        public string $state,
        public ?string $words,
        public array $flags = [],
        public bool $truncated = false,
        public ?int $pages = null,
        public array $pictures = [],
        public array $asBefore = [],
    ) {}

    /**
     * @param  list<string>  $flags
     * @param  list<int>  $pictures
     */
    public static function read(string $words, array $flags = [], bool $truncated = false, ?int $pages = null, array $pictures = []): self
    {
        $words = trim($words);

        return $words === ''
            ? new self(LegalSourceText::EMPTY, null, $flags, $truncated, $pages)
            : new self(LegalSourceText::READ, $words, $flags, $truncated, $pages, $pictures);
    }

    public function readBeforeAs(string ...$words): self
    {
        $others = array_values(array_unique(array_filter(array_map(trim(...), $words), fn (string $one): bool => $one !== '' && $one !== $this->words)));

        return $others === [] ? $this : new self($this->state, $this->words, $this->flags, $this->truncated, $this->pages, $this->pictures, $others);
    }

    /** What the shared reader showed. It is a reading also where its words are not kept. */
    public static function shown(?string $words): self
    {
        return new self(LegalSourceText::READ, $words);
    }

    public static function unread(string $state, ?int $pages = null): self
    {
        return new self($state, null, [], false, $pages);
    }
}
