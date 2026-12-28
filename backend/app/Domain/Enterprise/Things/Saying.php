<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Things;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Fabric\Identity\Keys;
use App\Domain\Money\Money;
use App\Domain\Strategy\Said;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * What every origin says of the things some links are about: beside each other, each with its own moment, and nothing
 * of one put in place of another. The mirror is asked by its own numbers; its pages have the rest.
 */
final class Saying
{
    /** By dataset, what is told of a thing and what it is in: text, a code, an amount, a number. */
    private const OF_A_SOURCE = [
        'product' => ['listings', ['name' => 'text', 'sku' => 'code', 'barcode' => 'code', 'price' => 'money', 'state' => 'word', 'stock' => 'number']],
        'order' => ['orders', ['number' => 'code', 'state' => 'word', 'payment_state' => 'word', 'total' => 'money', 'channel' => 'text', 'placed_at' => 'moment']],
        'campaign' => ['campaigns', ['name' => 'text', 'state' => 'word', 'budget_day' => 'money', 'starts_on' => 'day', 'ends_on' => 'day']],
        'supplier' => ['supplies', ['supplier_name' => 'text', 'ordered_on' => 'day']],
        'place' => ['stock', ['place_name' => 'text', 'on_day' => 'day']],
    ];

    /** The table of the mirror, what is read there, and the page that has the rest. */
    private const OF_THE_MIRROR = [
        'product' => ['products', ['name' => ['name', 'text'], 'sku' => ['default_code', 'code'], 'barcode' => ['barcode', 'code'], 'price' => ['list_price', 'money']], '/products/%1$s'],
        'order' => ['sales_orders', ['number' => ['name', 'code'], 'state' => ['state', 'odoo_word'], 'total' => ['amount_total', 'money'], 'placed_at' => ['date_order', 'moment']], '/orders/%1$s'],
        'customer' => ['partners', [], '/customers/%2$s:%3$s'],
        'supplier' => ['partners', ['supplier_name' => ['name', 'text']], '/suppliers/%2$s:%3$s'],
        'place' => ['warehouses', ['place_name' => ['name', 'text'], 'place_code' => ['code', 'code']], null],
    ];

    /**
     * @param  list<stdClass>  $links  rows of `fabric_entity_links`
     * @return array<int, array{name: ?string, values: array<string, array{type: string, value: mixed}>, seen_at: ?string, is_there: bool, link: ?string}> by the number of the link
     */
    public function of(string $kind, array $links): array
    {
        $sources = array_filter($links, static fn (stdClass $one): bool => $one->connect_source_id !== null);
        $mirror = array_filter($links, static fn (stdClass $one): bool => $one->connect_source_id === null);

        return $this->ofSources($kind, $sources) + $this->ofMirror($kind, $mirror);
    }

    /** What it is called where people see it, without what it says: `SKU ABC`, `customer 1042`. */
    public static function calls(string $kind, stdClass $link): Said
    {
        if ($link->connect_source_id === null) {
            return Said::of('enterprise_links.calls.odoo', ['key' => $link->key]);
        }

        // The digest of a person is of no use to anybody who reads.
        if ($kind === 'customer') {
            return Said::of('enterprise_links.calls.person_'.(in_array($link->key[0], ['e', 't', 'a', 'x'], true) ? $link->key[0] : 's'));
        }

        return preg_match('/^([vpwsbcukn]):(.*)$/su', $link->key, $is) === 1 && in_array($kind, ['product', 'campaign', 'project', 'supplier'], true)
            ? Said::of('enterprise_links.calls.'.$is[1], ['key' => $is[2]])
            : ($link->key === Keys::ITSELF && $kind === 'project' ? Said::of('enterprise_links.calls.self') : Said::of('enterprise_links.calls.key', ['key' => $link->key]));
    }

