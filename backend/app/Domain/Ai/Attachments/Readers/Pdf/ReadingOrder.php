<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments\Readers\Pdf;

/**
 * A line in the order it is read, out of its letters as they stand from the left.
 *
 * A page keeps no order of reading. An Arabic word lies on it with its last letter first from the left, a
 * figure or an English name inside the sentence the other way about. This undoes what the program did that
 * set the line: the words of the other direction are turned round where they stand, and then the line is.
 */
final class ReadingOrder
{
    /** How far apart two letters may stand, for letters of height one, before there is a space between them. */
    private const A_SPACE = 0.15;

    /** Farther than a space puts them, and two figures are in two columns and not one figure in two groups. */
    private const TWO_COLUMNS = 0.8;

    /** One letter drawn twice, to make it bold, stands nearer to itself than this. */
    private const ON_ITSELF = 0.1;

    private const FROM_THE_RIGHT = 'r';

    private const FROM_THE_LEFT = 'l';

    private const FIGURE = 'f';

    private const NEITHER = 'n';

    private const TURNED = ['(' => ')', ')' => '(', '[' => ']', ']' => '[', '{' => '}', '}' => '{', '<' => '>', '>' => '<', '«' => '»', '»' => '«'];

    /**
     * @param  list<array{0: float, 1: float, 2: string}>  $letters  where each begins, where it ends and what it is
     * @param  float  $height  of the letters
     * @param  bool  $arabic  whether the paragraph is one that is read from the right
     */
    public static function of(array $letters, float $height, bool $arabic): string
    {
        $says = self::spaced(self::together($letters, $height), $height);
        $known = [];
        $ways = [];

        foreach ($says as $one) {
            $ways[] = $known[$one] ??= self::way($one);
        }

        $depths = self::depths($says, $ways, $arabic);
        $order = array_keys($says);

        for ($depth = max([0, ...$depths]); $depth > 0; $depth--) {
            $order = self::turned($order, $depths, $depth);
        }

        $asDrawn = self::bracketsAreAsDrawn($says, $depths);

        return implode('', array_map(
            static fn (int $one): string => $asDrawn && $depths[$one] % 2 === 1 ? self::TURNED[$says[$one]] ?? $says[$one] : $says[$one],
            $order,
        ));
    }

    /**
     * How many letters of a line are written from the right, and how many from the left.
     *
     * @return array{0: int, 1: int}
     */
    public static function letters(string $line): array
    {
        $right = (int) preg_match_all('/(?=\p{L})[\p{Arabic}\p{Hebrew}\x{0640}]/u', $line);

        return [$right, (int) preg_match_all('/\p{L}/u', $line) - $right];
    }

    /**
     * From the left, with every vowel mark on the letter it stands over and no letter twice.
     *
     * @param  list<array{0: float, 1: float, 2: string}>  $letters
     * @return list<array{0: float, 1: float, 2: string}>
     */
    private static function together(array $letters, float $height): array
    {
        usort($letters, static fn (array $one, array $other): int => $one[0] <=> $other[0]);
        $kept = [];
        $marks = [];

        foreach ($letters as $letter) {
            $last = $kept[count($kept) - 1] ?? null;

            if (preg_match('/^\p{Mn}+$/u', $letter[2]) === 1) {
                $marks[] = [...$letter, count($kept)];
            } elseif ($last === null || $last[2] !== $letter[2] || self::ON_ITSELF * $height < $letter[0] - $last[0]) {
                $kept[] = $letter;
            }
        }

        foreach ($marks as [$from, $to, $mark, $beside]) {
            $nearest = null;
            $least = INF;

            for ($at = max(0, $beside - 3); $at < min(count($kept), $beside + 3); $at++) {
                // From the middle of the mark to the middle of the letter, and a space carries none.
                $away = trim($kept[$at][2]) === '' ? INF : abs(($from + $to) - ($kept[$at][0] + $kept[$at][1]));

                if ($away < $least) {
                    [$nearest, $least] = [$at, $away];
                }
            }

            if ($nearest !== null) {
                $kept[$nearest][2] .= $mark;
            }
        }

        return $kept;
    }

