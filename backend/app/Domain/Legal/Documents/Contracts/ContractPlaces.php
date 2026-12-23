<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents\Contracts;

use App\Domain\Legal\Documents\Reading\Folded;

/**
 * The places a clause leaves open, written the way anybody writes them: a name in square brackets.
 *
 * Some names are known here and can be filled from what is on record. Every other one is the business's
 * own and stays open, under the name it was given, until a person fills it.
 */
final class ContractPlaces
{
    public const OUR_NAME = 'our_name';

    public const OUR_NUMBER = 'our_number';

    public const OUR_ADDRESS = 'our_address';

    public const OUR_COUNTRY = 'our_country';

    public const OTHER_PARTY = 'other_party';

    public const VALUE = 'value';

    public const VALUE_BASIS = 'value_basis';

    public const STARTS_ON = 'starts_on';

    public const ENDS_ON = 'ends_on';

    public const GOVERNING_LAW = 'governing_law';

    public const RENEWAL = 'renewal';

    public const PREMISES = 'premises';

    /** What can be filled from what is on record: ours first, then the contract's. */
    public const KNOWN = [
        self::OUR_NAME, self::OUR_NUMBER, self::OUR_ADDRESS, self::OUR_COUNTRY,
        self::OTHER_PARTY, self::VALUE, self::VALUE_BASIS, self::STARTS_ON, self::ENDS_ON,
        self::GOVERNING_LAW, self::RENEWAL, self::PREMISES,
    ];

    public const LONGEST = 120;

    private const OPEN = '/\[([^\[\]\r\n]{1,'.self::LONGEST.'})\]/u';

    /** @return array{en: string, ar: string} */
    public static function called(string $key): array
    {
        return [
            'en' => (string) __('legal_contracts.places.'.$key, locale: 'en'),
            'ar' => (string) __('legal_contracts.places.'.$key, locale: 'ar'),
        ];
    }

    /** What a name in brackets stands for, in whichever language it was written, or null where it is the business's own. */
    public static function keyOf(string $name): ?string
    {
        $asked = self::plain($name);

        foreach (self::KNOWN as $key) {
            $called = self::called($key);

            if ($asked === self::plain($called['en']) || $asked === self::plain($called['ar'])) {
                return $key;
            }
        }

        return null;
    }

    /** @return list<string> every open place in a text, each name once, as it was first written */
    public static function in(?string $text): array
    {
        preg_match_all(self::OPEN, (string) $text, $found);
        $names = [];

        foreach ($found[1] as $name) {
            if (trim($name) !== '') {
                $names[self::plain($name)] ??= trim($name);
            }
        }

        return array_values($names);
    }

    /**
     * The text with places filled. One whose value is not given stays as it was.
     *
     * @param  array<string, string>  $values  by the plain form of the name
     */
    public static function put(?string $text, array $values): ?string
    {
        return $text === null ? null : preg_replace_callback(
            self::OPEN,
            static fn (array $found): string => $values[self::plain($found[1])] ?? $found[0],
            $text,
        );
    }

    /** One name for one place, however it is spelled or spaced. */
    public static function plain(string $name): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', Folded::text($name))));
    }

    /** A value that would read as another open place, so that it cannot. */
    public static function value(string $value): string
    {
        return trim(strtr($value, ['[' => '(', ']' => ')']));
    }
}
