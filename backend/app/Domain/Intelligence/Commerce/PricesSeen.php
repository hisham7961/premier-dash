<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Commerce;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\Told\JoinsToThings;
use App\Domain\Intelligence\Told\ToldSources;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * What each article is offered for in each store. A store that shows its prices is believed; of one that does not, the
 * price of the last sale of the days is taken, and said to be that.
 *
 * Two prices are beside each other only without tax and in one currency. Where a store does not say whether the tax is
 * inside, its price is shown as it stands and compared with nothing.
 */
final readonly class PricesSeen
{
    public function __construct(private CurrencyConverter $rates, private JoinsToThings $things) {}

    /**
     * @param  list<int>|null  $stores
     * @return list<PriceSeen>
     */
    public function in(MetricContext $context, ?array $stores = null): array
    {
        $taxes = $this->taxes($context);
        $seen = [];

        foreach ([PriceSeen::SOLD => $this->sold($context), PriceSeen::LISTED => $this->listed($context)] as $as => $rows) {
            foreach ($rows as $one) {
                $seen["{$one->article}|{$one->connect_source_id}"] = [$as, $one];
            }
        }

        $told = [];

        foreach ($seen as [$as, $one]) {
            if ($stores === null || in_array((int) $one->connect_source_id, $stores, true)) {
                $told[] = $this->one($context, $as, $one, $taxes[(int) $one->connect_source_id] ?? null);
            }
        }

        usort($told, static fn (PriceSeen $one, PriceSeen $other): int => [$one->company, $one->name ?? '', $one->article, $one->store] <=> [$other->company, $other->name ?? '', $other->article, $other->store]);

        return $told;
    }

    /** @return list<stdClass> */
    private function listed(MetricContext $context): array
    {
        $how = $this->things->how('article', 'listings');

        return $how === null ? [] : DB::query()->fromRaw('fabric_listings as f '.implode(' ', array_column($how['joins'] ?? [], 'sql')))->join('connect_sources as its', 'its.id', '=', 'f.connect_source_id')->whereIn('f.legal_entity_id', $context->entityIds ?: [0])->whereNull('f.gone_at')->where('f.state', 'live')->whereNotNull('f.price')->whereNotNull('f.currency')
            ->whereRaw("{$how['key']} is not null")->orderByRaw("{$how['key']}, f.connect_source_id, f.on_day desc, f.price")
            ->selectRaw("distinct on ({$how['key']}, f.connect_source_id) {$how['key']} as article, {$how['label']} as name, f.legal_entity_id, f.connect_source_id, its.name as store, f.on_day::text as day, f.price, f.was_price, f.currency, coalesce(f.is_tax_inside, its.is_tax_inside) as is_tax_inside, f.stock")
            ->get()->all();
    }

    /** @return list<stdClass> what a piece was sold for the last time, after the reductions of its line */
    private function sold(MetricContext $context): array
    {
        $how = $this->things->how('article', ToldSources::STORE_LINES);

        return $how === null ? [] : FactSource::query(ToldSources::STORE_LINES, $context, $how['joins'] ?? [])->join('connect_sources as its', 'its.id', '=', 'f.connect_source_id')
            ->whereRaw("{$how['key']} is not null and f.is_gift is not true and f.quantity > 0 and f.total > 0")->orderByRaw("{$how['key']}, f.connect_source_id, h.on_day desc, f.id desc")
            ->selectRaw("distinct on ({$how['key']}, f.connect_source_id) {$how['key']} as article, {$how['label']} as name, f.legal_entity_id, f.connect_source_id, its.name as store, h.on_day::text as day, f.total / f.quantity as price, null as was_price, h.currency, h.is_tax_inside, null as stock")
            ->get()->all();
    }

    /** @return array<int, BigDecimal> by the store, what its taxed orders of these days were taxed with, out of one */
    private function taxes(MetricContext $context): array
    {
        return FactSource::query(ToldSources::STORE_ORDERS, $context)->whereRaw('f.tax is not null and f.total > f.tax and f.tax >= 0')->groupBy('f.connect_source_id')
            ->selectRaw('f.connect_source_id as store, coalesce(sum(f.tax) filter (where f.tax > 0) / nullif(sum(f.total - f.tax) filter (where f.tax > 0), 0), 0) as rate')->get()
            ->mapWithKeys(static fn (stdClass $one): array => [(int) $one->store => BigDecimal::of($one->rate)->toScale(3, RoundingMode::HalfUp)])->all();
    }

    private function one(MetricContext $context, string $as, stdClass $one, ?BigDecimal $tax): PriceSeen
    {
        $price = Money::of($one->price, $one->currency)->rounded();
        $isInside = $one->is_tax_inside === null ? null : (bool) $one->is_tax_inside;
        $isUntold = $isInside === null && ($tax === null || ! $tax->isZero()) || $isInside === true && $tax === null;
        $net = $isUntold ? Metric::missing(Unavailable::DATA_NOT_AVAILABLE, (string) __('enterprise_commerce.prices.tax_untold', [], 'en'), (string) __('enterprise_commerce.prices.tax_untold', [], 'ar'))
            : $this->turned(Money::of($isInside === true && $tax !== null ? BigDecimal::of($one->price)->dividedBy($tax->plus(1), 6, RoundingMode::HalfUp) : $one->price, $one->currency), $context, $one);

        return new PriceSeen(
            (int) $one->legal_entity_id, (int) $one->article, $one->name, (int) $one->connect_source_id, $one->store, $as, $one->day, $price, $one->was_price === null ? null : Money::of($one->was_price, $one->currency)->rounded(), $isInside,
            $tax === null ? null : (string) $tax->multipliedBy(100)->strippedOfTrailingZeros(), $net, $one->stock,
        );
    }

    private function turned(Money $amount, MetricContext $context, stdClass $one): Metric
    {
        if ($amount->currency === $context->reportingCurrency) {
            return Metric::ok($amount);
        }

        $on = CarbonImmutable::parse($one->day);
        $book = FactSource::bookOf((int) $one->legal_entity_id);

        return $this->rates->canConvert($amount->currency, $context->reportingCurrency, $on, ...$book) ? Metric::ok($this->rates->convert($amount, $context->reportingCurrency, $on, $book['companyId'], connectionId: $book['connectionId'])) : Metric::unavailable(Unavailable::MISSING_EXCHANGE_RATE);
    }
}
