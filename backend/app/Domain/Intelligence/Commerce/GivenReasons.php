<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Commerce;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\Told\ToldSources;
use Illuminate\Database\Query\Builder;
use stdClass;

/** Why articles came back and why orders were cancelled, in the words of the store, and what became of the goods. */
final class GivenReasons
{
    /**
     * @param  list<int>|null  $stores
     * @return list<array{reason: ?string, number: int, on_shelf: int, not_on_shelf: int}> `null` where the store gave no reason. The most frequent first
     */
    public static function ofReturns(MetricContext $context, ?array $stores = null): array
    {
        return FactSource::query(ToldSources::STORE_RETURNS, $context)->when($stores !== null, static fn (Builder $its): Builder => $its->whereIn('f.connect_source_id', $stores))
            ->groupBy('f.reason')->orderByRaw('count(*) desc, f.reason')->limit(20)
            ->selectRaw('f.reason, count(*) as number, count(*) filter (where f.is_restocked) as on_shelf, count(*) filter (where f.is_restocked is false) as not_on_shelf')->get()
            ->map(static fn (stdClass $one): array => ['reason' => $one->reason, 'number' => (int) $one->number, 'on_shelf' => (int) $one->on_shelf, 'not_on_shelf' => (int) $one->not_on_shelf])->all();
    }

    /**
     * @param  list<int>|null  $stores
     * @return list<array{reason: ?string, number: int}>
     */
    public static function ofCancelled(MetricContext $context, ?array $stores = null, ?string $country = null): array
    {
        return FactSource::query(ToldSources::STORE_ORDERS, $context)->where('f.state', 'cancelled')->when($stores !== null, static fn (Builder $its): Builder => $its->whereIn('f.connect_source_id', $stores))
            ->when($country !== null, static fn (Builder $its): Builder => $its->where('f.country', $country))
            ->groupBy('f.cancel_reason')->orderByRaw('count(*) desc, f.cancel_reason')->limit(20)->selectRaw('f.cancel_reason as reason, count(*) as number')->get()
            ->map(static fn (stdClass $one): array => ['reason' => $one->reason, 'number' => (int) $one->number])->all();
    }
}
