<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit\Checks;

use App\Domain\Access\Permissions;
use App\Domain\Business\Subscriptions\BillingPeriod;
use App\Domain\Business\Subscriptions\SubscriptionCoverage;
use App\Domain\Business\Subscriptions\SubscriptionSources;
use App\Domain\Business\Subscriptions\SubscriptionState;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\CompanyBooks;
use App\Domain\Intelligence\Audit\CompanyCheck;
use App\Domain\Intelligence\Audit\Fact;
use App\Domain\Intelligence\Audit\Link;
use App\Domain\Intelligence\Audit\Suspects;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Quality\Finding;
use App\Models\Invoice;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Subscriptions beside the invoices they should have produced.
 *
 * What a subscription was worth and whether it was running on a day come from the record this
 * platform keeps, which begins when it began watching. Odoo holds only how each one stands now, so
 * a month nobody watched is not examined and is never reported as having nothing wrong.
 */
final class SubscriptionRevenue extends CompanyCheck
{
    /** An invoice run a few days late is not a missing invoice. */
    private const GRACE_DAYS = 7;

    public function key(): string
    {
        return 'subscription_revenue';
    }

    public function title(): array
    {
        return self::said('Subscriptions and their invoices', 'الاشتراكات وفواتيرها');
    }

    public function method(): array
    {
        return self::said(
            'Each subscription observed in the period is compared with the invoices that quote its number. Reported are a running one with no invoice a full billing cycle and '.self::GRACE_DAYS.' days after the last, an invoice dated while the subscription was paused, ended or replaced, and an invoice whose total before tax is not one cycle at the recorded monthly amount. A first invoice, one that quotes several orders and a cycle counted in weeks or days are not judged on their total.',
            'يُقارَن كل اشتراك لوحظ في الفترة بالفواتير التي تذكر رقمه. ويُذكَر اشتراك جارٍ مضت على آخر فاتورة له دورة كاملة و'.self::GRACE_DAYS.' أيام دون فاتورة، وفاتورة صدرت والاشتراك موقوف أو منتهٍ أو مستبدَل، وفاتورة لا يساوي إجماليها قبل الضريبة دورة واحدة بالمبلغ الشهري المسجَّل. ولا يُحكَم على إجمالي أول فاتورة، ولا فاتورة تذكر أكثر من أمر، ولا دورة تُحسَب بالأسابيع أو الأيام.',
        );
    }

    public function severity(): string
    {
        return Insight::NOTABLE;
    }

    public function confidence(): string
    {
        return Finding::WARNING;
    }

    public function remediation(): array
    {
        return self::said(
            'Open the subscription in Odoo. Issue the invoice that is overdue, or close or pause the subscription if the customer has left. Where the totals differ, check for a discount, a part month or a price that changed on one side only.',
            'افتح الاشتراك في أودو. وأصدِر الفاتورة المتأخرة، أو أغلِق الاشتراك أو أوقفه إن كان العميل قد غادر. وحيث يختلف الإجمالي فابحث عن خصم أو جزء من شهر أو سعر تغيّر في جهة واحدة.',
        );
    }

    public function permission(): ?string
    {
        return Permissions::SALES_VIEW_SUBSCRIPTIONS;
    }

