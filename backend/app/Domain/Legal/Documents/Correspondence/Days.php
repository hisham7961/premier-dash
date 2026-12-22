<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents\Correspondence;

/** A number of days in words, in the form each language counts them in. */
final class Days
{
    public static function en(int $days): string
    {
        return $days === 1 ? '1 day' : $days.' days';
    }

    public static function ar(int $days): string
    {
        $tail = $days % 100;

        return match (true) {
            $days === 1 => 'يوم واحد',
            $days === 2 => 'يومان',
            $tail >= 3 && $tail <= 10 => $days.' أيام',
            $tail >= 11 => $days.' يوماً',
            default => $days.' يوم',
        };
    }
}
