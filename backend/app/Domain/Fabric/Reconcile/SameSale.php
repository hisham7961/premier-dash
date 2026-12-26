<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Reconcile;

use App\Domain\Fabric\Contracts\Reference;
use App\Models\FabricEntityLink;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Which orders of a company are one sale, and which one of them is counted. The one that another names as its number
 * steps back, as that of a marketplace does behind the shop that carries its orders; otherwise the source that was there
 * first is counted. So exactly one stays. An equal number is nothing, and what is only asked about stays two.
 *
 * The figures leave orders out by {@see self::leaveOut()} and {@see OneSale} answers for one of them by the same rule.
 */
final class SameSale
{
    /**
     * Leaves out of a question over `fabric_orders` what is counted under another order of these sources, as far as a
     * rule or a person found the two to be one.
     *
     * @param  string  $order  the alias of `fabric_orders`
     * @param  non-empty-list<int>  $sources
     */
    public static function leaveOut(Builder $query, string $order, array $sources): void
    {
        $counted = implode(',', array_map(intval(...), $sources));
        $isNamed = static fn (string $one): string => <<<SQL
            (exists (select 1 from fabric_orders as naming where naming.legal_entity_id = {$one}.legal_entity_id and naming.connect_source_id <> {$one}.connect_source_id
                and naming.connect_source_id in ({$counted}) and naming.refs ->> 'marketplace' = {$one}.key and naming.gone_at is null))
        SQL;

        $query->whereRaw(<<<SQL
            not exists (
                select 1 from fabric_entity_links as this_sale
                join fabric_entity_links as same_sale on same_sale.fabric_entity_id = this_sale.fabric_entity_id and same_sale.legal_entity_id = this_sale.legal_entity_id
                    and same_sale.kind = 'order' and same_sale.state = 'linked' and same_sale.valid_to is null
                join fabric_orders as twin on twin.legal_entity_id = same_sale.legal_entity_id and twin.connect_source_id = same_sale.connect_source_id and twin.key = same_sale.key
                where this_sale.legal_entity_id = {$order}.legal_entity_id and this_sale.kind = 'order' and this_sale.origin = 'source:' || {$order}.connect_source_id
                    and this_sale.key = {$order}.key and this_sale.state = 'linked' and this_sale.valid_to is null
                    and twin.connect_source_id <> {$order}.connect_source_id and twin.connect_source_id in ({$counted})
                    and twin.gone_at is null and twin.is_test is not true
                    and ({$isNamed('twin')}, twin.connect_source_id) < ({$isNamed($order)}, {$order}.connect_source_id)
            )
        SQL);
    }

    /**
     * Every order that is this sale, the one that is counted first. Those of the mirror come last: what a shop took is
     * counted in the shop.
     *
     * @return list<Reference>
     */
    public static function of(int $company, Reference $order): array
    {
        $links = FabricEntityLink::query()->where('legal_entity_id', $company)->where('kind', 'order')->where('state', FabricEntityLink::LINKED)->whereNull('valid_to')
            ->whereIn('fabric_entity_id', FabricEntityLink::query()->select('fabric_entity_id')->where('legal_entity_id', $company)->where('kind', 'order')->where('origin', $order->origin)->where('key', $order->key)->where('state', FabricEntityLink::LINKED)->whereNull('valid_to'))
            ->get(['origin', 'key']);
        $all = $links->isEmpty() ? [$order] : $links->map(static fn (FabricEntityLink $one): Reference => new Reference('order', $one->origin, $one->key))->all();
        $places = [];

        foreach ($all as $one) {
            $isNamed = $one->source() !== null && DB::table('fabric_orders')->where('legal_entity_id', $company)->where('connect_source_id', '<>', $one->source())
                ->whereIn('connect_source_id', array_filter(array_map(static fn (Reference $other): ?int => $other->source(), $all)))->whereRaw("refs ->> 'marketplace' = ?", [$one->key])->whereNull('gone_at')->exists();
            $places[] = [$one->source() === null ? 1 : 0, $isNamed ? 1 : 0, $one->source() ?? 0, $one->key, $one];
        }

        sort($places);

        return array_column($places, 4);
    }
}
