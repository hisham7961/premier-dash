<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Governance;

use App\Domain\Workforce\Skills\Figure;
use App\Domain\Workforce\Skills\SkillResult;

/**
 * Which data may be read with a permission that was lent for a time, by kind, and an answer without the others. What
 * was left out is said by its kind. A sentence may hold any kind, and so may a text that is not known to be the name of
 * something: they are given only where nothing was held back. A figure whose unit nobody knows counts as money and as a
 * number. The company of the office is named and how much was read is said whatever was lent: that is no data of its
 * books, and without it nobody knows whose figure it is and how far it goes.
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

    /**
     * The columns of tables that hold the name, the number or the class of something and nothing else. A text in any
     * other column may hold everything: the words of a paper, a reason, a rule.
     */
    private const OF_NAMES = [
        'account', 'account_name', 'authority', 'billing_cycle', 'book', 'books', 'brand', 'category', 'channel', 'city', 'class', 'company', 'connection', 'cost_company', 'counterparty', 'country',
        'currency', 'customer', 'customer_kind', 'customer_name', 'customer_state', 'delivery_status', 'document', 'document_type', 'entity', 'expense_category', 'fiscal_position', 'invoice_status', 'journal', 'kind',
        'member', 'model', 'name', 'network', 'number', 'order_name', 'order_status', 'partner', 'party', 'payment_journal', 'payment_status', 'place', 'plan_name', 'product', 'product_type', 'revenue_category',
        'sales_channel', 'sales_team', 'salesperson', 'sku', 'stage', 'state', 'status', 'stock_location', 'subscription_plan', 'subscription_state', 'supplier', 'supplier_country', 'tax', 'tax_category',
        'tax_classification', 'tax_direction', 'tax_group', 'transfer_status', 'type', 'warehouse',
    ];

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
        // The day it stands on is a day as well.
        $figures = array_map(static fn (Figure $one): Figure => $one->asOf === null || $isOpen([self::DAYS]) ? $one : new Figure(...['asOf' => null] + get_object_vars($one)), $figures);
        $tables = [];

        foreach ($result->tables as $table) {
            $columns = array_values(array_filter($table['columns'], static fn (array $column): bool => $isOpen(self::kindsIn($column, $table['rows']))));
            $keys = array_fill_keys(array_column($columns, 'key'), true);
            $columns === [] || $tables[] = ['columns' => $columns, 'rows' => array_map(static fn (array $row): array => array_intersect_key($row, $keys), $table['rows'])] + $table;
        }

        $sources = array_map(static fn (array $one): array => array_fill_keys(array_keys(array_filter(
            ['title' => self::NAMES, 'as_of' => self::DAYS], static fn (string $kind, string $of): bool => ($one[$of] ?? null) !== null && ! $isOpen([$kind]), ARRAY_FILTER_USE_BOTH,
        )), null) + $one, $result->sources);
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

        $cells = array_map(static fn (array $row): mixed => $row[$column['key']] ?? null, $rows);

        if ($column['kind'] === 'link') {
            return array_any($cells, static fn (mixed $cell): bool => is_string($cell) && preg_match('/\d{4}-\d{2}/', $cell) === 1) ? [self::NAMES, self::DAYS] : [self::NAMES];
        }

        // The first part of a key says what it is. What follows says which of several.
        if ($column['kind'] !== 'figure') {
            return in_array(explode('.', $column['key'])[0], self::OF_NAMES, true) ? [self::NAMES] : [self::SENTENCES];
        }

        $kinds = array_map(static fn (mixed $cell): array => match (true) {
            is_array($cell) => self::kindsOf($cell['unit'] ?? null, $cell['currency'] ?? null), $cell === null => [], default => [self::SENTENCES]
        }, $cells);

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
