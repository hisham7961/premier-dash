<?php

declare(strict_types=1);

namespace App\Domain\Legal\Officer;

use App\Domain\Legal\Filings\FilingWords;
use App\Domain\Legal\LegalRegistrationKind;

/** What the officer's own codes are called, in both languages. */
final class OfficerWords
{
    /** @return array{code: string, en: string, ar: string} */
    public static function of(string $group, string $code): array
    {
        return ['code' => $code, 'en' => self::plain($group.'.'.$code, 'en'), 'ar' => self::plain($group.'.'.$code, 'ar')];
    }

    /**
     * @param  list<string>  $codes
     * @return list<array{code: string, en: string, ar: string}>
     */
    public static function all(string $group, array $codes): array
    {
        return array_map(static fn (string $code): array => self::of($group, $code), $codes);
    }

    public static function plain(string $key, string $locale): string
    {
        return (string) __('officer.'.$key, [], $locale);
    }

    /**
     * A kind of registration by its name, or as it was written where nobody has named it here.
     *
     * What the officer writes is written once and read by everybody who may open the legal centre, so one
     * with a tax authority is called that. Which tax it is for is read on the company's own file by whoever may.
     */
    public static function registration(?string $kind, string $locale): string
    {
        if ($kind === null) {
            return self::plain('nothing_stated', $locale);
        }

        if (LegalRegistrationKind::isTax($kind)) {
            return (string) __('legal_entities.a_tax_registration', [], $locale);
        }

        $key = 'legal_entities.registration_kinds.'.$kind;
        $name = (string) __($key, [], $locale);

        return $name === $key ? str_replace('_', ' ', $kind) : $name;
    }

    /**
     * Why something was not done.
     *
     * A filing or an approval that was refused is refused in the words of its own register. A code
     * nobody has words for is said as what it is, a refusal with its code beside it, and never as
     * nothing.
     *
     * @return array{code: string, en: string, ar: string}
     */
    public static function why(string $code): array
    {
        // What comes after a colon is for a developer, and the sentence is about what comes before it.
        $short = explode(':', $code)[0];
        $own = 'officer.problems.'.$short;

        if (__($own, [], 'en') !== $own) {
            return ['code' => $code] + self::of('problems', $short);
        }

        if (FilingWords::has($code)) {
            $said = FilingWords::say([$code])[0];

            return ['code' => $code, 'en' => (string) $said['message'], 'ar' => (string) $said['message_ar']];
        }

        return ['code' => $code] + self::of('problems', 'refused_by_its_register');
    }
}
