<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Marketing\Watch;

use App\Domain\Intelligence\Insights\Detector;

/** Everything a guardian may ask of advertising, by the key of what it finds. */
final class Questions
{
    /** @var array<string, class-string<OverAdvertising>> */
    public const ALL = [
        'ad_budget_was_moved' => BudgetWasMoved::class, 'ad_people_tire_of_it' => PeopleTireOfIt::class, 'ad_spend_leaves_its_plan' => SpendLeavesItsPlan::class, 'ad_claims_beyond_sales' => ClaimsBeyondSales::class, 'ad_new_customers_cost_more' => NewCustomersCostMore::class,
    ];

    public static function detector(string $key): ?Detector
    {
        return isset(self::ALL[$key]) ? app(self::ALL[$key]) : null;
    }
}
