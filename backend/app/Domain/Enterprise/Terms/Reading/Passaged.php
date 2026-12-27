<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Terms\Reading;

use App\Domain\Legal\Documents\Reading\Passages;
use App\Models\EnterpriseTerm;
use App\Models\LegalDocumentExtraction;

/** The sentences of a reading with their places, and the words of a place. The words are kept in the reading alone. */
final class Passaged
{
    /** @return list<Place> */
    public static function of(LegalDocumentExtraction $reading): array
    {
        $text = (string) $reading->text;
        [$places, $from] = [[], 0];

        foreach (Passages::sentences($text, (bool) $reading->paged) as $one) {
            // A long one is cut there and ends in dots that are not in the paper.
            $words = mb_strlen($one->words) >= Passages::LONGEST && str_ends_with($one->words, '…') ? mb_substr($one->words, 0, -1) : $one->words;
            $at = mb_strpos($text, $words, $from);

            if ($at === false) {
                continue;
            }

            $places[] = new Place($words, $at, mb_strlen($words), $one->line, $one->page, $one->section);
            $from = $at + mb_strlen($words);
        }

        return $places;
    }

    /** The words a term rests on, or null where the reading was given away since or says something else there. */
    public static function wordsOf(EnterpriseTerm $term): ?string
    {
        $text = $term->reading?->text;
        $words = $text === null ? null : mb_substr($text, $term->passage_at, $term->passage_long);

        return $words !== null && hash_equals(trim($term->passage_sha256), hash('sha256', $words)) ? $words : null;
    }
}
