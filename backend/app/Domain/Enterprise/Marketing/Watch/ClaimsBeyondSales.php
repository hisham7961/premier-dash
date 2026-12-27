<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Marketing\Watch;

use App\Domain\Access\Permissions;
use App\Domain\Enterprise\Marketing\AdFigures;
use App\Domain\Enterprise\Marketing\ClaimsAndOrders;
use App\Domain\Enterprise\Marketing\Pooled;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use Brick\Math\RoundingMode;

/** The accounts claim more orders together than the shops had: some are claimed twice, or by a count that is wrong. */
final class ClaimsBeyondSales extends OverAdvertising
{
    /** By how many of a hundred, and out of how many orders at least. */
    protected const USUAL = ['percent' => '10', 'orders' => '30'];

    protected const SCALES = ['percent'];

    public function key(): string
    {
        return 'ad_claims_beyond_sales';
    }

    public function alsoNeeds(Insight $found): array
    {
        return [Permissions::ENTERPRISE_VIEW_COMMERCE];
    }

    protected function look(AdFigures $figures): array|Unavailable
    {
        $its = ClaimsAndOrders::of($figures);

        if ($its === null) {
            return Unavailable::metricUnavailable($figures->totals(['attributed_orders'])['attributed_orders']->isAvailable() ? 'store_order_count' : 'attributed_orders');
        }

        [$claimed, $orders] = [self::number($its->claimed), self::number($its->orders)];

        $by = Pooled::moved($its->orders, $its->claimed);

        if ($by === null || $orders->isLessThan($this->at('orders')) || $by->isLessThanOrEqualTo($this->at('percent'))) {
            return [];
        }

        return [$this->found('claims.title', self::say('found.claims.body', ['claimed' => (string) $claimed->toScale(0, RoundingMode::HalfUp), 'orders' => (string) $orders]), Insight::NOTABLE, 'claims', ['percent' => (string) $by, 'claimed' => (string) $claimed, 'orders' => (string) $orders], $by, null, Insight::UP, $its->isPart ? [self::both(self::say('found.claims.days', ['from' => $its->from, 'to' => $its->to]))] : [])];
    }
}
