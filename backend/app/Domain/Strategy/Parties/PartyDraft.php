<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Parties;

use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Said;
use InvalidArgumentException;

/** Somebody outside the company, as a piece of the center came across them. */
final readonly class PartyDraft
{
    /**
     * @param  string  $foundBy  the piece that found it: `look`, `rivals`, `markets`, `chances`
     * @param  string|null  $address  a public address of theirs. Their domain is read off it
     * @param  list<string>  $aliases  other names they go by
     * @param  array<string, string>  $identifiers  public numbers by kind: `register`, `vat`, `app_store`, `marketplace`
     * @param  list<string>  $markets  countries by their two letters
     * @param  array<string, list<Said>>  $roles  by {@see PartyRole}: how they fit, and why
     * @param  list<string>  $needs  permissions its reader has to hold, because of what the fit rests on
     */
    public function __construct(
        public string $name,
        public string $foundBy,
        public array $roles,
        public Confidence $confidence,
        public ?string $nameAr = null,
        public ?string $address = null,
        public array $aliases = [],
        public array $identifiers = [],
        public array $markets = [],
        public array $needs = [],
    ) {
        if (trim($name) === '' || $roles === [] || array_diff(array_keys($roles), PartyRole::ALL) !== []) {
            throw new InvalidArgumentException('A party has a name and at least one of the known roles.');
        }
    }

    /** Where they are found, in the form in which two addresses are compared. */
    public function place(): ?PublicPlace
    {
        return PublicPlace::of($this->address);
    }

    /** The name of their own site. Null where the address is a page on a network or a marketplace, which is nobody's name. */
    public function domain(): ?string
    {
        return $this->place()?->ownDomain();
    }
}
