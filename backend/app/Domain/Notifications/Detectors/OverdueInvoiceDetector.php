<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Detectors;

use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\NotificationTypes;
use App\Models\Invoice;
use App\Models\Scopes\CompanyScope;
use Carbon\CarbonImmutable;

/**
 * A customer invoice has just passed a milestone on its way from late to very late.
 *
 * Nothing *happens* to make an invoice overdue — it becomes overdue because the calendar
 * moved. That makes "which invoices are overdue" the wrong question for an alert: the answer
 * on the day a business installs this is every invoice it has ever let slip, and sending all
 * of them is how a notification channel gets muted in week one. The receivables panel and
 * the ageing report are where a standing position belongs.
 *
 * So the question asked here is "which invoice crossed a line since we last looked" — one,
 * seven, fourteen, thirty, sixty and ninety days late. An invoice that was already 200 days
 * late when the mirror was first filled crossed its lines long ago and is never announced;
 * one that goes from 29 days to 30 overnight is announced that morning. The owner hears
 * about a debt as it worsens, six times at most over three months.
 *
 * Customer invoices only. A credit note carries a residual too, and calling that "overdue"
 * would invert its meaning — it is money owed *to* the customer.
 */
final class OverdueInvoiceDetector implements Detector
{
    use MoneyPhrase;
    use ReadsTheMirror;

    /** @var list<int> */
    private const MILESTONES = [90, 60, 30, 14, 7, 1];

    public function type(): string
    {
        return NotificationTypes::OVERDUE_INVOICE;
    }

    public function detect(DetectionWindow $window): iterable
    {
        $timezone = (string) config('premier.business_timezone', 'Asia/Kuwait');
        $today = $window->businessToday();
        $from = $window->appearedSince()->setTimezone($timezone)->startOfDay();

        // An invoice crosses milestone m on (due date + m days). Working backwards from the
        // days the window covers gives the exact set of due dates that can have crossed
        // anything, which is a handful — rather than reading every unpaid invoice and
        // discarding almost all of them.
        $dueDates = $this->dueDatesCrossingIn($from, $today);

        if ($dueDates === []) {
            return;
        }

        $invoices = Invoice::query()
            ->withoutGlobalScope(CompanyScope::class)
            // A company the owner has taken out of Premier raises no alerts about itself:
            // V3 §9, the same rule `activeCompanyIds()` exists for and that the stock
            // detectors already follow. Dropping the global scope is right here — a
            // detector runs for no reader and has no request scope to read — but dropping
            // it left nothing at all, and `canAccessCompany()` downstream checks the grant
            // and `is_active`, never `is_selected`, so a deselected company's orders still
            // reached a phone.
            ->whereIn('company_id', $this->activeCompanyIds($window))
            ->where('move_type', 'out_invoice')
            ->where('state', 'posted')
            ->where('amount_residual', '>', 0)
            ->whereIn('invoice_date_due', $dueDates)
            ->orderByDesc('amount_residual')
            ->get();

        foreach ($invoices as $invoice) {
            // In the business timezone, because `today` and `from` are business-day
            // boundaries. See ReadsTheMirror::businessDate() for why this cannot go through
            // CarbonImmutable::parse() with a timezone argument.
            $due = $this->businessDate($invoice->invoice_date_due, $timezone);
            $daysOverdue = (int) $due->diffInDays($today);

            if ($daysOverdue < 1) {
                continue;
            }

            $milestone = $this->milestoneFor($daysOverdue);
            $crossedOn = $due->addDays($milestone);

            // The milestone it has most recently passed must be one it passed *inside* this
            // window. Otherwise this is a debt that was already late when we started looking.
            if ($crossedOn->lessThan($from) || $crossedOn->greaterThan($today)) {
                continue;
            }

            $amount = (string) $invoice->amount_residual;
            $currency = (string) $invoice->currency_code;
            $customer = $this->partyName($invoice->partner_name, 'a customer');
            $money = $this->phrase($amount, $currency);
            $number = $invoice->name ?: "#{$invoice->id}";

            yield new Candidate(
                type: $this->type(),
                companyId: (int) $invoice->company_id,
                dedupeKey: "invoice:{$invoice->id}:overdue:{$milestone}",
                severity: $daysOverdue >= 30 ? 'danger' : 'warning',
                title: 'Invoice '.self::isolated($number)." is {$daysOverdue} days overdue",
                titleAr: 'الفاتورة '.self::isolated($number)." متأخرة {$daysOverdue} يوماً",
                body: $money.' still owed by '.self::isolated($customer).'.',
                bodyAr: $money.' لا تزال مستحقة على '.self::isolated($customer).'.',
                data: [
                    'invoice_id' => (int) $invoice->id,
                    'number' => $invoice->name,
                    'customer' => $invoice->partner_name,
                    'amount_outstanding' => $amount,
                    'currency' => $currency,
                    'due_date' => $due->toDateString(),
                    'days_overdue' => $daysOverdue,
                    'milestone' => $milestone,
                ],
                deepLink: "/invoices/{$invoice->id}",
                amount: $amount,
                amountCurrency: $currency,
                // The due date, not today: re-pricing an old debt at today's rate would
                // change what the owner is told purely because a rate moved.
                amountDate: $due,
                days: $daysOverdue,
                daysComparison: 'at_least',
                // The milestone window already bounds this to what has just changed, so
                // there is no backlog to hold back on a first run.
                ageExempt: true,
                announceOnFirstRun: true,
            );
        }
    }

    /**
     * Every due date that can have crossed a milestone between `from` and `today`.
     *
     * @return list<string>
     */
    private function dueDatesCrossingIn(CarbonImmutable $from, CarbonImmutable $today): array
    {
        $dates = [];
        $days = max(0, (int) $from->diffInDays($today));

        for ($offset = 0; $offset <= $days; $offset++) {
            $crossing = $today->subDays($offset);

            foreach (self::MILESTONES as $milestone) {
                $dates[] = $crossing->subDays($milestone)->toDateString();
            }
        }

        return array_values(array_unique($dates));
    }

    /**
     * The highest milestone this invoice has passed. Below the first one it is simply "1",
     * so an invoice one day late still produces a single alert rather than none.
     */
    private function milestoneFor(int $daysOverdue): int
    {
        foreach (self::MILESTONES as $milestone) {
            if ($daysOverdue >= $milestone) {
                return $milestone;
            }
        }

        return 1;
    }
}