    protected function examineBooks(CompanyBooks $books): CheckResult
    {
        if (! SubscriptionSources::anyDiscovered([$books->companyId])) {
            $absence = SubscriptionSources::absenceReason([$books->companyId]);

            return CheckResult::notChecked(self::said(
                $absence['en'] ?? 'This Odoo account records no subscriptions.',
                $absence['ar'] ?? 'لا يسجّل حساب أودو هذا أي اشتراكات.',
            ), CheckResult::SOURCE_NOT_HELD);
        }

        if (! $books->hasRead('sales_orders', 'invoices')) {
            return self::unread(
                'Subscriptions and invoices are both needed here, and one of them has never been synchronised.',
                'يحتاج هذا الفحص إلى الاشتراكات والفواتير معاً، ولم يُزامَن أحدهما قط.',
            );
        }

        $coverage = SubscriptionCoverage::forRange($books->range, [$books->connectionId]);

        if ($coverage['state'] === 'not_covered') {
            return CheckResult::notChecked(self::said((string) $coverage['detail'], (string) $coverage['detail_ar']), CheckResult::OUTSIDE_COVERAGE);
        }

        $subscriptions = $this->observed($books);

        if ($subscriptions->isEmpty()) {
            return self::nothing('No subscription was observed in this period.', 'لم يُلاحَظ أي اشتراك في هذه الفترة.');
        }

        $invoices = $this->invoices($books, $subscriptions->pluck('name')->all());
        $quoting = [];

        foreach ($invoices as $invoice) {
            foreach ($invoice->orders as $name) {
                $quoting[$name][] = $invoice;
            }
        }

        $overdue = $outOfState = $differing = [];
        $undecided = 0;

        foreach ($subscriptions as $subscription) {
            $own = $quoting[$subscription->name] ?? [];

            if (($late = $this->overdue($books, $subscription, $own)) !== null) {
                $overdue[] = $late;
            }

            foreach ($own as $place => $invoice) {
                if ($invoice->on_date < max($books->from(), (string) $coverage['observed_from']) || $invoice->on_date > $books->to()) {
                    continue;
                }

                $then = self::on($subscription, (string) $invoice->on_date);

                if ($then === null) {
                    $undecided++;
                } elseif (in_array($then->subscription_state, [SubscriptionState::PAUSED, SubscriptionState::RENEWED, SubscriptionState::CHURNED], true)) {
                    $outOfState[] = $this->row($invoice, $subscription, [
                        Fact::words('State on that day', 'حالته في ذلك اليوم', SubscriptionState::label($then->subscription_state), SubscriptionState::labelAr($then->subscription_state)),
                    ]);
                } elseif (in_array($then->subscription_state, SubscriptionState::BILLING, true)) {
                    $expected = $place === 0 ? null : self::cycleWorth($then, $invoice);

                    if ($expected === null) {
                        $undecided++;
                    } elseif ($expected->minus($invoice->untaxed)->abs()->isGreaterThan($books->smallestUnit((string) $invoice->currency))) {
                        $differing[] = $this->row($invoice, $subscription, [
                            Fact::behind(Fact::money('Invoiced before tax', 'المفوتر قبل الضريبة', $invoice->untaxed, $invoice->currency), Permissions::FINANCE_VIEW),
                            Fact::money('One cycle at the recorded amount', 'دورة واحدة بالمبلغ المسجَّل', (string) $expected, $invoice->currency),
                        ]);
                    }
                }
            }
        }

        return (new Suspects($books))
            ->addListed('running_without_an_invoice', 'order', self::said(
                'This subscription was running and its next invoice never came.',
                'كان هذا الاشتراك جارياً ولم تصدر فاتورته التالية.',
            ), $overdue, static fn (object $row): array => $row->described)
            ->addListed('invoiced_while_not_running', 'invoice', self::said(
                'This invoice quotes a subscription that was not running on its date.',
                'تذكر هذه الفاتورة اشتراكاً لم يكن جارياً في تاريخها.',
            ), $outOfState, static fn (object $row): array => $row->described)
            ->addListed('invoiced_another_amount', 'invoice', self::said(
                'This invoice is not one billing cycle at the subscription\'s recorded amount.',
                'لا تساوي هذه الفاتورة دورة فوترة واحدة بمبلغ الاشتراك المسجَّل.',
            ), $differing, static fn (object $row): array => $row->described)
            ->result($subscriptions->count(), ['subscriptions_examined' => $subscriptions->count(), 'invoices_examined' => $invoices->count()], [
                self::unjudged(
                    $undecided,
                    'Invoices whose total has nothing to be compared with: a first invoice, several orders on one invoice, a cycle that is not in months, or a day before the subscription was first observed.',
                    'فواتير لا يوجد ما يُقارَن به إجماليها: أول فاتورة، أو أوامر عدة في فاتورة واحدة، أو دورة ليست بالأشهر، أو يوم يسبق أول ملاحظة للاشتراك.',
                ),
                self::leftOut($coverage['state'] === 'partial', (string) $coverage['detail'], (string) $coverage['detail_ar']),
            ]);
    }

    /**
     * Every subscription on record by the end of the period, with what was observed of it.
     *
     * A row is written when something changes, so the state on a day is the latest row up to it.
     */
    private function observed(CompanyBooks $books): Collection
    {
        return $books->table('sales_orders', 'o')
            ->join('subscription_observations as s', static fn ($join) => $join
                ->on('s.odoo_connection_id', '=', 'o.odoo_connection_id')->on('s.order_odoo_id', '=', 'o.odoo_id'))
            ->where('s.observed_on', '<=', $books->to())
            ->whereNotNull('o.name')
            ->orderBy('o.odoo_id')->orderBy('s.observed_on')
            ->get(['o.id', 'o.odoo_id', 'o.name', 'o.partner_odoo_id', 's.observed_on', 's.subscription_state', 's.recurring_monthly', 's.currency_code', 's.billing_cycle_key'])
            ->groupBy('odoo_id')
            ->map(static fn (Collection $history): object => (object) [
                'id' => (int) $history->first()->id,
                'odoo_id' => (int) $history->first()->odoo_id,
                'name' => (string) $history->first()->name,
                'party_odoo_id' => $history->first()->partner_odoo_id,
                'history' => $history->values()->all(),
            ])->values();
    }

