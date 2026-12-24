<?php

declare(strict_types=1);

namespace App\Domain\Research;

/** An address a search named. It is no evidence: what stands there is known once the page has been read. */
final readonly class SearchHit
{
    public function __construct(public string $address, public string $title, public string $snippet) {}
}
