<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring\Watch;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Freshness;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\Scopes\CompanyScope;
use Carbon\CarbonImmutable;

/**
 * Orders the accounts still have to catch up with.
 *
 * Odoo itself says when an order has something to be invoiced, by the policy of what was sold, and
 * that is what is read. A few days are allowed for the paperwork; how many is a setting.
 */
final class InvoiceWatcher implements Watcher
{
    public const NOT_INVOICED = 'orders_wait_to_be_invoiced';

    public const NO_BILL = 'purchases_wait_for_their_bill';

    public const NOT_READ = 'orders_were_never_read';

    private const TO_INVOICE = 'to invoice';

    public function subject(): string
    {
        return MonitoringSubjects::MISSING_INVOICES;
    }

    public function look(Look $at): Sightings
    {
        $seen = new Sightings;
        $why = $at->whyNoDocuments();

        if ($why !== null) {
            return $seen->couldNotLook($why);
        }

        $before = CarbonImmutable::parse($at->today)
            ->subDays(max(0, (int) config('premier.legal.monitoring.days_to_invoice', 7)))
            ->toDateString();

        foreach ($at->companyIds as $company) {
            $sales = SalesOrder::query()
                ->withoutGlobalScope(CompanyScope::class)
                ->where('company_id', $company)
                ->whereIn('state', SalesOrder::ELIGIBLE_STATES)
                ->where('invoice_status', self::TO_INVOICE)
                // A subscription is invoiced on its own dates, and is always about to be.
                ->where(static fn ($q) => $q->whereNull('is_subscription')->orWhere('is_subscription', false))
                ->where('date_order', '<', $before);

            $purchases = PurchaseOrder::query()
                ->withoutGlobalScope(CompanyScope::class)
                ->where('company_id', $company)
                ->whereIn('state', PurchaseOrder::ELIGIBLE_STATES)
                ->where('invoice_status', self::TO_INVOICE)
                ->where('receipt_status', 'full')
                ->where('date_order', '<', $before);

            foreach ([
                [self::NOT_INVOICED, 'sales_order', $sales, Permissions::SALES_VIEW, '/orders', 'sales_orders'],
                [self::NO_BILL, 'purchase_order', $purchases, Permissions::PURCHASES_VIEW, '/purchase-orders', 'purchase_orders'],
            ] as [$code, $kind, $orders, $needs, $link, $step]) {
                if (! Freshness::hasEverSynced([$step], [$company])) {
                    $seen->couldNotLook(self::NOT_READ, $company);

                    continue;
                }

                $seen->saw(new Sighting(
                    $code,
                    Sighting::records($kind, $orders->clone()->orderBy('id')->limit(Sighting::LISTED)->pluck('id')),
                    $company,
                    [$needs],
                    $link,
                    howMany: $orders->clone()->count(),
                ));
            }
        }

        return $seen;
    }
}
