<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Marketing;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Commerce\CostsOfASale;
use App\Domain\Intelligence\Economics\Left;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\Told\WhatAnOrderLeaves;
use App\Domain\Strategy\Said;

/**
 * What is left of the sales of the shops after what they cost and after advertising, by the figures and the one engine the
 * pages of selling have. Each cost stands in it once, for the whole company: nothing is spread over channels here.
 */
final readonly class Leftover
{
    /**
     * @param  Left  $after  of all that was ordered, after advertising
     * @param  Metric  $margin  what of a hundred that were ordered is left before advertising, over the orders whose goods have a known cost
     */
    private function __construct(public Left $after, public Metric $margin) {}

    public static function of(AdFigures $figures): self
    {
        $spent = self::open($figures, ['ad_spend']) === [] ? Metric::unavailable(Unavailable::NOT_PERMITTED) : $figures->totals(['ad_spend'])['ad_spend'];

        return new self(CostsOfASale::ofOrdered(self::told($figures), CostsOfASale::part(CostsOfASale::ADVERTISING, $spent)), self::margin($figures));
    }

    /** The sales of orders without a cost over the costs of the others would show a margin nobody made. */
    public static function margin(AdFigures $figures): Metric
    {
        $known = self::told($figures, 'store_orders_with_cost');
        $all = $figures->totals(['store_order_count'])['store_order_count'];
        $share = CostsOfASale::ofOrdered($known)->share;
        [$orders, $with] = [(int) $all->decimal(), (int) $known['store_orders_with_cost']->decimal()];

        if ($known['store_goods_cost']->reason === Unavailable::NOT_PERMITTED || $orders <= $with) {
            return $share->isAvailable() || $all->isAvailable() ? $share : Metric::missingAs($all);
        }

        $words = ['n' => $orders - $with, 'of' => $orders];

        if ($with === 0) {
            return Metric::missing(Unavailable::NOBODY_RECORDED_IT, (string) __('enterprise_metrics.untold.goods', $words, 'en'), (string) __('enterprise_metrics.untold.goods', $words, 'ar'));
        }

        $said = Said::of('enterprise_marketing.overview.margin_of_some', $words);

        return $share->doubted($said->in('en'), $said->in('ar'));
    }

    /** The figure that tells a part of it. */
    public static function figureOf(string $part): string
    {
        return match ($part) {
            WhatAnOrderLeaves::GIVEN_BACK => 'store_given_back_of_orders', CostsOfASale::ADVERTISING => 'ad_spend', default => CostsOfASale::FIGURES[$part],
        };
    }

    /** @return array<string, Metric> of all orders, or with the number of those whose goods have a known cost of these alone */
    private static function told(AdFigures $figures, string ...$ofKnown): array
    {
        $names = [...array_values(CostsOfASale::ORDERED), ...$ofKnown];
        $open = self::open($figures, $names);

        return [...array_fill_keys($names, Metric::unavailable(Unavailable::NOT_PERMITTED)), ...($open === [] ? [] : $figures->totals($open, $ofKnown === [] ? [] : ['cost_known' => ['known']]))];
    }

    /** @param  list<string>  $names  @return list<string> those of them whoever reads may see */
    private static function open(AdFigures $figures, array $names): array
    {
        return $figures->reader() === null ? $names : MetricRegistry::readableBy($figures->reader(), $names);
    }
}
