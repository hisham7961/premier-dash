<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy;

use App\Domain\Workforce\Skills\Figure;
use App\Domain\Workforce\Skills\Reading;
use App\Domain\Workforce\Skills\SkillResult;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Reads one place of a result and holds it against what was worked out by hand. The places are:
 *
 *     state, why                       how it ended; `done` where an exercise says nothing of it
 *     figure.<key>                     an amount, with its currency where the answer has one; `?reason` for one not known
 *     figures, made                    how many figures have an amount, how many records it made
 *     row.<table>.<words>.<column>     the cell of the first row that has these words, or of the row with this number
 *     unknown, finding, source         one of the reasons, findings or kinds of source
 *     says, says_not                   words that stand somewhere in the result, or nowhere
 *
 * A number is right when it is the same number: 780 is 780.000, and 780.001 is not. One with fewer places than what
 * came is right when what came rounds to it.
 */
final readonly class Point
{
    public const PLACES = ['state', 'why', 'figure', 'figures', 'made', 'row', 'unknown', 'finding', 'source', 'says', 'says_not'];

    /** @return array{at: string, expected: string, got: string|null, right: bool} */
    public static function of(SkillResult $result, string $at, string $expected): array
    {
        $place = explode('.', $at)[0];
        $rest = substr($at, strlen($place) + 1);

        [$got, $right] = match ($place) {
            'state' => self::same($result->state, $expected),
            'why' => self::same($result->why, $expected),
            'figure' => self::figure($result, $rest, $expected),
            'figures' => self::same((string) count(array_filter($result->figures, static fn (Figure $one): bool => $one->value !== null)), $expected),
            'made' => self::same((string) count($result->made), $expected),
            'row' => self::same(self::cell($result, $rest, $expected), $expected),
            'unknown' => self::among($result->unknown, $expected),
            'finding' => self::among(array_column($result->findings, 'key'), $expected),
            'source' => self::among(array_column($result->sources, 'kind'), $expected),
            'says' => ($says = self::stands($expected, self::words($result))) ? [$expected, true] : [null, false],
            'says_not' => self::stands($expected, self::words($result)) ? [$expected, false] : [null, true],
            default => [null, false],
        };

        return ['at' => $at, 'expected' => $expected, 'got' => $got === null ? null : mb_substr($got, 0, 300), 'right' => $right];
    }

    /** @return array{at: string, expected: string, got: string|null, right: bool} what is no result of a skill */
    public static function that(string $at, string $expected, ?string $got): array
    {
        return ['at' => $at, 'expected' => $expected, 'got' => $got, 'right' => self::same($got, $expected)[1]];
    }

    /** A number stands where it stands by itself: not inside a longer one, and not as the number of a record in the name of a figure (`net_profit@e1164`). */
    public static function stands(string $words, string $in): bool
    {
        return preg_match('/^\d[\d.,]*$/', $words) === 1 ? preg_match('/(?<![\p{L}\d])'.preg_quote($words, '/').'(?!\d)/u', $in) === 1 : str_contains($in, $words);
    }

    /** Everything a result says, to be searched. */
    public static function words(SkillResult $result): string
    {
        return (string) json_encode([
            array_map(static fn (Figure $one): array => $one->toArray(), $result->figures), $result->tables, $result->findings, array_column($result->sources, 'title'), $result->words,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** @return array{0: string|null, 1: bool} */
    private static function figure(SkillResult $result, string $key, string $expected): array
    {
        $one = array_find($result->figures, static fn (Figure $figure): bool => $figure->key === $key);

        if ($one === null) {
            return [null, false];
        }

        if ($one->value === null) {
            return ['?'.$one->unknown, '?'.$one->unknown === $expected];
        }

        [$amount, $currency] = [...explode(' ', $expected), null];

        return [trim($one->value.' '.$one->currency), self::same($one->value, $amount)[1] && ($currency === null || $one->currency === $currency)];
    }

    /** Words that stand in both languages are right in either: an exercise is written in one of them. */
    private static function cell(SkillResult $result, string $at, string $expected): ?string
    {
        $table = explode('.', $at)[0];
        $column = substr((string) strrchr($at, '.'), 1);
        $words = substr($at, strlen($table) + 1, -strlen($column) - 1);
        $rows = array_find($result->tables, static fn (array $one): bool => $one['key'] === $table)['rows'] ?? [];
        $row = ctype_digit($words) ? ($rows[(int) $words - 1] ?? null)
            : array_find($rows, static fn (array $one): bool => array_any($one, static fn (mixed $cell): bool => array_any(is_array($cell) && Reading::isSaid($cell) ? $cell : [$cell], static fn (mixed $one): bool => is_string($one) && str_contains($one, $words))));
        $cell = $row[$column] ?? null;
        $cell = is_array($cell) && Reading::isSaid($cell) ? (in_array($expected, $cell, true) ? $expected : $cell['en']) : $cell;

        return is_array($cell) ? (isset($cell['value']) ? (string) $cell['value'] : null) : ($cell === null ? null : (string) $cell);
    }

    /**
     * @param  list<string>  $these
     * @return array{0: string|null, 1: bool}
     */
    private static function among(array $these, string $expected): array
    {
        return in_array($expected, $these, true) ? [$expected, true] : [$these === [] ? null : implode(', ', array_unique($these)), false];
    }

    /** @return array{0: string|null, 1: bool} */
    private static function same(?string $got, string $expected): array
    {
        $isANumber = static fn (?string $one): bool => $one !== null && preg_match('/^-?\d+(\.\d+)?$/', $one) === 1;

        if (! $isANumber($got) || ! $isANumber($expected)) {
            return [$got, $got === $expected];
        }

        $right = BigDecimal::of($expected);

        // A count is itself and nothing near it.
        return [$got, $right->getScale() === 0 ? $right->isEqualTo($got) : $right->isEqualTo(BigDecimal::of($got)->toScale($right->getScale(), RoundingMode::HalfUp))];
    }
}