    /**
     * @param  array<stdClass>  $links
     * @return array<int, array<string, mixed>>
     */
    private function ofSources(string $kind, array $links): array
    {
        if ($links === [] || ! isset(self::OF_A_SOURCE[$kind])) {
            return array_fill_keys(array_map(static fn (stdClass $one): int => (int) $one->id, $links), ['name' => null, 'values' => [], 'seen_at' => null, 'is_there' => true, 'link' => null]);
        }

        [$dataset, $fields] = self::OF_A_SOURCE[$kind];
        $key = Keys::sql($kind, $dataset, 'f');
        $columns = implode(', ', array_map(static fn (string $one): string => 'f.'.$one, array_keys($fields)));
        $ids = '{'.implode(',', array_map(static fn (stdClass $one): int => (int) $one->id, $links)).'}';
        $told = DB::select(<<<SQL
            select l.id as link, f.* from fabric_entity_links l cross join lateral (
                select {$columns}, f.currency, f.seen_at, f.gone_at, f.on_day as told_on from fabric_{$dataset} f where f.legal_entity_id = l.legal_entity_id and f.connect_source_id = l.connect_source_id and {$key} = l.key order by f.gone_at is not null, f.on_day desc, f.id desc limit 1
            ) f where l.id = any(?::bigint[])
            SQL, [$ids]);
        $said = [];

        foreach ($told as $one) {
            $said[(int) $one->link] = [
                'name' => $one->name ?? $one->number ?? $one->supplier_name ?? $one->place_name ?? null,
                'values' => self::values($one, array_map(static fn (string $type): array => ['', $type], $fields), $dataset), 'seen_at' => $one->seen_at, 'is_there' => $one->gone_at === null, 'link' => null,
            ];
        }

        // Some keys stand on a line only: what the line says is what is known.
        $silent = array_values(array_filter($links, static fn (stdClass $one): bool => ! isset($said[(int) $one->id])));

        if ($kind === 'product' && $silent !== []) {
            $key = Keys::sql('product', 'order_lines', 'f');

            foreach (DB::select(<<<SQL
                select l.id as link, f.* from fabric_entity_links l cross join lateral (
                    select f.name, f.sku, f.barcode, f.unit_price as price, o.currency, o.seen_at from fabric_order_lines f join fabric_orders o on o.id = f.parent_id
                    where f.legal_entity_id = l.legal_entity_id and f.connect_source_id = l.connect_source_id and {$key} = l.key order by f.id desc limit 1
                ) f where l.id = any(?::bigint[])
                SQL, ['{'.implode(',', array_map(static fn (stdClass $one): int => (int) $one->id, $silent)).'}']) as $one) {
                $said[(int) $one->link] = ['name' => $one->name, 'values' => self::values($one, ['name' => ['', 'text'], 'sku' => ['', 'code'], 'barcode' => ['', 'code'], 'price' => ['', 'money']], 'order_lines'), 'seen_at' => $one->seen_at, 'is_there' => true, 'link' => null];
            }
        }

        foreach ($links as $one) {
            $said[(int) $one->id] ??= ['name' => null, 'values' => [], 'seen_at' => null, 'is_there' => true, 'link' => null];
        }

        return $said;
    }

    /**
     * @param  array<stdClass>  $links
     * @return array<int, array<string, mixed>>
     */
    private function ofMirror(string $kind, array $links): array
    {
        if ($links === []) {
            return [];
        }

        [$table, $fields, $page] = self::OF_THE_MIRROR[$kind];
        $currency = in_array($kind, ['product', 'order'], true) ? 'm.currency_code' : 'null';
        $columns = $fields === [] ? '' : ', '.implode(', ', array_map(static fn (string $as, array $of): string => 'm.'.$of[0].' as '.$as, array_keys($fields), $fields));
        $removed = $table === 'warehouses' ? 'null' : 'm.removed_at';
        $said = [];

        foreach (DB::select(<<<SQL
            select l.id as link, m.id as row, m.odoo_connection_id as connection, m.odoo_id, m.synced_at as seen_at, {$currency} as currency, {$removed} as gone_at{$columns} from fabric_entity_links l
            join {$table} m on l.origin = 'odoo:' || m.odoo_connection_id and m.odoo_id = l.key::bigint where l.id = any(?::bigint[]) and l.connect_source_id is null
            SQL, ['{'.implode(',', array_map(static fn (stdClass $one): int => (int) $one->id, $links)).'}']) as $one) {
            $said[(int) $one->link] = [
                'name' => $one->name ?? $one->number ?? $one->supplier_name ?? $one->place_name ?? null, 'values' => self::values($one, $fields, 'odoo'), 'seen_at' => $one->seen_at, 'is_there' => $one->gone_at === null,
                'link' => $page === null ? null : sprintf($page, $one->row, $one->connection, $one->odoo_id),
            ];
        }

        foreach ($links as $one) {
            $said[(int) $one->id] ??= ['name' => null, 'values' => [], 'seen_at' => null, 'is_there' => false, 'link' => null];
        }

        return $said;
    }

    /**
     * @param  array<string, array{string, string}>  $fields
     * @return array<string, array{type: string, value: mixed}>
     */
    private static function values(stdClass $row, array $fields, string $dataset): array
    {
        $values = [];

        foreach ($fields as $field => [, $type]) {
            $value = $row->{$field} ?? null;

            if ($value !== null && $value !== '') {
                $values[$field] = match ($type) {
                    'money' => $row->currency === null ? null : ['type' => 'figure', 'value' => Metric::ok(Money::fromDatabase($value, trim((string) $row->currency)))],
                    'word' => ['type' => 'said', 'value' => WordOf::of($dataset, $field, (string) $value)],
                    'odoo_word' => ['type' => 'said', 'value' => Said::of('enterprise_links.odoo_state.'.(in_array($value, ['draft', 'sent', 'sale', 'done', 'cancel'], true) ? $value : 'other'))],
                    default => ['type' => $type, 'value' => $type === 'number' ? (string) $value : $value],
                };
            }
        }

        return array_filter($values);
    }
}
