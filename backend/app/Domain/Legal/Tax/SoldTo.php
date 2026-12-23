<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

/**
 * The customers of one place, by what the address in the books says, or the documents a record or a rule
 * puts there, whatever address is on them.
 */
final readonly class SoldTo
{
    public const STATE = 'state_name';

    public const CITY = 'city';

    /**
     * @param  string  $country  in capital letters
     * @param  string|null  $part  which part of an address names such a place, or null for the whole country
     * @param  list<string>  $names  how an address may write it, in small letters
     * @param  list<int>|null  $documents  the documents that are meant and no other, or null to go by the address
     */
    public function __construct(
        public string $country,
        public ?string $part = null,
        public array $names = [],
        public ?array $documents = null,
    ) {}

    /** @param  list<int>  $documents */
    public static function on(array $documents, string $country): self
    {
        return new self($country, documents: $documents);
    }

    /**
     * Of these customers, the ones on these documents.
     *
     * @param  list<int>  $documents
     */
    public function among(array $documents): self
    {
        return new self($this->country, $this->part, $this->names, $documents);
    }
}