    /**
     * What each letter is, with a space where a gap on the page is one, and a new line between two figures of
     * two columns.
     *
     * @param  list<array{0: float, 1: float, 2: string}>  $letters
     * @return list<string>
     */
    public static function spaced(array $letters, float $height): array
    {
        $says = [];
        $end = null;
        $figure = null;

        foreach ($letters as [$from, $to, $letter]) {
            $blank = trim($letter) === '';

            if (! $blank && $figure !== null && $from - $figure > self::TWO_COLUMNS * $height && preg_match('/^\p{Nd}/u', $letter) === 1) {
                $says[] = "\n";
            } elseif (! $blank && $end !== null && $from - $end > self::A_SPACE * $height && trim($says[count($says) - 1] ?? '') !== '') {
                $says[] = ' ';
            }

            if ($letter !== '') {
                $says[] = $letter;
            }

            $end = $end === null ? $to : max($end, $to);
            $figure = $blank ? $figure : (preg_match('/\p{Nd}$/u', $letter) === 1 ? $to : null);
        }

        return $says;
    }

    private static function way(string $letter): string
    {
        return match (true) {
            preg_match('/(?=\p{L})[\p{Arabic}\p{Hebrew}\x{0640}]/u', $letter) === 1 => self::FROM_THE_RIGHT,
            preg_match('/\p{L}/u', $letter) === 1 => self::FROM_THE_LEFT,
            preg_match('/\p{Nd}/u', $letter) === 1 => self::FIGURE,
            default => self::NEITHER,
        };
    }

    /**
     * How often the direction changes to where each letter stands. An odd depth is read from the right, an even
     * one from the left.
     *
     * @param  list<string>  $says
     * @param  list<string>  $ways
     * @return list<int>
     */
    private static function depths(array $says, array $ways, bool $arabic): array
    {
        $count = count($says);
        $depths = array_fill(0, $count, $arabic ? 1 : 0);
        $ways = self::withTheirSigns($says, $ways);
        // The words of the other direction, with what stands between them.
        [$other, $depth] = $arabic ? [self::FROM_THE_LEFT, 2] : [self::FROM_THE_RIGHT, 1];
        $since = null;

        for ($at = 0; $at < $count; $at++) {
            $way = $ways[$at];

            if ($way === self::FIGURE && $arabic) {
                $depths[$at] = 2;
            }

            if ($way === $other || ($way === self::FIGURE && $since !== null && $arabic)) {
                for ($between = $since ?? $at; $between <= $at; $between++) {
                    $depths[$between] = $depth;
                }

                $since = $at + 1;
            } elseif ($way !== self::NEITHER && $way !== self::FIGURE) {
                $since = null;
            }
        }

        if ($arabic) {
            $depths = self::figuresThatGoOn($says, $ways, $depths);
        } else {
            foreach ($ways as $at => $way) {
                $depths[$at] = $way === self::FIGURE && $depths[$at] === 1 ? 2 : $depths[$at];
            }
        }

        return self::bracketsInPairs($says, $depths);
    }

    /**
     * What belongs to a figure and is read with it: the separators inside it, and a sign that stands at it.
     *
     * @param  list<string>  $says
     * @param  list<string>  $ways
     * @return list<string>
     */
    private static function withTheirSigns(array $says, array $ways): array
    {
        $european = static fn (int $at): bool => ($ways[$at] ?? null) === self::FIGURE && preg_match('/[0-9]/', $says[$at]) === 1;

        foreach ($says as $at => $one) {
            $inside = ($ways[$at - 1] ?? null) === self::FIGURE && ($ways[$at + 1] ?? null) === self::FIGURE;

            if (($inside && preg_match('~^[.,/:٫٬\x{00A0}]$~u', $one) === 1)
                || ($european($at - 1) && ($european($at + 1) ? preg_match('/^[-+%‰$€£#°]$/u', $one) : preg_match('/^[%‰$€£#°]$/u', $one)) === 1)
                // A sign that is written after its figure stands on the left of it only where the line put it there.
                || ($european($at + 1) && preg_match('/^[$€£#+]$/u', $one) === 1)) {
                $ways[$at] = self::FIGURE;
            }
        }

        return $ways;
    }

