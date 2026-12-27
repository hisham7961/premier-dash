<?php

declare(strict_types=1);

namespace App\Domain\Connect\Life;

use App\Domain\Connect\Build\LooksLikeAKey;

/** Why somebody did something to an account, in their own words. It is kept for good, so a key pasted into it by mistake is turned away. */
final class Reason
{
    public const MOST = 300;

    public static function of(string $told): string
    {
        $told = trim($told);
        $told !== '' || throw NotSo::because('reason_missing');
        mb_strlen($told) <= self::MOST || throw NotSo::because('reason_too_long');
        LooksLikeAKey::inText($told) && throw NotSo::because('key_in_reason');

        return $told;
    }
}
