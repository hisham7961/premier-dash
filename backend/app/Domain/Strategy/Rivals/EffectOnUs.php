<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Rivals;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Comparable\ComparablePrices;
use App\Domain\Intelligence\Comparable\StatedPrice;
use App\Domain\Intelligence\WhatIf\Assumption;
use App\Domain\Intelligence\WhatIf\Lever;
use App\Domain\Intelligence\WhatIf\SimulationEngine;
use App\Domain\Money\Money;
use App\Domain\Strategy\Ports\ReadsTheLaw;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\StrategyItemMatch;
use App\Models\StrategyRivalChange;
use App\Models\StrategyRivalItem;
use App\Models\StrategyRivalOutlook;
use App\Models\StrategyRivalPrice;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * What something a competitor did, or may do, would come to for us in several cases.
 *
 * Nobody has measured how our customers answer to their prices, so the cases are suppositions and called
 * that. Each is worked out by the same engine as every other supposition, over the figures of the offer
 * that stands beside theirs. Nothing here changes a price of ours or proposes one.
 */
final readonly class EffectOnUs
{
    /** Where nobody supposes anything else: our sales stay, lose a tenth, lose a quarter. */
    public const SUPPOSED = [['volume' => 0, 'price' => 0], ['volume' => -10, 'price' => 0], ['volume' => -25, 'price' => 0]];

    private const DAYS = 90;

    private const OF_AN_ARTICLE = ['revenue', 'cost_of_sales', 'gross_profit', 'margin_percent', 'qty_ordered'];

    private const OF_ITS_STOCK = ['stock_quantity', 'stock_cover_days'];

    public function __construct(
        private OurOffers $offers,
        private Comparison $comparison,
        private ComparablePrices $prices,
        private SimulationEngine $engine,
        private EntityClock $clock,
        private ReadsTheLaw $law,
    ) {}

    /**
     * @param  list<array{volume: int, price: int}>  $suppose  percent, by which our sales and our own price would move
     * @return array{effect: array<string, mixed>, needs: list<string>}
     */
    public function of(Knowledge $who, StrategyRivalChange|StrategyRivalOutlook $about, User $reader, array $suppose = self::SUPPOSED): array
    {
        $today = CarbonImmutable::parse($this->clock->today($who->company)->toDateString());
        $days = DateRange::of($today->subDays(self::DAYS - 1), $today);
        [$offer, $match] = $this->besideIt($who, $about->item);
        $isArticle = $offer?->kind === StrategyRivalItem::PRODUCT;
        $effect = [
            'days' => $days, 'offer' => $offer === null ? null : ['key' => $offer->key, 'name' => $offer->name, 'name_ar' => $offer->nameAr, 'kind' => $offer->kind],
            'match' => $match === null ? null : ['id' => (int) $match->id, 'verdict' => $match->verdict, 'state' => $match->state],
            'why_none' => $offer === null ? Said::of($about->item === null ? 'strategy_rivals.effect.about_no_article' : 'strategy_rivals.effect.beside_none_of_ours') : null,
            'position' => $offer === null ? null : $this->position($who, $offer, $match, $about),
            'accounts' => $isArticle ? array_map(fn (array $one): array => $this->account($one, $suppose), $this->figures($who, $offer, $days, $today)) : [],
            'subscriptions' => $offer !== null && ! $isArticle ? $this->subscriptions($who, $days, $suppose) : null,
            'law' => $this->law($who, $about, $reader),
            'limits' => array_values(array_filter([
                Said::of('strategy_rivals.effect.supposed'), Said::of('strategy_rivals.effect.no_cause'),
                $match?->state === StrategyItemMatch::SUGGESTED ? Said::of('strategy_rivals.compare.nobody_looked_at_the_match') : null,
                $match?->verdict === StrategyItemMatch::SUBSTITUTE ? Said::of('strategy_rivals.compare.a_substitute') : null,
                Said::of('strategy_rivals.effect.commitments'),
            ])),
            'responses' => Responses::to($about, $offer !== null, $isArticle),
        ];
        $needs = match (true) {
            $offer === null => [],
            $isArticle => $this->offers->needs($who, ...[...self::OF_AN_ARTICLE, ...self::OF_ITS_STOCK]),
            default => $this->offers->needs($who, 'recurring_revenue', 'active_subscriptions'),
        };

        return ['effect' => $effect, 'needs' => array_values(array_unique([...$needs, ...$offer->needs ?? [], ...$effect['law'] === null ? [] : [Permissions::LEGAL_VIEW]]))];
    }

    /** @return array{?OurOffer, ?StrategyItemMatch} */
    private function besideIt(Knowledge $who, ?StrategyRivalItem $item): array
    {
        $offers = $this->offers->of($who);
        $matches = $item === null ? collect() : StrategyItemMatch::query()->where('strategy_rival_item_id', $item->id)->where('verdict', '!=', StrategyItemMatch::REFUSED)->get()
            ->filter(static fn (StrategyItemMatch $one): bool => isset($offers[$one->offer_key]))
            ->sortBy(static fn (StrategyItemMatch $one): array => [$one->state === StrategyItemMatch::CONFIRMED ? 0 : 1, $one->verdict === StrategyItemMatch::EXACT ? 0 : 1, $one->id]);
        $match = $matches->first();

        return [$match === null ? null : $offers[$match->offer_key], $match];
    }

    /** @return array{now: mixed, after: mixed, among: mixed, why_none: ?Said} where we stand beside them, and where a forecast would put us */
    private function position(Knowledge $who, OurOffer $offer, StrategyItemMatch $match, StrategyRivalChange|StrategyRivalOutlook $about): array
    {
        $item = $about->item;
        $prices = Comparison::latest([(int) $item->id])[(int) $item->id] ?? [];
        $price = $prices[StrategyRivalPrice::OFFER] ?? $prices[StrategyRivalPrice::LIST] ?? null;
        [$currency, $companyId] = $this->offers->money($who);
        $now = $this->comparison->pair($offer, $item, $price, $match->verdict, $currency, $companyId);
        $after = null;

        if ($about instanceof StrategyRivalOutlook && $about->forecast !== null && $now?->compares() && $price !== null) {
            $theirs = Comparison::stated($item, $price);
            $expected = Money::of(array_last($about->forecast['points'])['value'], $about->basis['currency']);
            // At the rate of today: nobody knows the one of the day it is expected for.
            $after = $this->prices->between($offer->price, new StatedPrice($expected, $theirs->on, $theirs->measure, $theirs->period, $theirs->place, $theirs->tax, $theirs->shipping, $theirs->shippingAmount), $currency, $companyId, $now->basis === 'per_pack');
        }

        return [
            'now' => $now?->compares() ? $now : null, 'after' => $after?->compares() ? $after : null,
            'why_none' => $now?->compares() ? null : Said::of('strategy_rivals.compare.'.($now->why[0] ?? ($offer->price === null ? 'no_price_of_ours' : 'no_price_of_theirs'))),
        ];
    }

    /** @return list<array{company_id: ?int, name: ?string, figures: array<string, Metric>, stock: array<string, Metric>}> */
    private function figures(Knowledge $who, OurOffer $offer, DateRange $days, CarbonImmutable $today): array
    {
        $stock = $this->offers->ofTheProduct($who, $offer, self::OF_ITS_STOCK, DateRange::of($today, $today));

        return array_map(
            static fn (array $one, int $at): array => $one + ['stock' => $stock[$at]['figures']],
            $sold = $this->offers->ofTheProduct($who, $offer, self::OF_AN_ARTICLE, $days), array_keys($sold),
        );
    }

    /**
     * @param  array{company_id: ?int, name: ?string, figures: array<string, Metric>, stock: array<string, Metric>}  $one
     * @param  list<array{volume: int, price: int}>  $suppose
     * @return array<string, mixed>
     */
    private function account(array $one, array $suppose): array
    {
        $why = Said::of('strategy_rivals.effect.not_of_one_article');
        $none = Metric::missing(Unavailable::DATA_NOT_AVAILABLE, $why->in('en'), $why->in('ar'));
        $baseline = [
            'revenue' => $one['figures']['revenue'], 'cost_of_sales' => $one['figures']['cost_of_sales'], 'gross_profit' => $one['figures']['gross_profit'],
            'gross_margin_percent' => $one['figures']['margin_percent'], 'operating_expenses' => $none, 'net_profit' => $none,
        ];

        return [
            'company_id' => $one['company_id'], 'name' => $one['name'],
            'now' => ['revenue' => $baseline['revenue'], 'gross_profit' => $baseline['gross_profit'], 'margin_percent' => $baseline['gross_margin_percent'], 'quantity' => $one['figures']['qty_ordered'],
                'stock' => $one['stock']['stock_quantity'], 'stock_cover_days' => $one['stock']['stock_cover_days']],
            'cases' => array_map(function (array $case) use ($baseline, $one): array {
                $worked = $this->engine->under($baseline, self::assumed($case));

                return [
                    ...$case, 'revenue' => $worked['scenario']['revenue'], 'gross_profit' => $worked['scenario']['gross_profit'], 'margin_percent' => $worked['scenario']['gross_margin_percent'],
                    'revenue_change' => $worked['impact']['revenue']['change'], 'gross_profit_change' => $worked['impact']['gross_profit']['change'],
                    'stock_cover_days' => self::cover($one['stock']['stock_cover_days'], $case['volume']),
                ];
            }, $suppose),
        ];
    }

    /**
     * Plans are not cut by article in the books, so what is told is told of all subscriptions together.
     *
     * @param  list<array{volume: int, price: int}>  $suppose
     * @return array<string, mixed>
     */
    private function subscriptions(Knowledge $who, DateRange $days, array $suppose): array
    {
        $revenue = $this->offers->figure($who, 'recurring_revenue', $days)->metric;

        return [
            'recurring_revenue' => $revenue, 'active' => $this->offers->figure($who, 'active_subscriptions', $days)->metric, 'of_all_plans' => Said::of('strategy_rivals.effect.of_all_plans'),
            'cases' => array_map(fn (array $case): array => [...$case, 'recurring_revenue' => $this->engine->revenueUnder($revenue, self::assumed($case))], $suppose),
        ];
    }

    /** What is on record of the country it is about, for who may read it. */
    private function law(Knowledge $who, StrategyRivalChange|StrategyRivalOutlook $about, User $reader): ?array
    {
        $places = $about->party->markets;
        $markets = array_values(array_intersect(OurMarkets::of($who), $places));

        if (count($markets) !== 1 || ! CompanyAuthority::holdsForEntity($reader, Permissions::LEGAL_VIEW, (int) $who->company->id)) {
            return null;
        }

        return ['country' => $markets[0], 'standing' => $this->law->standing($who->company, $markets[0], null)];
    }

    /**
     * @param  array{volume: int, price: int}  $case
     * @return list<Assumption>
     */
    private static function assumed(array $case): array
    {
        return [Assumption::of(Lever::SALES_VOLUME, $case['volume']), ...$case['price'] === 0 ? [] : [Assumption::of(Lever::SELLING_PRICE, $case['price'])]];
    }

    /** Stock that lasted ten days lasts longer where less is sold. */
    private static function cover(Metric $now, int $volume): Metric
    {
        $days = $now->isRange() ? null : $now->decimal();

        if ($days === null || $volume <= -100) {
            return $now->isAvailable() ? Metric::missing(Unavailable::WORKED_OUT_FROM_AN_UNKNOWN, Said::of('strategy_rivals.effect.nothing_sold')->in('en'), Said::of('strategy_rivals.effect.nothing_sold')->in('ar')) : $now;
        }

        $basis = Said::of('strategy_rivals.effect.cover_basis');

        return Metric::estimated(BigDecimal::of($days)->multipliedBy(100)->dividedBy(100 + $volume, 1, RoundingMode::HalfUp), $basis->in('en'), [], $basis->in('ar'))->asSureAs($now);
    }
}
