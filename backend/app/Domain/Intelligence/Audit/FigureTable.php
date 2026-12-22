<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit;

/**
 * Measured figures period by period, labelled so that a client can print them without knowing
 * which check they came from.
 *
 * Shown for a clean result as much as for a finding: that the tax charged and the tax recovered
 * were both read, and what each came to, is what makes "nothing found" worth believing.
 */
final class FigureTable
{
    public const KEY = 'table';

    /**
     * @param  list<array{0: string, 1: string, 2: string, 3?: string}>  $columns  key, label, label_ar, kind (money by default)
     * @param  list<array<string, mixed>>  $rows
     * @return array{table: array{title: string, title_ar: string, currency: ?string, columns: list<array<string, string>>, rows: list<array<string, ?string>>}}
     */
    public static function of(string $title, string $titleAr, ?string $currency, array $columns, array $rows): array
    {
        $columns = array_map(static fn (array $column): array => [
            'key' => $column[0], 'label' => $column[1], 'label_ar' => $column[2], 'kind' => $column[3] ?? Fact::MONEY,
        ], $columns);
        $keys = array_column($columns, 'key');

        return [self::KEY => [
            'title' => $title,
            'title_ar' => $titleAr,
            'currency' => $currency,
            'columns' => $columns,
            'rows' => array_map(static fn (array $row): array => array_map(
                static fn (string $key): ?string => isset($row[$key]) ? (string) $row[$key] : null,
                array_combine($keys, $keys),
            ), $rows),
        ]];
    }

    /** The first column of a table by month. @return array{0: string, 1: string, 2: string, 3: string} */
    public static function month(): array
    {
        return ['month', 'Month', 'الشهر', 'month'];
    }
}
