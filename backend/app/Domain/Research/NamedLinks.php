<?php

declare(strict_types=1);

namespace App\Domain\Research;

/** What a site names of itself, and whether all of its own lists could be read for it. */
final readonly class NamedLinks
{
    /**
     * @param  list<array{to: string, text: ?string, rel: string, on?: ?string}>  $links
     * @param  bool  $isWhole  false where a site map or a feed it names could not be read, names more than is kept, stands on another host or leads to one of the same site, or was left for want of time
     */
    public function __construct(public array $links, public bool $isWhole) {}
}
