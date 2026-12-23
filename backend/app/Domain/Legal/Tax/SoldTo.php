<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

/** The customers of one place, by what the address in the books says. */
final readonly class SoldTo
{
    public const STATE = 'state_name';

    public const CITY = 'city';

    /**
     * @param  string  $country  in capital letters
     * @param  string|null  $part  which part of an address names such a place, or null for the whole country
     * @param  list<string>  $names  how an address may write it, in small letters
     */
    public function __construct(
        public string $country,
        public ?string $part = null,
        public array $names = [],
    ) {}
}
