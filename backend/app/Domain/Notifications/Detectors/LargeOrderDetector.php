<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Detectors;

use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\NotificationTypes;
use App\Models\SalesOrder;
use App\Models\Scopes\CompanyScope;
use Carbon\CarbonImmutable;

/**
 * A sales order has been confirmed.
 *
 * Confirmed, not quoted: a quotation is a hope, and an alert for every draft would make the
 * channel worthless. States 'sale' and 'done' are Odoo's confirmed states.
 *
 * No amount threshold is applied here — that is a per-person setting, and the dispatcher
 * applies each recipient's own. This detector's job is to notice, in the order's own
 * currency, and to say when the order was placed so the rate used for any comparison is the
 * rate of that day.
 */
final class LargeOrderDetector implements Detector, ReportsTruncation
{
    use MoneyPhrase;
    use ReadsTheMirror;

    public function type(): string
    {
        return NotificationTypes::LARGE_ORDER;
    }

    public function detect(DetectionWindow $window): iterable
    {
        // Largest first, because the per-person amount threshold is applied downstream:
        // if the limit has to drop anything, the ones it drops are the least likely to have
        // passed a threshold anyway. atMost() records that it dropped them.
        $orders = $this->atMost(
            SalesOrder::query()
                ->withoutGlobalScope(CompanyScope::class)
                // A company the owner has taken out of Premier raises no alerts about itself:
                // V3 §9, the same rule `activeCompanyIds()` exists for and that the stock
                // detectors already follow. Dropping the global scope is right here — a
                // detector runs for no reader and has no request scope to read — but dropping
                // it left nothing at all, and `canAccessCompany()` downstream checks the grant
                // and `is_active`, never `is_selected`, so a deselected company's orders still
                // reached a phone.
                ->whereIn('company_id', $this->activeCompanyIds($window))
                ->whereIn('state', ['sale', 'done'])
                ->where('synced_at', '>=', $window->appearedSince())
                ->orderByDesc('amount_total'),
            $this->readLimit(),
        );

        foreach ($orders as $order) {
            $amount = (string) $order->amount_total;
            $currency = (string) $order->currency_code;
            $customer = $this->partyName($order->partner_name, 'a customer');
            $money = $this->phrase($amount, $currency);

            yield new Candidate(
                type: $this->type(),
                companyId: (int) $order->company_id,
                // The order, not the run: re-reading the same order tomorrow produces the
                // same key and so produces nothing.
                dedupeKey: "sales_order:{$order->id}:confirmed",
                severity: 'success',
                title: 'Order '.self::isolated($order->name).' confirmed',
                titleAr: 'تم تأكيد الطلب '.self::isolated($order->name),
                body: $money.' from '.self::isolated($customer).'.',
                bodyAr: $money.' من '.self::isolated($customer).'.',
                data: [
                    'sales_order_id' => (int) $order->id,
                    'number' => (string) $order->name,
                    'customer' => $order->partner_name,
                    'amount' => $amount,
                    'currency' => $currency,
                    'date_order' => $order->date_order?->toDateString(),
                ],
                deepLink: "/orders/{$order->id}",
                amount: $amount,
                amountCurrency: $currency,
                amountDate: $order->date_order !== null
                    ? CarbonImmutable::parse($order->date_order)
                    : null,
                occurredAt: $order->date_order !== null
                    ? CarbonImmutable::parse($order->date_order)
                    : null,
            );
        }
    }
}
