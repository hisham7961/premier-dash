<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Detectors;

use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\NotificationTypes;
use App\Models\Payment;
use App\Models\Scopes\CompanyScope;
use Carbon\CarbonImmutable;

/**
 * Money in.
 *
 * Inbound customer payments only, and never an internal transfer: moving cash between two
 * of the owner's own accounts is not income, and alerting on it would be counting the same
 * money twice — once as a receipt and once as whatever it already was.
 */
final class LargePaymentDetector implements Detector, ReportsTruncation
{
    use MoneyPhrase;
    use ReadsTheMirror;

    public function type(): string
    {
        return NotificationTypes::LARGE_PAYMENT;
    }

    public function detect(DetectionWindow $window): iterable
    {
        // Largest first, for the same reason as the order detector: the per-person amount
        // threshold comes later, so a dropped small payment would most likely have been
        // filtered out regardless. atMost() records that anything was dropped.
        $payments = $this->atMost(
            Payment::query()
                ->withoutGlobalScope(CompanyScope::class)
                ->where('payment_type', 'inbound')
                ->where('is_internal_transfer', false)
                ->whereIn('state', ['paid', 'in_process', 'posted'])
                ->where('synced_at', '>=', $window->appearedSince())
                ->orderByDesc('amount'),
            $this->readLimit(),
        );

        foreach ($payments as $payment) {
            $amount = (string) $payment->amount;
            $currency = (string) $payment->currency_code;
            $payer = $this->partyName($payment->partner_name, 'a customer');
            $money = $this->phrase($amount, $currency);
            $date = $payment->date !== null ? CarbonImmutable::parse($payment->date) : null;

            yield new Candidate(
                type: $this->type(),
                companyId: (int) $payment->company_id,
                dedupeKey: "payment:{$payment->id}:received",
                severity: 'success',
                title: 'Payment received',
                titleAr: 'تم استلام دفعة',
                body: $money.' from '.self::isolated($payer).'.',
                bodyAr: $money.' من '.self::isolated($payer).'.',
                data: [
                    'payment_id' => (int) $payment->id,
                    'reference' => $payment->name,
                    'payer' => $payment->partner_name,
                    'amount' => $amount,
                    'currency' => $currency,
                    'date' => $date?->toDateString(),
                ],
                deepLink: '/finance',
                amount: $amount,
                amountCurrency: $currency,
                amountDate: $date,
                occurredAt: $date,
            );
        }
    }
}
