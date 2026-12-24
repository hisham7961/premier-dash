<?php

declare(strict_types=1);

namespace App\Domain\Research;

/**
 * The words of a paper a site publishes, which is a file and no page. The parser stands behind this port,
 * because it works in a cell of its own and is the one the whole product reads files with.
 */
interface ReadsDocuments
{
    /** @return DocumentWords what stands in it, or why nothing could be taken from it */
    public function read(string $bytes): DocumentWords;
}
