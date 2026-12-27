<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Terms\Reading;

/** A sentence of a contract and where it stands in the reading it is from. */
final readonly class Place
{
    /** @param  int  $at  the first character in the text that was read */
    public function __construct(public string $words, public int $at, public int $long, public int $line, public ?int $page, public ?string $section) {}

    /** @return array<string, int|string|null> what is kept of it: where it is, and never what it says */
    public function columns(): array
    {
        return ['passage_at' => $this->at, 'passage_long' => $this->long, 'passage_sha256' => hash('sha256', $this->words), 'cited_line' => $this->line, 'cited_page' => $this->page, 'cited_section' => $this->section === null ? null : mb_substr($this->section, 0, 64)];
    }
}
