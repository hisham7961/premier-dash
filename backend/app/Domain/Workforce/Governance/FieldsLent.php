<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Governance;

use App\Domain\Workforce\Skills\Figure;
use App\Domain\Workforce\Skills\SkillResult;

/**
 * Which data may be read with a permission that was lent for a time, by kind, and an answer without the others. What
 * was left out is said by its kind. A sentence may hold any kind, so it is given only where nothing was held back; a
 * figure whose unit nobody knows counts as money and as a number.
 */
final class FieldsLent
{
    public const MONEY = 'money';

    public const NUMBERS = 'numbers';

    public const DAYS = 'days';

    public const NAMES = 'names';

    private const SENTENCES = 'sentences';

    /** @var list<string> what a loan can name */
    public const ALL = [self::MONEY, self::NUMBERS, self::DAYS, self::NAMES];

    /** What an answer says of what was left out, by the kind of it. */
    private const LEFT_OUT = 'left_out_';

    /** @param  list<string>  $may  of {@see ALL} */
    public static function only(SkillResult $result, array $may): SkillResult
    {
        if (array_diff(self::ALL, $may) === []) {
            return $result;
        }

        $gone = [];
        $isOpen = static function (array $kinds) use ($may, &$gone): bool {
            $shut = array_diff($kinds, $may);
            $gone += array_fill_keys($shut, true);

            return $shut === [];
        };
        $figures = array_values(array_filter($result->figures, static fn (Figure $one): bool => $isOpen(self::kindsOf($one->unit, $one->currency))));
        $tables = [];

        foreach ($result->tables as $table) {
            $columns = array_values(array_filter($table['columns'], static fn (array $column): bool => $isOpen(self::kindsIn($column, $table['rows']))));
            $keys = array_fill_keys(array_column($columns, 'key'), true);
            $columns === [] || $tables[] = ['columns' => $columns, 'rows' => array_map(static fn (array $row): array => array_intersect_key($row, $keys), $table['rows'])] + $table;
        }

        $sources = array_map(static fn (array $one): array => ($one['title'] ?? null) === null || $isOpen([self::NAMES]) ? $one : ['title' => null] + $one, $result->sources);
        ($result->findings === [] && $result->words === null) || $gone[self::SENTENCES] = true;
        $left = array_map(static fn (string $kind): string => self::LEFT_OUT.$kind, array_values(array_intersect([...self::ALL, self::SENTENCES], array_keys($gone))));

        return new SkillResult($result->state, $result->why, $figures, $tables, [], $sources, $result->coverage, [...$result->unknown, ...$left], $result->restsOn, $result->made);
    }

    /**
     * @param  array<string, mixed>  $column
     * @param  list<array<string, mixed>>  $rows
     * @return list<string>
     */
    private static function kindsIn(array $column, array $rows): array
    {
        if ($column['kind'] === 'day') {
            return [self::DAYS];
        }

        if ($column['kind'] !== 'figure') {
            return [self::NAMES];
        }

        $kinds = array_map(static fn (array $row): array => is_array($cell = $row[$column['key']] ?? null) ? self::kindsOf($cell['unit'] ?? null, $cell['currency'] ?? null) : [], $rows);

        return array_values(array_unique(array_merge([], ...$kinds))) ?: [self::MONEY, self::NUMBERS];
    }

    /** @return list<string> */
    private static function kindsOf(?string $unit, ?string $currency): array
    {
        return match (true) {
            $currency !== null, $unit === 'money' => [self::MONEY],
            $unit === null => [self::MONEY, self::NUMBERS],
            default => [self::NUMBERS],
        };
    }
}
