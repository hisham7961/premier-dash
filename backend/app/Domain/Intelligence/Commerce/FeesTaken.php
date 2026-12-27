<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Commerce;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\Told\ToldSources;
use App\Domain\Intelligence\Told\WhatAnOrderLeaves as Kind;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\Money;
use App\Domain\Money\MoneySum;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * What a store and its payments take of what is sold there, as a part of one: worked out from the orders whose fees are
 * all told, over what those same orders came to. An order that still waits for its settlement is on neither side.
 */
final readonly class FeesTaken
{
    public BigDecimal $part;

    /**
     * @param  Money  $sold  what the orders came to whose fees are told, and what was taken of them
     * @param  int  $known  of how many orders the fees are told, out of `$of`
     */
    public function __construct(public int $company, public Money $sold, public Money $taken, public int $known, public int $of)
    {
        $this->part = $taken->amount->dividedBy($sold->amount, 6, RoundingMode::HalfUp);
    }

    /**
     * @param  list<int>|null  $stores
     * @return array<int, self> by store, in the currency most of its orders are in. A store of which no fee is told is not in it
     */
    public static function in(MetricContext $context, ?array $stores = null): array
    {
        $orders = FactSource::query(ToldSources::STORE_LEFT, $context)->whereIn('f.kind', [Kind::SALE, Kind::PAYMENT_FEE, Kind::MARKETPLACE_FEE])->when($stores !== null, static fn ($some) => $some->whereIn('f.connect_source_id', $stores))
            ->groupBy('f.parent_id', 'f.legal_entity_id', 'f.connect_source_id', 'h.currency')->selectRaw("f.legal_entity_id as company, f.connect_source_id as store, h.currency, sum(f.amount) filter (where f.kind = 'sale') as sold, coalesce(sum(f.amount) filter (where f.kind <> 'sale'), 0) as taken,
                count(*) filter (where f.kind <> 'sale') as fees, count(*) filter (where f.amount is null or f.kind <> 'sale' and f.currency <> h.currency) as untold");
        $rows = DB::query()->fromSub($orders, 'o')->groupBy('o.company', 'o.store', 'o.currency')->orderByRaw('count(*)')
            ->selectRaw('o.company, o.store, o.currency, count(*) as of, count(*) filter (where o.untold = 0) as known, count(*) filter (where o.untold = 0 and o.fees > 0) as told, sum(o.sold) filter (where o.untold = 0) as sold, sum(o.taken) filter (where o.untold = 0) as taken')->get();

        return $rows->filter(static fn (stdClass $one): bool => (int) $one->told > 0 && BigDecimal::of($one->sold)->isPositive())
            ->mapWithKeys(static fn (stdClass $one): array => [(int) $one->store => new self((int) $one->company, Money::of($one->sold, trim($one->currency)), Money::of($one->taken, trim($one->currency)), (int) $one->known, (int) $one->of)])->all();
    }

    /**
     * What several stores take together, out of a hundred: each by the orders whose fees are told, in one currency.
     *
     * @param  array<int, self>  $these
     */
    public static function together(array $these, MetricContext $context, CurrencyConverter $rates): Metric
    {
        [$sold, $taken] = [new MoneySum($context->reportingCurrency, $rates), new MoneySum($context->reportingCurrency, $rates)];

        foreach ($these as $one) {
            $book = FactSource::bookOf($one->company)['companyId'];
            $sold->addMoney($one->sold, $context->range->end, $book);
            $taken->addMoney($one->taken, $context->range->end, $book);
        }

        if ($these === [] || ! $sold->isComplete() || ! $taken->isComplete()) {
            return $these === [] ? Metric::unavailable(Unavailable::NOBODY_RECORDED_IT) : Metric::summed($sold->isComplete() ? $taken : $sold);
        }

        $all = new self(0, $sold->total(), $taken->total(), array_sum(array_column($these, 'known')), array_sum(array_column($these, 'of')));

        return $all->under(Metric::ok(BigDecimal::of($all->percent())));
    }

    public function percent(): string
    {
        return (string) $this->part->multipliedBy(100)->toScale(2, RoundingMode::HalfUp);
    }

    /** A figure that rests on this, no surer than it is: where orders still wait for their fees it is an estimate, and says from how many. */
    public function under(Metric $figure): Metric
    {
        $with = ['n' => $this->known, 'of' => $this->of];

        return $this->known === $this->of ? $figure : $figure->doubted((string) __('enterprise_commerce.fees_of_some', $with, 'en'), (string) __('enterprise_commerce.fees_of_some', $with, 'ar'));
    }
}
