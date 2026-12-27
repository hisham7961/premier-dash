<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply;

use App\Domain\Support\ReadOnce;
use Illuminate\Support\Facades\DB;

/**
 * What an article is called and which one of the books it is. A SKU means something in its source alone: whether two are
 * one article is what the links say, and without a link each stands for itself.
 */
final class Articles
{
    /**
     * @param  list<int>  $companies
     * @return array<string, array{thing: int, name: string, book: ?int}> by `<source>:<key of the article>`, as `Keys` writes it
     */
    public static function linked(array $companies): array
    {
        sort($companies);

        return ReadOnce::of('articles of supply '.implode(',', $companies), static fn (): array => DB::table('fabric_entity_links as l')->join('fabric_entities as e', 'e.id', '=', 'l.fabric_entity_id')
            ->whereIn('l.legal_entity_id', $companies)->where('l.kind', 'product')->where('l.state', 'linked')->whereNull('l.valid_to')->whereNotNull('l.connect_source_id')
            ->whereIn('l.connect_source_id', DB::table('fabric_stock')->whereIn('legal_entity_id', $companies)->select('connect_source_id')
                ->union(DB::table('fabric_supplies')->whereIn('legal_entity_id', $companies)->select('connect_source_id'))->union(DB::table('fabric_freights')->whereIn('legal_entity_id', $companies)->select('connect_source_id'))
                ->union(DB::table('fabric_defects')->whereIn('legal_entity_id', $companies)->select('connect_source_id')))
            ->selectRaw("l.connect_source_id || ':' || l.key as at, e.id as thing, e.name, (select p.id from fabric_entity_links b join products p on b.origin = 'odoo:' || p.odoo_connection_id and b.key = p.odoo_id::text and p.removed_at is null
                where b.fabric_entity_id = e.id and b.legal_entity_id = e.legal_entity_id and b.connect_source_id is null and b.state = 'linked' and b.valid_to is null order by p.id limit 1) as book")
            ->get()->mapWithKeys(static fn (object $one): array => [$one->at => ['thing' => (int) $one->thing, 'name' => (string) $one->name, 'book' => $one->book === null ? null : (int) $one->book]])->all());
    }

    /**
     * @param  list<int>  $companies
     * @return array{at: string, thing: ?int, name: string, book: ?int}
     */
    public static function bySku(array $companies, int $source, ?string $sku, ?string $name = null): array
    {
        $at = $source.':s:'.mb_strtolower(trim((string) $sku));
        $its = self::linked($companies)[$at] ?? null;

        return ['at' => $its === null ? $at : 'thing:'.$its['thing'], 'thing' => $its['thing'] ?? null, 'name' => array_find([$its['name'] ?? null, $name, $sku], static fn (?string $one): bool => trim((string) $one) !== '') ?? '-', 'book' => $its['book'] ?? null];
    }
}
