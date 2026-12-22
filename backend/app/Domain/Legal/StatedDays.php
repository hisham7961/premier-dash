<?php

declare(strict_types=1);

namespace App\Domain\Legal;

/** A length somebody typed, in whole days, or nothing where it is not one. */
final class StatedDays
{
    /** A hundred years. Nothing a source says about a company takes longer. */
    private const LONGEST = 36525;

    public static function of(mixed $given): ?int
    {
        $days = is_string($given) || is_int($given)
            ? filter_var($given, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => self::LONGEST]])
            : false;

        return $days === false ? null : $days;
    }
}