    /**
     * A figure that is one word with the letters behind it, as in "14-B", and a telephone number in groups, whose
     * sign stands before it only where somebody saw to it that it is read from the left.
     *
     * @param  list<string>  $says
     * @param  list<string>  $ways
     * @param  list<int>  $depths
     * @return list<int>
     */
    private static function figuresThatGoOn(array $says, array $ways, array $depths): array
    {
        $number = false;
        $first = array_search(' ', $says, true) ?: count($says);

        // The line ends on the left. A word that is broken there keeps its hyphen behind it.
        if ($first > 1 && $says[$first - 1] === '-' && $depths[$first - 2] === 2) {
            $depths[$first - 1] = 2;
        }

        for ($at = 1; $at + 1 < count($says); $at++) {
            $number = ($number || $says[$at - 1] === '+') && ($ways[$at] === self::FIGURE || $says[$at] === ' ');

            if ($ways[$at - 1] === self::FIGURE
                && (($number && $ways[$at + 1] === self::FIGURE)
                    || ($ways[$at + 1] === self::FROM_THE_LEFT && preg_match('~^[-/._]$~', $says[$at]) === 1))) {
                $depths[$at] = 2;
            }
        }

        return $depths;
    }

    /**
     * A bracket is where the one it goes with is.
     *
     * @param  list<string>  $says
     * @param  list<int>  $depths
     * @return list<int>
     */
    private static function bracketsInPairs(array $says, array $depths): array
    {
        $open = [];

        foreach ($says as $at => $one) {
            if (in_array($one, ['(', '[', '{'], true)) {
                $open[] = $at;
            } elseif (in_array($one, [')', ']', '}'], true) && $open !== [] && $says[$open[count($open) - 1]] === self::TURNED[$one]) {
                $first = array_pop($open);
                $depths[$first] = $depths[$at] = max($depths[$first], $depths[$at]);
            }
        }

        return $depths;
    }

    /**
     * Whether a bracket is given as it looks on the page, or as the one that is meant. Files do either. Drawn in
     * a line that is read from the right, the one that opens looks like the one that closes.
     *
     * @param  list<string>  $says
     * @param  list<int>  $depths
     */
    private static function bracketsAreAsDrawn(array $says, array $depths): bool
    {
        $drawn = 0;

        foreach ($says as $at => $one) {
            if (! isset(self::TURNED[$one]) || $depths[$at] % 2 === 0) {
                continue;
            }

            $holds = in_array($one, ['(', '[', '{', '<', '«'], true) ? 1 : -1;
            $inside = trim($says[$at + $holds] ?? '') !== '';
            $outside = trim($says[$at - $holds] ?? '') !== '';
            $drawn += ($inside ? 1 : 0) - ($outside ? 1 : 0);
        }

        return $drawn >= 0;
    }

    /**
     * Every stretch at a depth or deeper, turned round.
     *
     * @param  list<int>  $order
     * @param  list<int>  $depths
     * @return list<int>
     */
    private static function turned(array $order, array $depths, int $depth): array
    {
        $turned = [];
        $since = null;

        foreach ([...$order, null] as $at => $one) {
            if ($one !== null && $depths[$one] >= $depth) {
                $since ??= $at;

                continue;
            }

            for ($back = $at - 1; $since !== null && $back >= $since; $back--) {
                $turned[] = $order[$back];
            }

            $since = null;

            if ($one !== null) {
                $turned[] = $one;
            }
        }

        return $turned;
    }
}
