<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments\Recognition;

/**
 * One page out of the table of words Tesseract writes, with only the figures it was sure of.
 *
 * A wrong word on a page is seen by whoever reads it. A wrong figure looks like a right one, and here
 * figures become dates, amounts and numbers of licences. So a figure is given only where the engine was
 * sure of it, and everywhere else `[?]` says that one stands on the page.
 *
 * Figures in Arabic-Indic digits are never given. What Tesseract knows of Arabic holds two of these ten
 * signs, so it takes the others for something else, however sure it is, while the same page in Western
 * digits is read right.
 */
final readonly class TesseractPage
{
    /** In a hundred. Of 87 figures read right on the pages drawn for the trial 6 fell below this. */
    private const SURE = 70;

    /** The same on a page that also has Arabic-Indic digits, and there only away from Arabic words. */
    private const SURE_AMONG_BOTH = 90;

    /**
     * Over a whole page. What came out of pages read upside down was no language and stood between 36
     * and 53, and every page that was read at all stood at 68 or above.
     */
    private const NO_WORDS_BELOW = 60;

    private const ARABIC_INDIC = '/[\x{0660}-\x{0669}\x{06F0}-\x{06F9}]/u';

    /** The unseen signs of writing direction an engine puts around words. The page does not have them. */
    private const DIRECTION = '/[\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u';

    /** Only a separator, which belongs to the figures on both sides of it. */
    private const SEPARATOR = '/^[.,:\/\-\x{060C}\x{066B}\x{066C}]+$/u';

    public static function read(string $table): RecognisedPage
    {
        $lines = self::lines($table);
        $words = array_merge(...array_values($lines));

        if ($words === []) {
            return new RecognisedPage('');
        }

        $sure = (int) round(array_sum(array_column($words, 'sure')) / count($words));

        if ($sure < self::NO_WORDS_BELOW) {
            return new RecognisedPage('', $sure);
        }

        $bothKinds = array_filter($words, static fn (array $word): bool => preg_match(self::ARABIC_INDIC, $word['text']) === 1) !== [];
        $said = [];
        $leftOut = 0;

        foreach ($lines as $line) {
            $parts = [];

            foreach (self::together($line) as $group) {
                $uncertain = self::isUncertain($group, $line, $bothKinds);
                $parts[] = $uncertain ? RecognisedPage::LEFT_OUT : implode(' ', array_column($group, 'text'));
                $leftOut += $uncertain ? 1 : 0;
            }

            $said[] = implode(' ', $parts);
        }

        return new RecognisedPage(implode("\n", $said), $sure, $leftOut, arabicDigits: $bothKinds);
    }

    /**
     * The words, line by line in the order the engine reads them.
     *
     * @return array<string, non-empty-list<array{text: string, sure: float, from: int, to: int, height: int}>>
     */
    private static function lines(string $table): array
    {
        $lines = [];

        foreach (explode("\n", $table) as $row) {
            // Level, page, block, paragraph, line, word, left, top, width, height, certainty, text.
            $cells = explode("\t", rtrim($row, "\r"), 12);

            if (count($cells) < 12 || $cells[0] !== '5') {
                continue;
            }

            $text = trim(preg_replace(self::DIRECTION, '', $cells[11]) ?? '');

            if ($text !== '') {
                $lines[$cells[2].'.'.$cells[3].'.'.$cells[4]][] = [
                    'text' => $text,
                    'sure' => (float) $cells[10],
                    'from' => (int) $cells[6],
                    'to' => (int) $cells[6] + (int) $cells[8],
                    'height' => (int) $cells[9],
                ];
            }
        }

        return $lines;
    }

    /**
     * Words one by one, and a figure with the figures and separators that stand close to it as one.
     *
     * The engine may take a number apart. Half a number with the other half left out would be a number
     * nobody wrote.
     *
     * @param  non-empty-list<array{text: string, sure: float, from: int, to: int, height: int}>  $line
     * @return list<non-empty-list<array{text: string, sure: float, from: int, to: int, height: int}>>
     */
    private static function together(array $line): array
    {
        $groups = [];
        $before = null;

        foreach ($line as $word) {
            $close = $before !== null && self::isOfAFigure($before) && self::isOfAFigure($word)
                // Whichever way the line runs. Two columns of a table are further apart than a line is high.
                && max($before['from'], $word['from']) - min($before['to'], $word['to']) <= max($before['height'], $word['height']);

            if ($close) {
                $groups[count($groups) - 1][] = $word;
            } else {
                $groups[] = [$word];
            }

            $before = $word;
        }

        return $groups;
    }

    /** @param  array{text: string, ...}  $word */
    private static function isOfAFigure(array $word): bool
    {
        return preg_match('/\p{N}/u', $word['text']) === 1 || preg_match(self::SEPARATOR, $word['text']) === 1;
    }

    /**
     * @param  non-empty-list<array{text: string, sure: float, from: int, to: int, ...}>  $group
     * @param  non-empty-list<array{text: string, from: int, to: int, ...}>  $line  the line it stands on
     * @param  bool  $bothKinds  whether the page has Arabic-Indic digits
     */
    private static function isUncertain(array $group, array $line, bool $bothKinds): bool
    {
        $needed = $bothKinds ? self::SURE_AMONG_BOTH : self::SURE;
        $figures = array_filter($group, static fn (array $word): bool => preg_match('/\p{N}/u', $word['text']) === 1);

        foreach ($figures as $word) {
            if ($word['sure'] < $needed || preg_match(self::ARABIC_INDIC, $word['text']) === 1) {
                return true;
            }
        }

        // Nobody writes both kinds beside Arabic words, so what looks like a 7 there is one of the others.
        return $bothKinds && $figures !== [] && self::isBesideArabic($group, $line);
    }

    /**
     * Whether the nearest word on the line is an Arabic one. A line may run through two columns, one in
     * each language.
     *
     * @param  non-empty-list<array{text: string, from: int, to: int, ...}>  $group
     * @param  non-empty-list<array{text: string, from: int, to: int, ...}>  $line
     */
    private static function isBesideArabic(array $group, array $line): bool
    {
        [$from, $to] = [min(array_column($group, 'from')), max(array_column($group, 'to'))];
        $apart = [];

        foreach ($line as $at => $word) {
            if (preg_match('/^\P{N}*\p{L}\P{N}*$/u', $word['text']) === 1) {
                $apart[$at] = max($from, $word['from']) - min($to, $word['to']);
            }
        }

        return $apart !== [] && preg_match('/\p{Arabic}/u', $line[array_search(min($apart), $apart, true)]['text']) === 1;
    }
}
