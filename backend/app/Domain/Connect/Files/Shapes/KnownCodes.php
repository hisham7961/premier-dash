<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files\Shapes;

use ResourceBundle;

/** The codes money and places go by, from the language data and not from a list of our own. */
final class KnownCodes
{
    /** @var array<string, true>|null */
    private static ?array $currencies = null;

    /** @var array<string, true>|null */
    private static ?array $countries = null;

    public static function exists(string $code): bool
    {
        self::$currencies ??= self::codes(ResourceBundle::create('en', 'ICUDATA-curr')?->get('Currencies'), '/^[A-Z]{3}$/');

        return isset(self::$currencies[$code]);
    }

    public static function isACountry(string $code): bool
    {
        // Two letters that stand for a place. `ZZ` stands for none, and `EU` and `XK` are known without being countries of the list.
        self::$countries ??= array_diff_key(self::codes(ResourceBundle::create('en', 'ICUDATA-region')?->get('Countries'), '/^[A-Z]{2}$/'), ['ZZ' => true, 'EU' => true, 'EZ' => true, 'UN' => true, 'QO' => true, 'XA' => true, 'XB' => true]);

        return isset(self::$countries[$code]);
    }

    /** @return array<string, true> */
    private static function codes(?ResourceBundle $list, string $like): array
    {
        $codes = [];

        foreach ($list ?? [] as $code => $names) {
            if (preg_match($like, (string) $code) === 1) {
                $codes[(string) $code] = true;
            }
        }

        return $codes;
    }
}
