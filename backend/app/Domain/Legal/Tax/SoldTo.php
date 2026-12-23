<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

/** The customers of one place, by what the address in the books says. */
final readonly class SoldTo
{
    public const STATE = 'state_name';

    public const CITY = 'city';

    /** The country Odoo puts behind the name of a state. A pattern for PHP and for PostgreSQL alike. */
    private const COUNTRY_BEHIND_IT = '\s*\([A-Za-z]{2}\)\s*$';

    /**
     * The name of a place as it is compared: "Wyoming (US)" is Wyoming, and a hyphen is no more than a
     * space. A name that differs in anything else is another place.
     */
    public static function written(string $name): string
    {
        return mb_strtolower(trim((string) preg_replace(['/'.self::COUNTRY_BEHIND_IT.'/u', '/[\s_-]+/u'], ['', ' '], $name)));
    }

    /** The same as SQL, over the part of an address that names it. */
    public static function sql(string $column): string
    {
        return "lower(trim(regexp_replace(regexp_replace({$column}, '".self::COUNTRY_BEHIND_IT."', ''), '[\\s_-]+', ' ', 'g')))";
    }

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
