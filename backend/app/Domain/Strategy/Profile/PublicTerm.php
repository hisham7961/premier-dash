<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Profile;

/** A word that may stand in a search, because somebody of the company said that it may be named outside. */
final readonly class PublicTerm
{
    public function __construct(
        public string $term,
        public string $language,
        public string $section,
        public string $statementKey,
        public ?string $market = null,
    ) {}
}
