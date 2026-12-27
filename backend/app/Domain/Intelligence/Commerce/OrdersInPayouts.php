<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Commerce;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\Told\ToldSources;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Of the orders of each store, how many a payout names. One that no payout names yet may come with the next one, or never:
 * that is a question for the cases of the money and is only counted here.
 */
final readonly class OrdersInPayouts
{
    /**
     * @param  list<int>  $stores
     * @return array<int, array{orders: int, named: int}> by store
     */
    public static function of(MetricContext $context, array $stores): array
    {
        $named = DB::table('fabric_ties')->whereIn('legal_entity_id', $context->entityIds ?: [0])->where('from_kind', 'order')->where('to_kind', 'payout')->where('state', 'tied')->whereNull('valid_to')->distinct()->select('legal_entity_id', 'from_origin', 'from_key');

        return FactSource::query(ToldSources::STORE_ORDERS, $context)->whereIn('f.connect_source_id', $stores ?: [0])->whereRaw('f.state not in '.ToldSources::SOLD)
            ->leftJoinSub($named, 'n', static fn ($on) => $on->on('n.legal_entity_id', '=', 'f.legal_entity_id')->on('n.from_key', '=', 'f.key')->whereRaw("n.from_origin = 'source:' || f.connect_source_id"))
            ->groupBy('f.connect_source_id')->selectRaw('f.connect_source_id as store, count(*) as orders, count(n.from_key) as named')->get()
            ->mapWithKeys(static fn (stdClass $one): array => [(int) $one->store => ['orders' => (int) $one->orders, 'named' => (int) $one->named]])->all();
    }
}
