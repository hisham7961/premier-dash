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
                // A company the owner has taken out of Premier raises no alerts about itself:
                // V3 §9, the same rule `activeCompanyIds()` exists for and that the stock
                // detectors already follow. Dropping the global scope is right here — a
                // detector runs for no reader and has no request scope to read — but dropping
                // it left nothing at all, and `canAccessCompany()` downstream checks the grant
                // and `is_active`, never `is_selected`, so a deselected company's orders still
                // reached a phone.
                ->whereIn('company_id', $this->activeCompanyIds($window))
                ->where('payment_type', 'inbound')
                ->where('is_internal_transfer', false)
                // The constant, not a second copy of it. This line used to carry its own
                // list — the same three values, which was the same list minus `reconciled` —
                // so the detector and every KPI built on scopeSettled() would have disagreed
                // the moment either changed.
                ->whereIn('state', Payment::SETTLED_STATES)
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
