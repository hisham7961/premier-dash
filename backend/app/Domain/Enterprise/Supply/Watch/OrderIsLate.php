<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply\Watch;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Enterprise\Supply\Purchases;
use App\Domain\Enterprise\Supply\Suppliers;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use Carbon\CarbonImmutable;

/** Orders whose promised day passed and of which something is still to come. One that came in part is late once. */
final class OrderIsLate extends OverSupply
{
    protected const USUAL = ['days' => '3', 'urgent' => '14'];

    protected const SCALES = ['days', 'urgent'];

    public function key(): string
    {
        return 'supply_order_is_late';
    }

    protected function look(MetricContext $context, array $companies, bool $withBooks): array|Unavailable
    {
        $today = BusinessTime::today()->toDateString();
        $found = [];

        foreach (Purchases::of($companies, ...[...Suppliers::year(), $withBooks]) as $one) {
            $days = ! $one->isOpen() || $one->promisedOn === null || $one->promisedOn >= $today ? 0 : (int) CarbonImmutable::parse($one->promisedOn)->diffInDays(CarbonImmutable::parse($today));

            if ($days < max(1, (int) $this->at('days'))) {
                continue;
            }

            $found[] = $this->found('late', ['number' => $one->number, 'name' => $one->supplierName, 'day' => (string) $one->promisedOn, 'n' => (string) $days], $days >= (int) $this->at('urgent') ? Insight::URGENT : Insight::NOTABLE, 'overview', ['days_late' => $days], $days, $one->origin.'|'.$one->key, 'told');
        }

        usort($found, static fn (Insight $one, Insight $other): int => $other->weight <=> $one->weight);

        return array_slice($found, 0, self::MOST);
    }
}
