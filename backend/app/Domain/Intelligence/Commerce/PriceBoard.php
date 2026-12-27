<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Commerce;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\Told\JoinsToThings;
use App\Domain\Intelligence\Told\ToldSources;
use App\Domain\Intelligence\Told\WhatAnOrderLeaves;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use stdClass;

/**
 * Each price beside what a piece costs and what goes off it in that store.
 *
 * The fees are those the orders of these days really paid in that store, as a part of what was sold. A store or a payment
 * company of which nothing is told has none here and no price is worked out for it: nought would make every price look good.
 */
final readonly class PriceBoard
{
    public function __construct(private PricesSeen $prices, private JoinsToThings $things, private CurrencyConverter $rates) {}

    /**
     * @param  list<int>|null  $stores
     * @return list<PriceAndCost>
     */
    public function in(MetricContext $context, ?array $stores = null): array
    {
        [$costs, $fees] = [$this->costs($context), $this->fees($context)];

        return array_map(function (PriceSeen $one) use ($context, $costs, $fees): PriceAndCost {
            // What this store was charged for a piece, or else what the others of the company were.
            $its = $costs["{$one->company}|{$one->article}|{$one->store}"] ?? $costs["{$one->company}|{$one->article}|"] ?? null;
            $cost = $its === null ? null : $this->turned($context, Money::of(BigDecimal::of($its->cost)->dividedBy($its->pieces, 6, RoundingMode::HalfUp), $its->currency), $one->company);
            $fee = $fees[$one->store] ?? null;
            $price = $one->net->money();
            $even = $cost === null || $fee === null ? null : BreakEvenPrice::of($cost->amount, [SellingFee::percent('taken', $fee, ofPriceWithTax: false)]);
            $kept = $cost === null || $fee === null || $price === null || ! $price->isPositive() ? null
                : BigDecimal::of(100)->minus($fee)->minus($cost->amount->multipliedBy(100)->dividedBy($price->amount, 6, RoundingMode::HalfUp))->toScale(2, RoundingMode::HalfUp);

            return new PriceAndCost($one, $cost?->rounded(), $fee, $even === null ? null : Money::of($even->withoutTax->toScale(6, RoundingMode::HalfUp), $context->reportingCurrency)->rounded(), $kept === null ? null : (string) $kept, (int) ($costs["{$one->company}|{$one->article}|{$one->store}"]->pieces ?? 0));
        }, $this->prices->in($context, $stores));
    }

    /** @return array<string, stdClass> by company, article and store, and once more without the store */
    private function costs(MetricContext $context): array
    {
        $how = $this->things->how('article', ToldSources::STORE_SOLD);

        if ($how === null) {
            return [];
        }

        $rows = FactSource::query(ToldSources::STORE_SOLD, $context, $how['joins'] ?? [])->whereRaw("f.kind = 'cost' and f.piece_cost is not null and f.costed_pieces > 0 and {$how['key']} is not null")
            ->groupByRaw("f.legal_entity_id, {$how['key']}, f.connect_source_id, f.currency")->orderByRaw('sum(f.costed_pieces)')
            ->selectRaw("f.legal_entity_id as company, {$how['key']} as article, f.connect_source_id as store, f.currency, sum(f.piece_cost * f.costed_pieces) as cost, sum(f.costed_pieces) as pieces")->get();
        $told = [];

        // The one sold most stands for a store that told no cost.
        foreach ($rows as $one) {
            $told["{$one->company}|{$one->article}|"] = $told["{$one->company}|{$one->article}|{$one->store}"] = $one;
        }

        return $told;
    }

    /** @return array<int, string> by store, out of a hundred of what was sold there */
    private function fees(MetricContext $context): array
    {
        $rows = FactSource::query(ToldSources::STORE_LEFT, $context)->whereIn('f.kind', [WhatAnOrderLeaves::SALE, WhatAnOrderLeaves::PAYMENT_FEE, WhatAnOrderLeaves::MARKETPLACE_FEE])
            ->groupBy('f.connect_source_id', 'f.currency')->orderByRaw('count(*)')
            ->selectRaw("f.connect_source_id as store, sum(f.amount) filter (where f.kind = 'sale') as sold, sum(f.amount) filter (where f.kind <> 'sale') as taken, count(*) filter (where f.kind <> 'sale' and f.amount is not null) as told")->get();

        return $rows->filter(static fn (stdClass $one): bool => (int) $one->told > 0 && $one->sold !== null && BigDecimal::of($one->sold)->isPositive())
            ->mapWithKeys(static fn (stdClass $one): array => [(int) $one->store => (string) BigDecimal::of($one->taken)->multipliedBy(100)->dividedBy($one->sold, 2, RoundingMode::HalfUp)])->all();
    }

    private function turned(MetricContext $context, Money $amount, int $company): ?Money
    {
        if ($amount->currency === $context->reportingCurrency) {
            return $amount;
        }

        $book = FactSource::bookOf($company);

        return $this->rates->canConvert($amount->currency, $context->reportingCurrency, $context->range->end, ...$book) ? $this->rates->convert($amount, $context->reportingCurrency, $context->range->end, $book['companyId'], connectionId: $book['connectionId']) : null;
    }
}
