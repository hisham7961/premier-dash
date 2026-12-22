<?php

declare(strict_types=1);

namespace Tests\Support;

/** Whether a piece of SQL says "or" where the conditions around it can hear it. */
final class OpenOr
{
    public static function in(string $sql): bool
    {
        // What is quoted is not a word, and what is in brackets or in a CASE is read on its own.
        $open = (string) preg_replace('/\'(?:[^\']|\'\')*\'|"[^"]*"/', '', $sql);

        do {
            $before = $open;
            $open = (string) preg_replace(['/\([^()]*\)/', '/\bcase\b(?:(?!\bcase\b|\bend\b).)*\bend\b/is'], '', $open);
        } while ($open !== $before);

        return preg_match('/\bor\b/i', $open) === 1;
    }
}
