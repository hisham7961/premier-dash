<?php

declare(strict_types=1);

namespace App\Domain\Legal\Packs\Research;

/** Whether words somebody says are in a text are in it. */
final class Passage
{
    /** A word or two is in every law and shows nothing. */
    public const SHORTEST = 20;

    /** Past this nobody can see which sentence is meant. */
    public const LONGEST = 1_500;

    /**
     * The passage as the text has it, or null where the text does not have it.
     *
     * Only the spaces and the ends of lines may differ, because a copied sentence loses those first. A
     * word that is not in the text is a word the authority did not write.
     */
    public static function asItStands(string $passage, string $text): ?string
    {
        $words = preg_split('/\s+/u', trim($passage), -1, PREG_SPLIT_NO_EMPTY);

        if ($words === false || $words === []) {
            return null;
        }

        $shape = implode('\s+', array_map(static fn (string $word): string => preg_quote($word, '/'), $words));

        return preg_match('/'.$shape.'/u', $text, $found) === 1 ? $found[0] : null;
    }
}
