<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Discovery;

use Illuminate\Support\Facades\Lang;

/** The public words for each kind of thing, and the names of places. They say nothing about the company that asks. */
final class Vocabulary
{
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
