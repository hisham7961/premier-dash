<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Discovery;

use App\Domain\Strategy\Profile\Facts\CountryCodes;
use App\Domain\Support\Reading\NameInText;
use Illuminate\Support\Facades\Lang;

/** The public words for each kind of thing, and the names of places. They say nothing about the company that asks. */
final class Vocabulary
{
    /** What people call a country beside its own name. */
    private const ALSO_CALLED = [
        'SA' => ['Saudi', 'KSA', 'السعودية'], 'AE' => ['Emirates', 'UAE', 'الإمارات'], 'GB' => ['UK', 'Britain', 'England', 'بريطانيا'], 'US' => ['USA', 'America', 'أمريكا'], 'OM' => ['سلطنة عمان'], 'TR' => ['Turkey', 'تركيا'],
    ];

    /** @var list<string>|null */
    private static ?array $everyWord = null;

    /** @return list<string> what is put beside an activity to look for this kind, the best first */
    public static function askingFor(string $kind, string $language): array
    {
        return self::lines('ask.'.$kind, $language);
    }

    /** @return list<string> words by which a page shows that it is of this kind */
    public static function signsOf(string $kind): array
    {
        return [...self::lines('signs.'.$kind, 'en'), ...self::lines('signs.'.$kind, 'ar')];
    }

    public static function place(string $country, string $language): string
    {
        return \Locale::getDisplayRegion('-'.$country, $language) ?: $country;
    }

    /** @return list<string> every way a country is spoken of, as `NameInText` folds it */
    public static function namesOfPlace(string $country): array
    {
        return array_values(array_unique(array_map(NameInText::folded(...), [self::place($country, 'en'), self::place($country, 'ar'), ...self::ALSO_CALLED[$country] ?? []])));
    }

    /** @return list<string> the words above and the names of places, one by one as `NameInText` folds them */
    public static function everyWord(): array
    {
        if (self::$everyWord !== null) {
            return self::$everyWord;
        }

        $lines = [];

        foreach (['en', 'ar'] as $language) {
            foreach (['ask', 'signs'] as $group) {
                $said = Lang::get('strategy_look.vocabulary.'.$group, [], $language, false);
                $lines = [...$lines, ...is_array($said) ? array_merge(...array_values($said)) : []];
            }
        }

        foreach (range('A', 'Z') as $first) {
            foreach (range('A', 'Z') as $second) {
                $lines = CountryCodes::known($first.$second) ? [...$lines, ...self::namesOfPlace($first.$second)] : $lines;
            }
        }

        return self::$everyWord = array_values(array_unique(explode(' ', NameInText::folded(implode(' ', $lines)))));
    }

    public static function knows(AskedWord $word): bool
    {
        if ($word->from === AskedWord::PLACE) {
            return $word->key !== null && in_array($word->text, [self::place($word->key, 'ar'), self::place($word->key, 'en')], true);
        }

        foreach (AimKind::ALL as $kind) {
            if (in_array($word->text, [...self::askingFor($kind, 'en'), ...self::askingFor($kind, 'ar')], true)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private static function lines(string $key, string $language): array
    {
        $lines = Lang::get('strategy_look.vocabulary.'.$key, [], $language, false);

        return is_array($lines) ? array_values($lines) : [];
    }
}
