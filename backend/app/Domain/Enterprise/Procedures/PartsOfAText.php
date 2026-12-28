<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Procedures;

use App\Domain\Support\Reading\Folded;

/**
 * A long text cut where it is cut by itself, at its headings and paragraphs, so that of a paper of two hundred pages the
 * passage that answers is told and not its beginning.
 */
final class PartsOfAText
{
    /** So many letters are one passage, and a paragraph that is longer is cut at a sentence. */
    public const LETTERS = 1_200;

    /** A line this short that ends in no full stop is a heading. */
    private const HEADING = 90;

    /** @return list<array{heading: ?string, text: string}> in their order, together the whole text */
    public static function of(string $text): array
    {
        $its = [];
        $heading = null;
        $open = '';
        $close = static function () use (&$its, &$open, &$heading): void {
            trim($open) === '' || $its[] = ['heading' => $heading, 'text' => trim($open)];
            $open = '';
        };

        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $line = trim($line);

            if (self::isHeading($line)) {
                $close();
                $heading = trim($line, "# \t");
            }

            foreach (self::cut($line) as $piece) {
                if (mb_strlen($open) + mb_strlen($piece) > self::LETTERS) {
                    $close();
                }

                $open .= $piece."\n";
            }
        }

        $close();

        return $its;
    }

    /**
     * The passages in which most of what is asked is met, best first.
     *
     * @param  list<string>  $words  folded
     * @return list<array{heading: ?string, text: string, met: int}>
     */
    public static function meeting(string $text, array $words, int $most = 1): array
    {
        $its = [];

        foreach (self::of($text) as $at => $one) {
            $met = self::met($words, self::folded($one['heading'].' '.$one['text']));

            if ($met > 0) {
                $its[] = $one + ['met' => $met, 'at' => $at];
            }
        }

        usort($its, static fn (array $a, array $b): int => [$b['met'], $a['at']] <=> [$a['met'], $b['at']]);

        return array_map(static fn (array $one): array => ['heading' => $one['heading'], 'text' => $one['text'], 'met' => $one['met']], array_slice($its, 0, $most));
    }

    /** What is searched in: letters and numbers in one spelling, a space before each word. */
    public static function folded(string $text): string
    {
        return ' '.trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower(Folded::text($text)))).' ';
    }

    /**
     * How many of the words are met at the beginning of one, with or without the article.
     *
     * @param  list<string>  $words
     */
    public static function met(array $words, string $line): int
    {
        return count(array_filter($words, static fn (string $word): bool => preg_match('/ (?:[وفبك]?ال|لل|[وفبلك])?'.preg_quote($word, '/').'/u', $line) === 1));
    }

    private static function isHeading(string $line): bool
    {
        return $line !== '' && (str_starts_with($line, '#') || (mb_strlen($line) <= self::HEADING && preg_match('/^(?:\d+(?:\.\d+)*[.)]?\s|(?:chapter|section|part|article|annex|المادة|الباب|الفصل|القسم|الملحق)\b)/iu', $line) === 1 && preg_match('/[.;،,؛]$/u', $line) !== 1));
    }

    /** @return list<string> */
    private static function cut(string $line): array
    {
        $pieces = [];

        while (mb_strlen($line) > self::LETTERS) {
            $first = mb_substr($line, 0, self::LETTERS);
            $end = max(array_map(static fn (string $stop): int => (int) mb_strrpos($first, $stop), ['. ', '؟ ', '? ', '! ', '؛ ', '; ']));
            $end = $end > self::LETTERS / 3 ? $end + 1 : ((int) mb_strrpos($first, ' ') ?: self::LETTERS);
            $pieces[] = trim(mb_substr($line, 0, $end));
            $line = trim(mb_substr($line, $end));
        }

        return [...$pieces, $line];
    }
}
