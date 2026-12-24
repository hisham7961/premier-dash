<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Profile\Facts;

use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Said;

/** Something said about a company, before it is kept. */
final readonly class FactDraft
{
    /**
     * @param  string  $key  as {@see FactShape::read()} gives it
     * @param  string|int|array<string, mixed>|null  $value  null where nobody knows
     * @param  string  $origin  one of {@see Origin}
     * @param  string  $basis  what it was said on, in a few lasting words. Said again on the same, it is no news
     * @param  string  $on  the day it was so
     * @param  list<EvidenceDraft>  $evidence
     * @param  Said|null  $foundAs  how it was found, and by which method where it was concluded
     * @param  list<string>  $needs
     * @param  string|null  $standing  where it is another than the origin gives
     */
    public function __construct(
        public string $section,
        public string $key,
        public string|int|array|null $value,
        public string $origin,
        public string $basis,
        public string $on,
        public array $evidence = [],
        public ?Said $foundAs = null,
        public ?string $market = null,
        public ?string $language = null,
        public array $needs = [],
        public ?string $standing = null,
    ) {}
}
