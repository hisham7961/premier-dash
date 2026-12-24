<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Watch;

use App\Domain\Intelligence\FactSource;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * What a business does at all, read from what it recorded in a year.
 *
 * Somebody who sells hours has no shelf, and a guardian that asked them about stock each morning would be
 * taught to be ignored. A question about something the business does not do is left out, with that reason.
 */
final class ShapeOfBusiness
{
    public const STOCK = 'stock';

    public const SUBSCRIPTIONS = 'subscriptions';

    public const PURCHASES = 'purchases';

    public const DELIVERIES = 'deliveries';

    /** What the business has to do for a source to be worth a question. */
    public const BEHIND = [
        FactSource::INVENTORY => self::STOCK, FactSource::SUBSCRIPTIONS => self::SUBSCRIPTIONS,
        FactSource::PURCHASE_LINES => self::PURCHASES, FactSource::PURCHASE_ORDERS => self::PURCHASES, FactSource::RECEIPTS => self::PURCHASES,
        FactSource::DELIVERIES => self::DELIVERIES,
    ];

    /**
     * @param  list<int>  $companyIds
     * @return list<string>
     */
    public function of(array $companyIds): array
    {
        $since = CarbonImmutable::now()->subYear();

        return array_keys(array_filter([
            self::STOCK => DB::table('inventory_balances')->whereIn('company_id', $companyIds)->where('location_usage', 'internal')->where('quantity', '<>', 0)->exists(),
            self::SUBSCRIPTIONS => DB::table('sales_orders')->whereIn('company_id', $companyIds)->where('is_subscription', true)->exists(),
            self::PURCHASES => DB::table('purchase_orders')->whereIn('company_id', $companyIds)->where('date_order', '>=', $since)->exists(),
            self::DELIVERIES => DB::table('shipments')->whereIn('company_id', $companyIds)->where('scheduled_date', '>=', $since)->exists(),
        ]));
    }
}
