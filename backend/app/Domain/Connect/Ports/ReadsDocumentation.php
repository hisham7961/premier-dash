<?php

declare(strict_types=1);

namespace App\Domain\Connect\Ports;

/**
 * Reads public pages of documentation as anybody could: without an account, a right or a way inside. Answered by the
 * worker that reads the public web for research, which knows no secret of this module; this module never opens a page.
 */
interface ReadsDocumentation
{
    /**
     * @param  list<string>  $addresses
     * @return list<DocumentPage> one for each, in their order; it never throws for a page that could not be read
     */
    public function read(array $addresses): array;
}
