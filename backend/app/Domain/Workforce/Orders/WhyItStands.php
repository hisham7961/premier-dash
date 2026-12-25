<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Orders;

use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Workforce\Skills\Told;

/** Why work stands where it does, in words. The reason is a key of the piece that gave it, and each piece has its own words. */
final class WhyItStands
{
    /** Where a reason may have its words, the nearest first. */
    private const WORDS = ['workforce_board', 'workforce_work', 'workforce_talk', 'workforce_skills', 'workforce_chief', 'workforce_cost', 'workforce_gov', 'workforce_quality', 'workforce_ops'];

    public static function said(string $reason, string $locale): ?string
    {
        $key = explode(':', $reason)[0];

        foreach (self::WORDS as $words) {
            // A reason of a skill may name what it is about, a day or a right.
            $said = $words === 'workforce_skills' ? (Told::why($reason)[$locale] ?? null) : null;

            if ($said !== null || (trans()->has($words.'.why.'.$key, $locale, false) && is_string($said = trans()->get($words.'.why.'.$key, [], $locale, false)))) {
                return $said;
            }
        }

        // Why a figure is missing, as every page of the figures says it.
        $said = Unavailable::describe($key)[$locale] ?? null;

        return $said === (Unavailable::describe('')[$locale] ?? null) ? null : $said;
    }
}
