<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring;

use App\Domain\Legal\SourceDigest;

/**
 * Two texts side by side, article by article, with only what differs.
 *
 * Kept with the change it explains rather than worked out again on every read: the person who decides
 * and the person who asks later why it was decided must have been looking at the same thing.
 *
 * It says where the words differ and never what the difference means.
 */
final class TextComparison
{
    /** Past these, the answer says it is shortened. Both texts are kept whole beside it. */
    private const MOST_PASSAGES = 200;

    private const LONGEST_PASSAGE = 6000;

    /** Word by word is quadratic, and past this a reader is better served by the two passages. */
    private const MOST_WORDS = 700;

    private const HEADING = '/^\s*(?:'
        .'(?:article|section|clause|chapter|part|schedule|annex|art\.|sec\.)\s+'
        .'(?:\p{N}[\p{L}\p{N}.()\/-]*|(?-i:[IVXLC]+|[A-Z])(?=\W|$)|(?:one|two|three|four|five|six|seven|eight|nine|ten|first|second|third|fourth|fifth|sixth|seventh|eighth|ninth|tenth)\b)'
        .'(?:\s+(?:bis|ter|quater|quinquies)\b)?'
        .'|(?:المادة|مادة|البند|بند|الفصل|الباب|القسم|الملحق|ملحق|الجزء)\s+\(?(?:\p{N}[\p{N}.()\/-]*|ال\p{L}+(?:\s+عشرة?)?)\)?(?:\s+مكررا?ً?)?'
        .'|\d{1,3}(?:\.\d{1,3})*[.)-]'
        .')(?=\s|:|$)/iu';

    /**
     * @return array{unit: string, passages: list<array<string, mixed>>, changed: int, added: int,
     *               removed: int, same: int, shortened: bool}
     */
    public static function between(?string $before, ?string $after): array
    {
        if ($before === null || $after === null) {
            return ['unit' => 'digests', 'passages' => [], 'changed' => 0, 'added' => 0, 'removed' => 0, 'same' => 0, 'shortened' => false];
        }

        [$old, $oldHasArticles] = self::passagesOf($before);
        [$new, $newHasArticles] = self::passagesOf($after);
        $byArticle = $oldHasArticles && $newHasArticles;

        $found = [];
        $same = 0;
        $shortened = false;

        foreach (self::pairs($old, $new, $byArticle) as [$left, $right]) {
            if ($left !== null && $right !== null && ! SourceDigest::differsMeaningfully($left['words'], $right['words'])) {
                $same++;

                continue;
            }

            $kind = match (true) {
                $left === null => 'added',
                $right === null => 'removed',
                default => 'changed',
            };

            $found[] = [
                'kind' => $kind,
                'label' => $right['label'] ?? $left['label'] ?? null,
                'before' => self::cut($left['words'] ?? null, $shortened),
                'after' => self::cut($right['words'] ?? null, $shortened),
                'parts' => $kind === 'changed' ? self::words($left['words'], $right['words']) : [],
            ];
        }

        $count = array_count_values(array_column($found, 'kind'));

        return [
            'unit' => $byArticle ? 'articles' : 'paragraphs',
            'passages' => array_slice($found, 0, self::MOST_PASSAGES),
            'changed' => $count['changed'] ?? 0,
            'added' => $count['added'] ?? 0,
            'removed' => $count['removed'] ?? 0,
            'same' => $same,
            'shortened' => $shortened || count($found) > self::MOST_PASSAGES,
        ];
    }

    /**
     * @return array{0: list<array{label: ?string, words: string}>, 1: bool}
     */
    private static function passagesOf(string $text): array
    {
        $articles = [];
        $label = null;
        $lines = [];
        $close = static function () use (&$articles, &$label, &$lines): void {
            $words = trim(implode("\n", $lines));

            if ($words !== '') {
                $articles[] = ['label' => $label, 'words' => $words];
            }

            $lines = [];
        };

        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            if (preg_match(self::HEADING, $line, $heading) === 1) {
                $close();
                $label = trim((string) preg_replace('/\s+/u', ' ', $heading[0]), " \t:-");
            }

            $lines[] = $line;
        }

        $close();

        if (count(array_filter(array_column($articles, 'label'))) >= 1) {
            return [$articles, true];
        }

        $paragraphs = preg_split('/\R\s*\R|\R/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return [array_map(static fn (string $words): array => ['label' => null, 'words' => trim($words)], $paragraphs), false];
    }

    /**
     * Which passage of one text answers to which of the other.
     *
     * By the article's own number where both texts have them, because an article inserted near the top
     * must not read as every article below it having changed. Otherwise by the longest run of passages
     * the two share, in order.
     *
     * @param  list<array{label: ?string, words: string}>  $old
     * @param  list<array{label: ?string, words: string}>  $new
     * @return list<array{0: ?array{label: ?string, words: string}, 1: ?array{label: ?string, words: string}}>
     */
    private static function pairs(array $old, array $new, bool $byArticle): array
    {
        $keysOf = static function (array $passages) use ($byArticle): array {
            $seen = [];

            return array_map(static function (array $passage) use (&$seen, $byArticle): string {
                $key = $byArticle && $passage['label'] !== null
                    ? 'a:'.SourceDigest::normalise($passage['label'])
                    : 'w:'.SourceDigest::normalised($passage['words']);
                $seen[$key] = ($seen[$key] ?? 0) + 1;

                return $key.'#'.$seen[$key];
            }, $passages);
        };

        $oldKeys = $keysOf($old);
        $newKeys = $keysOf($new);
        $pairs = [];

        foreach (self::steps($oldKeys, $newKeys) as [$i, $j]) {
            $pairs[] = [$i === null ? null : $old[$i], $j === null ? null : $new[$j]];
        }

        return $byArticle ? $pairs : self::joinNeighbours($pairs);
    }

