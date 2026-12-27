<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Marketing;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\Told\Telling;
use App\Domain\Intelligence\Told\ToldSources;

/**
 * How many orders the accounts claim together, against how many the shops had: over the days all the shops are known for,
 * and of the companies that advertise. A whole month of claims beside a shop that is read since last week would say
 * nothing but that.
 */
final readonly class ClaimsAndOrders
{
    private function __construct(public Metric $claimed, public Metric $orders, public string $from, public string $to, public bool $isPart) {}

    /**
     * @param  array<string, list<scalar>>  $filters  of the claims alone: an order belongs to no account
     * @return ?self null where nobody can say how many orders there were
     */
    public static function of(AdFigures $figures, array $filters = []): ?self
    {
        $its = $figures->ofCompanies(array_values(array_diff($figures->companies(), Telling::of(ToldSources::AD_DAYS, $figures->context())->without())));
        $known = $its->companies() === [] ? null : $its->whereShopsAreKnown();

        if ($known === null) {
            return null;
        }

        $orders = $known->totals(['store_order_count'])['store_order_count'];
        $claimed = $known->totals(['attributed_orders'], $filters)['attributed_orders'];

        return ! $orders->isAvailable() || $orders->isEstimated() || ! $claimed->isAvailable() ? null
            : new self($claimed, $orders, $known->days()->startDate(), $known->days()->endDate(), $known !== $its);
    }
}
