<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Process;

/**
 * What goes together with cases that take longer. It is never told as the cause: two things that come together may have a
 * third behind them, and which of them this is, only a trial shows.
 *
 * Laid beside each other are the cases with something and those without it. What nearly always comes with it as well is
 * named, because the two cannot be told apart then.
 */
final class Causes
{
    /** On each side, and otherwise nothing is said. */
    public const LEAST = 20;

    /** From this share of cases on, out of 100, two things are not told apart. */
    private const TOGETHER = 80;

    /** So many times as long in the middle, or it is not worth a question. */
    private const WORTH = '1.2';

    private const MOST = 8;

    /**
     * @param  list<array{int, int}>  $cases  how long, and the bits of what was true of it
     * @param  array<int, string>  $traits  by bit
     * @return list<array{trait: string, with: int, without: int, median_with: int, median_without: int, comes_with: list<string>, share_of_long: int}>
     */
    public static function among(array $cases, array $traits): array
    {
        $found = [];
        $long = Middle::mostlyUnder(array_column($cases, 0));

        foreach ($traits as $bit => $trait) {
            [$with, $without, $longWith, $longAll] = [[], [], 0, 0];

            foreach ($cases as [$took, $marks]) {
                $has = ($marks >> $bit & 1) === 1;
                $has ? $with[] = $took : $without[] = $took;
                $took >= $long && $longAll++;
                $took >= $long && $has && $longWith++;
            }

            if (count($with) < self::LEAST || count($without) < self::LEAST) {
                continue;
            }

            [$one, $other] = [(int) Middle::of($with), (int) Middle::of($without)];

            if (bccomp((string) $one, bcmul((string) $other, self::WORTH, 4), 4) < 0 || $one <= $other) {
                continue;
            }

            $found[] = ['trait' => $trait, 'with' => count($with), 'without' => count($without), 'median_with' => $one, 'median_without' => $other, 'comes_with' => self::comesWith($cases, $traits, $bit), 'share_of_long' => $longAll === 0 ? 0 : intdiv($longWith * 100, $longAll)];
        }

        usort($found, static fn (array $one, array $other): int => [($other['median_with'] - $other['median_without']) * $other['with'], $one['trait']] <=> [($one['median_with'] - $one['median_without']) * $one['with'], $other['trait']]);

        return array_slice($found, 0, self::MOST);
    }

    /**
     * What is there in most cases with it and in few without it, so that either could be behind the time.
     *
     * @param  list<array{int, int}>  $cases
     * @param  array<int, string>  $traits
     * @return list<string>
     */
    private static function comesWith(array $cases, array $traits, int $bit): array
    {
        $found = [];

        foreach ($traits as $other => $name) {
            if ($other === $bit) {
                continue;
            }

            [$both, $one, $two] = [0, 0, 0];

            foreach ($cases as [, $marks]) {
                $has = $marks >> $bit & 1;
                $is = $marks >> $other & 1;
                $one += $has;
                $two += $is;
                $both += $has & $is;
            }

            // Nearly always beside it, both ways round: what every case has tells nothing.
            if ($both * 100 >= $one * self::TOGETHER && $both * 100 >= $two * self::TOGETHER) {
                $found[] = $name;
            }
        }

        return $found;
    }
}