    /**
     * Posted sales invoices up to the end of the period that quote one of these orders, oldest first.
     *
     * @param  list<string>  $names
     */
    private function invoices(CompanyBooks $books, array $names): Collection
    {
        return $books->table('invoices', 'i')
            ->where('i.state', 'posted')
            ->where('i.move_type', Invoice::INVOICED_SALES_TYPES[0])
            ->where('i.invoice_date', '<=', $books->to())
            ->whereRaw("exists (select 1 from unnest(string_to_array(i.invoice_origin, ',')) as origin(name) where btrim(origin.name) = any(?))", ['{'.implode(',', array_map(static fn (string $name): string => '"'.addcslashes($name, '"\\').'"', $names)).'}'])
            ->orderBy('i.invoice_date')->orderBy('i.odoo_id')
            ->selectRaw('i.id as record_id, i.odoo_id, coalesce(i.name, i.ref) as reference, i.invoice_date as on_date, i.currency_code as currency, i.amount_untaxed::numeric as untaxed, i.partner_odoo_id as party_odoo_id, i.invoice_origin')
            ->get()
            ->each(static function (object $invoice): void {
                $invoice->orders = array_map(trim(...), explode(',', (string) $invoice->invoice_origin));
            });
    }

    /** The latest thing observed about a subscription up to a day, or null before the first. */
    private static function on(object $subscription, string $day): ?object
    {
        $then = null;

        foreach ($subscription->history as $row) {
            if ((string) $row->observed_on > $day) {
                break;
            }

            $then = $row;
        }

        return $then;
    }

    /** One billing cycle at the amount on record, or null where that is not a matter of arithmetic. */
    private static function cycleWorth(object $then, object $invoice): ?BigDecimal
    {
        $cycle = BillingPeriod::fromKey($then->billing_cycle_key);

        if ($cycle === null || ! $cycle->isExactInMonths() || $then->recurring_monthly === null
            || $then->currency_code !== $invoice->currency || count($invoice->orders) !== 1) {
            return null;
        }

        return $cycle->monthsPerCycle()->multipliedBy((string) $then->recurring_monthly)->toScale(6, RoundingMode::HalfUp);
    }

    /**
     * A running subscription whose next invoice was due before the period ended and is not there.
     *
     * @param  list<object>  $own  the invoices that quote it, oldest first
     */
    private function overdue(CompanyBooks $books, object $subscription, array $own): ?object
    {
        $end = min($books->to(), $books->today());
        $now = self::on($subscription, $end);
        $cycle = BillingPeriod::fromKey($now?->billing_cycle_key);

        if ($now === null || $cycle === null || ! in_array($now->subscription_state, SubscriptionState::BILLING, true)) {
            return null;
        }

        // From the last invoice, and where there never was one from the first day it was seen
        // running: what happened before anybody watched is not claimed.
        $last = $own === [] ? null : $own[array_key_last($own)]->on_date;
        $since = (string) ($last ?? collect($subscription->history)->firstWhere('subscription_state', SubscriptionState::RUNNING)?->observed_on);
        $due = self::afterOneCycle(CarbonImmutable::parse($since), $cycle);

        if ($due->addDays(self::GRACE_DAYS)->toDateString() >= $end) {
            return null;
        }

        return (object) [
            'record_id' => $subscription->id,
            'odoo_id' => $subscription->odoo_id,
            'reference' => $subscription->name,
            'on_date' => $due->toDateString(),
            'amount' => null,
            'currency' => null,
            'party_odoo_id' => $subscription->party_odoo_id,
            'described' => [
                'values' => Fact::held([
                    Fact::date('Last invoice', 'آخر فاتورة', $last),
                    Fact::date('Next one was due', 'كانت التالية مستحقة في', $due->toDateString()),
                    Fact::money('Monthly amount', 'المبلغ الشهري', $now->recurring_monthly, $now->currency_code),
                ]),
                // The same gap for as long as it lasts, and another one after the next invoice.
                'identity' => 'running_without_an_invoice|order|'.$subscription->odoo_id.'|'.$since,
                'link' => Link::order($subscription->id),
            ],
        ];
    }

    private static function afterOneCycle(CarbonImmutable $day, BillingPeriod $cycle): CarbonImmutable
    {
        return match ($cycle->unit) {
            BillingPeriod::YEAR => $day->addYearsNoOverflow($cycle->interval),
            BillingPeriod::MONTH => $day->addMonthsNoOverflow($cycle->interval),
            BillingPeriod::WEEK => $day->addWeeks($cycle->interval),
            default => $day->addDays($cycle->interval),
        };
    }

    /** @param  list<array<string, mixed>>  $values */
    private function row(object $invoice, object $subscription, array $values): object
    {
        return (object) [
            'record_id' => $invoice->record_id,
            'odoo_id' => $invoice->odoo_id,
            'reference' => $invoice->reference,
            'on_date' => $invoice->on_date,
            // What an invoice came to is finance, and this check is opened by a sales permission.
            'amount' => null,
            'currency' => null,
            'party_odoo_id' => $invoice->party_odoo_id,
            'described' => [
                'values' => [Fact::text('Subscription', 'الاشتراك', $subscription->name), ...$values],
                'link' => Link::invoice((int) $invoice->record_id),
            ],
        ];
    }
}
