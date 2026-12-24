<?php

declare(strict_types=1);

namespace App\Domain\Legal\Discovery;

/** Whose site a host is, and by what that is known. */
final readonly class OfficialHost
{
    /** A public body named in an approved text gives it as its site. */
    public const NAMED_AUTHORITY = 'named_authority';

    /** An accepted source of an official kind is published there. */
    public const ACCEPTED_SOURCE = 'accepted_source';

    /** A person who may say so listed it. */
    public const LISTED_SITE = 'listed_site';

    public const KNOWN_BY = [self::NAMED_AUTHORITY, self::ACCEPTED_SOURCE, self::LISTED_SITE];

    public function __construct(
        public string $host,
        public string $knownBy,
        public int $jurisdictionId,
        public ?int $authorityId = null,
        public ?string $start = null,
    ) {}
}
