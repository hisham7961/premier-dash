<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents\Reading;

/**
 * Some words of a document and where they are in it.
 *
 * The page is null where the reader could not establish one. The line is always known, because it is
 * a line of the text that was read: on the page, where pages are known, and of the whole otherwise.
 */
final readonly class Passage
{
    public function __construct(
        public string $words,
        public int $line,
        public ?int $page = null,
        public ?string $section = null,
    ) {}

    /** @return array{quote: string, cited_page: ?int, cited_line: int, cited_section: ?string} */
    public function columns(): array
    {
        return [
            'quote' => $this->words,
            'cited_page' => $this->page,
            'cited_line' => $this->line,
            'cited_section' => $this->section,
        ];
    }
}