    /**
     * A paragraph taken out where another was put in is that paragraph changed.
     *
     * @param  list<array{0: ?array{label: ?string, words: string}, 1: ?array{label: ?string, words: string}}>  $pairs
     * @return list<array{0: ?array{label: ?string, words: string}, 1: ?array{label: ?string, words: string}}>
     */
    private static function joinNeighbours(array $pairs): array
    {
        $out = [];
        $gone = [];
        $came = [];
        $flush = static function () use (&$out, &$gone, &$came): void {
            for ($i = 0; $i < max(count($gone), count($came)); $i++) {
                $out[] = [$gone[$i] ?? null, $came[$i] ?? null];
            }

            $gone = $came = [];
        };

        foreach ($pairs as [$left, $right]) {
            if ($left !== null && $right !== null) {
                $flush();
                $out[] = [$left, $right];
            } elseif ($left !== null) {
                $gone[] = $left;
            } else {
                $came[] = $right;
            }
        }

        $flush();

        return $out;
    }

    /** @return list<array{do: string, words: string}> */
    private static function words(string $before, string $after): array
    {
        $old = preg_split('/\s+/u', trim($before), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $new = preg_split('/\s+/u', trim($after), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if (count($old) > self::MOST_WORDS || count($new) > self::MOST_WORDS) {
            return [];
        }

        $plain = static fn (string $word): string => SourceDigest::normalise($word);
        $parts = [];

        foreach (self::steps(array_map($plain, $old), array_map($plain, $new)) as [$i, $j]) {
            $do = $i === null ? 'added' : ($j === null ? 'removed' : 'same');
            $word = $j === null ? $old[$i] : $new[$j];
            $last = count($parts) - 1;

            if ($last >= 0 && $parts[$last]['do'] === $do) {
                $parts[$last]['words'] .= ' '.$word;
            } else {
                $parts[] = ['do' => $do, 'words' => $word];
            }
        }

        return $parts;
    }

    /**
     * The shortest way from one list to the other: kept together, taken out, put in.
     *
     * @param  list<string>  $old
     * @param  list<string>  $new
     * @return list<array{0: ?int, 1: ?int}>
     */
    private static function steps(array $old, array $new): array
    {
        $m = count($old);
        $n = count($new);

        // The ends two versions share are most of both, and leaving them out keeps the table small.
        $head = 0;
        while ($head < $m && $head < $n && $old[$head] === $new[$head]) {
            $head++;
        }

        $tail = 0;
        while ($tail < $m - $head && $tail < $n - $head && $old[$m - 1 - $tail] === $new[$n - 1 - $tail]) {
            $tail++;
        }

        $rows = $m - $head - $tail;
        $columns = $n - $head - $tail;
        $steps = [];

        for ($i = 0; $i < $head; $i++) {
            $steps[] = [$i, $i];
        }

        if ($rows * $columns > 4_000_000) {
            // Two long texts with nothing in common in the middle. Said as one block out and one in.
            for ($i = 0; $i < $rows; $i++) {
                $steps[] = [$head + $i, null];
            }
            for ($j = 0; $j < $columns; $j++) {
                $steps[] = [null, $head + $j];
            }
        } else {
            $length = array_fill(0, $rows + 1, array_fill(0, $columns + 1, 0));

            for ($i = $rows - 1; $i >= 0; $i--) {
                for ($j = $columns - 1; $j >= 0; $j--) {
                    $length[$i][$j] = $old[$head + $i] === $new[$head + $j]
                        ? $length[$i + 1][$j + 1] + 1
                        : max($length[$i + 1][$j], $length[$i][$j + 1]);
                }
            }

            $i = $j = 0;

            while ($i < $rows || $j < $columns) {
                if ($i < $rows && $j < $columns && $old[$head + $i] === $new[$head + $j]) {
                    $steps[] = [$head + $i++, $head + $j++];
                } elseif ($j >= $columns || ($i < $rows && $length[$i + 1][$j] >= $length[$i][$j + 1])) {
                    $steps[] = [$head + $i++, null];
                } else {
                    $steps[] = [null, $head + $j++];
                }
            }
        }

        for ($i = 0; $i < $tail; $i++) {
            $steps[] = [$m - $tail + $i, $n - $tail + $i];
        }

        return $steps;
    }

    private static function cut(?string $words, bool &$shortened): ?string
    {
        if ($words === null || mb_strlen($words) <= self::LONGEST_PASSAGE) {
            return $words;
        }

        $shortened = true;

        return mb_substr($words, 0, self::LONGEST_PASSAGE);
    }
}
