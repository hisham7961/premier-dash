<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Commerce;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Intelligence\Agreements\AgreedRate;
use App\Domain\Intelligence\Agreements\Charge;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\Told\ToldSources;

/** What a source took of each order or payment of some days, beside what it took it of. It is what is held against an agreed rate. */
final class Charged
{
    /** @return list<Charge>|null  null where no source tells what such a rate is taken for */
    public static function of(MetricContext $context, AgreedRate $rate): ?array
    {
        $told = match ($rate->per) {
            // The fee of an order is told once it was settled: one that is not settled yet is there without its fee.
            'order' => FactSource::query(ToldSources::STORE_LEFT, $context)->where('f.connect_source_id', $rate->source)->where('f.kind', 'marketplace_fee')
                ->selectRaw('h.key, coalesce(h.number, h.key) as number, h.on_day::text as on_day, '.($rate->isNet ? '(h.total - h.tax)' : 'h.total').'::text as amount, case when f.currency = h.currency then f.amount::text end as taken, h.currency')->orderBy('h.id'),
            'payment' => FactSource::query(ToldSources::CHARGES, $context)->where('f.connect_source_id', $rate->source)->whereIn('f.state', ['captured', 'partly_captured'])->where('f.captured', '>', 0)
                ->selectRaw('f.key, coalesce(f.order_number, f.key) as number, f.on_day::text as on_day, f.captured::text as amount, f.fee::text as taken, f.currency')->orderBy('f.id'),
            'parcel' => FactSource::query(ToldSources::PARCELS, $context)->where('f.connect_source_id', $rate->source)
                ->selectRaw("f.key, coalesce(f.order_number, f.key) as number, f.on_day::text as on_day, '0' as amount, f.price::text as taken, f.currency")->orderBy('f.id'),
            default => null,
        };

        return $told?->get()->filter(static fn (object $one): bool => $one->amount !== null && $one->currency !== null)
            ->map(static fn (object $one): Charge => new Charge($one->key, (string) $one->number, (string) $one->on_day, $one->amount, $one->taken, trim($one->currency)))->values()->all();
    }
}
