<?php

declare(strict_types=1);

namespace App\Domain\Sync;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Writes a page of records into the mirror and says how many of them were new or really another one.
 *
 * Every window reaches back over the one before, so most of what a reading brings is there already. A row
 * that would become what it is keeps its content and only learns that it was read again: what says which
 * rows are live asks for that time.
 */
final class MirrorWrite
{
    /** When a row was read, which is no part of what it says. */
    private const READ_AT = ['synced_at', 'updated_at'];

    /** @var array<string, list<string>> table => its columns of a kind that cannot be compared as they are */
    private static array $asText = [];

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $uniqueBy
     * @param  list<string>  $update
     */
    public static function put(string $table, array $rows, array $uniqueBy, array $update): int
    {
        $said = array_values(array_diff($update, self::READ_AT));

        if ($rows === [] || $said === []) {
            DB::table($table)->upsert($rows, $uniqueBy, $update);

            return count($rows);
        }

        $rows = array_map(static function (array $row): array {
            ksort($row);

            return $row;
        }, $rows);

        $query = DB::table($table);
        $grammar = $query->getGrammar();
        $asText = self::$asText[$table] ??= array_values(array_column(
            array_filter(Schema::getColumns($table), static fn (array $column): bool => $column['type_name'] === 'json'), 'name',
        ));
        $side = static fn (string $of): string => implode(', ', array_map(
            static fn (string $column): string => $of.'.'.$grammar->wrap($column).(in_array($column, $asText, true) ? '::text' : ''), $said,
        ));
        $held = $grammar->wrapTable($table);

        $changed = DB::affectingStatement(
            $grammar->compileUpsert($query, $rows, $uniqueBy, $update)." where ({$side($held)}) is distinct from ({$side('excluded')})",
            $query->cleanBindings(Arr::flatten($rows, 1)),
        );

        if ($changed < count($rows) && in_array('synced_at', $update, true)) {
            self::readAgain($table, $rows, $uniqueBy, array_values(array_intersect(self::READ_AT, $update)));
        }

        return $changed;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $uniqueBy
     * @param  list<string>  $columns
     */
    private static function readAgain(string $table, array $rows, array $uniqueBy, array $columns): void
    {
        $times = array_column($rows, 'synced_at');
        $keys = [];
        // A row that says what it said carries the number it had, and a part of the key may be worked out by
        // the database and stand in no row.
        $uniqueBy = isset($rows[0]['odoo_connection_id'], $rows[0]['odoo_id']) ? ['odoo_connection_id', 'odoo_id'] : $uniqueBy;

        foreach ($rows as $row) {
            array_push($keys, ...array_map(static fn (string $column): mixed => $row[$column], $uniqueBy));
        }

        $one = '('.implode(', ', array_fill(0, count($uniqueBy), '?')).')';

        DB::table($table)
            ->whereRaw('('.implode(', ', $uniqueBy).') in ('.implode(', ', array_fill(0, count($rows), $one)).')', $keys)
            ->where(static fn ($read) => $read->whereNull('synced_at')->orWhere('synced_at', '<', min($times)))
            ->update(array_fill_keys($columns, max($times)));
    }
}
