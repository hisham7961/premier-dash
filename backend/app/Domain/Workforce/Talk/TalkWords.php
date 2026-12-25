<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Talk;

/** Sentences of this piece in both languages, and those of the others for a reason that came from there. */
final class TalkWords
{
    /**
     * @param  array<string, int|string>  $with
     * @return array{en: string, ar: string}
     */
    public static function say(string $key, array $with = []): array
    {
        return ['en' => (string) __('workforce_talk.'.$key, $with, 'en'), 'ar' => (string) __('workforce_talk.'.$key, $with, 'ar')];
    }

    /** @return array{code: string, en: string, ar: string} why something was refused, by whichever piece refused it */
    public static function both(string $code): array
    {
        $bare = explode(':', $code)[0];

        foreach (['workforce_talk.problems.', 'workforce_board.problems.', 'workforce_gov.why.', 'workforce_skills.why.', 'workforce_work.why.', 'workforce_cost.why.', 'workforce_staff.problems.'] as $words) {
            if (trans()->has($words.$bare, 'en', false) && is_string($en = trans()->get($words.$bare, [], 'en', false))) {
                return ['code' => $code, 'en' => $en, 'ar' => (string) trans()->get($words.$bare, [], 'ar', false)];
            }
        }

        return ['code' => $code] + self::say('problems.something_else');
    }
}
