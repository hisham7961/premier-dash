<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments\Readers\Pdf;

/** One line on a page: what stands beside each other on it, and which way it is read. */
final class PageLine
{
    /** Marks that steer the direction and take no room. What they did to the line is done. */
    private const UNSEEN = '/[\x{200B}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{FEFF}]/u';

    /** How many lines above and below are asked which way a line in two languages is read. */
    private const AROUND = 2;

    /** @var list<list<array{0: float, 1: float, 2: string}>> the pieces in the order they were drawn, each with its letters */
    private array $pieces = [];

    private float $from = INF;

    private float $to = -INF;

    private float $height;

    /** @param  array{float, float, float, float}  $at  which way it lies, how far across the page, and how high its letters are */
    public function __construct(private readonly array $at)
    {
        $this->height = $at[3];
    }

    /** @param  array{float, float, float, float}  $at */
    public function goesOnWith(float $from, float $to, array $at, float $beside, float $raised): bool
    {
        $height = max($this->height, $at[3]);

        return $this->at[0] * $at[0] + $this->at[1] * $at[1] > 0.99
            && abs($this->at[2] - $at[2]) <= $raised * $height
            && $from - $this->to <= $beside * $height
            && $this->from - $to <= $beside * $height;
    }

    /** Whether another line turns out to be the rest of this one. What stands on it then stands on this. */
    public function isMetBy(self $rest, float $beside, float $raised): bool
    {
        if (! $this->goesOnWith($rest->from, $rest->to, $rest->at, $beside, $raised)) {
            return false;
        }

        foreach ($rest->pieces as $piece) {
            $this->take($piece, $rest->from, $rest->to, $rest->height);
        }

        return true;
    }

    /** @param  list<array{0: float, 1: float, 2: string}>  $letters */
    public function take(array $letters, float $from, float $to, float $height): void
    {
        $this->pieces[] = $letters;
        $this->from = min($this->from, $from);
        $this->to = max($this->to, $to);
        $this->height = max($this->height, $height);
    }

    /**
     * What the lines of a page say, without those that say nothing.
     *
     * @param  list<self>  $lines
     * @return list<string>
     */
    public static function read(array $lines): array
    {
        $letters = array_map(static fn (self $line): array => ReadingOrder::letters($line->asDrawn()), $lines);
        $read = [];

        foreach ($lines as $number => $line) {
            $said = self::tidy($line->said($letters[$number][0], self::isReadFromTheRight($lines, $letters, $number)));

            if ($said !== '') {
                $read[] = $said;
            }
        }

        return $read;
    }

    /**
     * Which way a line is read that has letters of both kinds. Both of its ends tell, and which kind there is
     * more of. Where they do not agree, as in an Arabic sentence with a long English name at the end of the line,
     * the lines above and below it do.
     *
     * @param  list<self>  $lines
     * @param  list<array{0: int, 1: int}>  $letters
     */
    private static function isReadFromTheRight(array $lines, array $letters, int $number): bool
    {
        [$arabic, $other] = $letters[$number];
        $ends = $arabic > 0 && $other > 0 ? $lines[$number]->arabicEnds() : null;

        if ($arabic > 0 && ($ends === 2 || ($arabic >= $other && $ends !== 0))) {
            return true;
        }

        if ($ends === 0 && $other > $arabic) {
            return false;
        }

        for ($beside = $number - self::AROUND; $beside <= $number + self::AROUND; $beside++) {
            if ($beside !== $number && isset($lines[$beside]) && $lines[$beside]->isAboveOrBelow($lines[$number])) {
                $arabic += $letters[$beside][0];
                $other += $letters[$beside][1];
            }
        }

        return $arabic > 0 && $arabic >= $other;
    }

    private static function tidy(string $said): string
    {
        // A space that keeps the parts of a figure together stays one, and a line that was broken stays broken.
        return trim((string) preg_replace([self::UNSEEN, '/[^\S\n\x{00A0}\x{202F}]+/u', '/ ?\n ?/'], ['', ' ', "\n"], mb_scrub($said, 'UTF-8')));
    }

    private function isAboveOrBelow(self $other): bool
    {
        return min($this->to, $other->to) - max($this->from, $other->from) > 0.0;
    }

    /** At how many of its two ends the nearest letter is an Arabic one. */
    private function arabicEnds(): int
    {
        $letters = array_values(array_filter(array_merge(...$this->pieces), static fn (array $one): bool => preg_match('/\p{L}/u', $one[2]) === 1));
        usort($letters, static fn (array $one, array $other): int => $one[0] <=> $other[0]);

        return count(array_filter([$letters[0], $letters[count($letters) - 1]], static fn (array $one): bool => ReadingOrder::letters($one[2])[0] > 0));
    }

    private function asDrawn(): string
    {
        return implode('', array_column(array_merge(...$this->pieces), 2));
    }

    private function said(int $arabic, bool $fromTheRight): string
    {
        if ($arabic > 0) {
            return ReadingOrder::of(array_merge(...$this->pieces), $this->height, $fromTheRight);
        }

        $said = $this->fromTheLeft();

        // Without an Arabic letter it is turned only where it plainly ends on the left, as ".2027" does.
        return $fromTheRight && preg_match('/^\s*[.,:؛،]\s*[\p{L}\p{N}(]/u', $said) === 1
            ? ReadingOrder::of(array_merge(...$this->pieces), $this->height, true)
            : $said;
    }

    /**
     * Letters of one direction are in order within a piece whatever the widths say, which a file may not give.
     * Only the pieces are put where they begin, and one that is drawn twice counts once.
     */
    private function fromTheLeft(): string
    {
        $pieces = $this->pieces;
        usort($pieces, static fn (array $one, array $other): int => $one[0][0] <=> $other[0][0]);
        $letters = [];
        $last = null;

        foreach ($pieces as $piece) {
            $again = $last !== null && $piece[0][0] - $last[0][0] < 0.1 * $this->height && array_column($piece, 2) === array_column($last, 2);
            $last = $piece;

            if (! $again) {
                array_push($letters, ...$piece);
            }
        }

        return implode('', ReadingOrder::spaced($letters, $this->height));
    }
}
