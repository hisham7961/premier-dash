<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments;

/**
 * One safe way to get text out of one family of formats.
 *
 * Every implementation obeys the same two rules. It **reads**: it never evaluates, never
 * follows a link, never opens an embedded object, never runs anything. And it **reports**:
 * where it cannot read, it returns a state saying so rather than empty text, because empty
 * text looks like an empty file.
 */
interface Reader
{
    /** Which `Kinds` constant this reader handles. */
    public function kind(): string;

    /**
     * Read it.
     *
     * @param  string  $path  an absolute path to a file this process may read
     */
    public function read(string $path, string $extension): Extraction;
}
