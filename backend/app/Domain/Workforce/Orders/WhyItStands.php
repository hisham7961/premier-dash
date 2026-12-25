<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Orders;

/** Why work stands where it does, in words. The reason is a key of the piece that gave it, and each piece has its own words. */
final class WhyItStands
{
    /** Where a reason may have its words, the nearest first. */
    private const WORDS = ['workforce_board', 'workforce_work', 'workforce_skills', 'workforce_chief', 'workforce_cost', 'workforce_gov', 'workforce_quality', 'workforce_ops'];

    public static function said(string $reason, string $locale): ?string
    {
        $reason = explode(':', $reason)[0];

        foreach (self::WORDS as $words) {
            $key = $words.'.why.'.$reason;

            if (trans()->has($key, $locale, false) && is_string($said = trans()->get($key, [], $locale, false))) {
                return $said;
            }
        }

        return null;
    }
}
