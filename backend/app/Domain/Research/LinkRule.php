<?php

declare(strict_types=1);

namespace App\Domain\Research;

use App\Domain\Research\Way\Address;
use Closure;

/** Which links of a page are followed: on the same site, by pattern, so many and so deep. */
final readonly class LinkRule
{
    /**
     * @param  list<string>  $patterns  regular expressions over the path, any of which is enough. None follows nothing
     * @param  int  $depth  1 for the links of the page itself
     * @param  int  $most  pages at the most
     * @param  int  $maxAge  as in {@see PageRequest}
     * @param  (Closure(Address): ?array{string, string})|null  $against  as in {@see PageRequest}
     */
    public function __construct(
        public array $patterns,
        public string $purpose,
        public int $depth = 1,
        public int $most = 20,
        public int $maxAge = 86_400,
        public bool $mayRender = false,
        public ?Closure $against = null,
    ) {}
}
