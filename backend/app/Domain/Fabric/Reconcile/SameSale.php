<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Reconcile;

use App\Domain\Fabric\Contracts\Reference;
use App\Models\FabricEntityLink;
use Illuminate\Support\Facades\DB;

/**
 * Which orders of a company are one sale, and which one of them is counted. One that was sold comes before one that was
 * cancelled or failed; then the one that another names as its number steps back, as that of a marketplace does behind the
 * shop that carries its orders; otherwise the source that was there first is counted. So exactly one stays. An equal
 * number is nothing, and what is only asked about stays two.
 *
 * It is the order the figures over connected sources leave the others out by, held to them by `OneSaleIsOneTest`.
 */
final class SameSale
{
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
            $state = $one->source() === null ? null : DB::table('fabric_orders')->where('legal_entity_id', $company)->where('connect_source_id', $one->source())->where('key', $one->key)->value('state');
            $places[] = [$one->source() === null ? 1 : 0, ['cancelled' => 1, 'failed' => 2][$state] ?? 0, $isNamed ? 1 : 0, $one->source() ?? 0, $one->key, $one];
        }

        sort($places);

        return array_column($places, 5);
    }
}
