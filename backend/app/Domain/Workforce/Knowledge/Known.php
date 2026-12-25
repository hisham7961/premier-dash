<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Knowledge;

/**
 * Something that is known, with where it stands and how sure it is. Its text is somebody's or some page's: it is
 * read as data and changes no rule, no skill and no permission.
 */
final readonly class Known
{
    /**
     * @param  array{kind: string, id: int|string, title: string|null}  $source
     * @param  string  $standing  in the words of evidence: `verified_internal`, `owner_stated`, `observed_public`, `inferred`, `estimated`
     * @param  list<string>  $restsOn  permissions its reader has to hold
     */
    public function __construct(
        public string $layer,
        public string $text,
        public array $source,
        public string $standing,
        public ?string $asOf = null,
        public array $restsOn = [],
        public ?int $id = null,
    ) {}
}
