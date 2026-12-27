<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\WhatIf\Coming;

use App\Domain\Enterprise\Views\Unit;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Strategy\Said;

/** One figure of which it is said what may come: which of the registry, by the week or the month, and in what it is told. */
final readonly class ForecastFigure
{
    public const string MONEY = 'money';

    private function __construct(public string $key, public string $area, public string $metric, public string $grain, public ?string $unit, public ?bool $isMoreBetter, public bool $isFromTheRegistry = true, public ?Said $name = null) {}

    /** How long the middle case of a process takes, by the month. */
    public static function ofAProcess(string $key, Said $name): self
    {
        return new self($key, 'excellence', '', 'month', Unit::HOURS, false, false, $name);
    }

    /** @return array<string, self> by their key, the one that leads in its area first */
    public static function all(): array
    {
        static $all = null;

        if ($all === null) {
            $all = [];

            foreach ([
                new self('store_sales', 'marketing', 'store_sales_net', 'week', self::MONEY, true), new self('ad_spend', 'marketing', 'ad_spend', 'week', self::MONEY, null),
                new self('new_customer', 'marketing', 'ad_cost_per_new_customer', 'week', self::MONEY, false), new self('ad_return', 'marketing', 'marketing_efficiency', 'week', Unit::TIMES, true),
                new self('orders', 'commerce', 'store_order_count', 'week', null, true), new self('items', 'commerce', 'store_items_sold', 'week', null, true), new self('order_value', 'commerce', 'average_store_order', 'week', self::MONEY, true),
                new self('parcels', 'supply', 'parcels_sent', 'week', null, null), new self('parcel_days', 'supply', 'average_parcel_days', 'week', Unit::DAYS, false), new self('parcel_cost', 'supply', 'parcel_cost', 'week', self::MONEY, false),
                new self('revenue', 'technology', 'subscriber_revenue_monthly', 'month', self::MONEY, true, false), new self('subscribers', 'technology', 'subscribers', 'month', null, true, false),
                new self('service_cost', 'technology', 'service_cost', 'month', self::MONEY, false), new self('service_use', 'technology', 'service_use', 'month', null, null),
            ] as $one) {
                $all[$one->key] = $one;
            }
        }

        return $all;
    }

    /** @return array<string, self> */
    public static function of(string $area): array
    {
        return array_filter(self::all(), static fn (self $one): bool => $one->area === $area);
    }

    /** @return list<string> the rights it rests on */
    public function needs(): array
    {
        return array_values(array_unique(array_merge(...array_map(static fn (string $one): array => MetricRegistry::get($one)->needs(), [$this->metric, ...MetricRegistry::componentsOf($this->metric)]))));
    }
}
