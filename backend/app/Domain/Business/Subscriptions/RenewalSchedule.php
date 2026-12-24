<?php

declare(strict_types=1);

namespace App\Domain\Business\Subscriptions;

use App\Domain\Analytics\Kpi\CounterpartyKey;
use App\Domain\Analytics\Support\AccountsApart;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MissingExchangeRateException;
use App\Domain\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Which subscriptions bill next, and when.
 *
 * §17 asks for upcoming renewals and §39 asks for an insight about them. Both are answered from
 * `sale.order.next_invoice_date`, which Odoo maintains itself and this platform mirrors verbatim:
 * no renewal date is computed here from a start date and a billing cycle, because Odoo's own
 * scheduler moves that field for pauses, manual postponements and plan changes, and a date this
 * platform worked out for itself would disagree with the one the customer is actually invoiced on.
 *
 * ## Why this is not a metric
 *
 * `FactSource::SUBSCRIPTIONS` is a snapshot and takes no date filter (see
 * `docs/v3/SUBSCRIPTION_SOURCE.md` §6), so the registry cannot ask "which renew in the next thirty
 * days" — the engine would have to filter a snapshot by a date, which is the one thing its
 * semantics forbid. The question is a forward window rather than a period of history, and the
 * dashboard's selected period is deliberately ignored for the same reason the reorder list ignores
 * it: a renewal due next week is due next week whichever month the owner is looking at.
 *
 * ## What it does not claim
 *
 * **Nothing here says a renewal will happen.** A date is the date Odoo expects to invoice on; a
 * customer can cancel the day before. The window is read from the running book only, so a contract
 * already in Odoo's churn or renewal-quotation stage is not counted among what is coming — the
 * stage travels on each row so a caller can say which.
 *
 * **It is not revenue.** The amount against a renewal is the contract's monthly amount, which is
 * what the subscription is worth per month and not what the next invoice will be: a contract
 * billed yearly renews once for twelve times this figure. `billing_cycle_key` travels so a reader
 * can tell the two apart, and the detector says so on its card rather than multiplying up, because
 * the amount Odoo will actually invoice is on the invoice and not in this field.
 *
 * **An amount in another currency is at today's rate.** No rate exists for a day that has not come,
 * so what falls due later is valued as every other figure to come is, and the answer says so. An
 * amount no rate can convert is named in its own currency, and the total says that it is short of it.
 */
final class RenewalSchedule
{
    /** The furthest ahead a caller may ask. A year of renewals is a report, not a warning. */
    public const MAX_DAYS = 365;

    public function __construct(private readonly CurrencyConverter $converter) {}

    public static function make(): self
    {
        return new self(CurrencyConverter::make());
    }

    /**
     * Subscriptions whose next invoice date falls inside the window, soonest first.
     *
     * ## Two questions, answered apart
     *
     * The query reaches back before `from` on purpose — a `next_invoice_date` Odoo has left in the
     * past is a fact about the mirror or about a contract nobody has invoiced, and both are worth
     * seeing — but a date that has already passed is not something that bills in the next thirty
     * days. Reported together, `count` and `total` said it was: an account with a few stale dates
     * read as a much larger month of renewals than it had, the materiality floor the detector
     * measures as a share of `total` was computed against that inflated book, and the `from` field
     * published beside the rows contradicted them.
     *
     * So the window's own figures — `count`, `total`, `customers`, `renewals` — hold only what
     * bills on or after `from`, and the backlog gets its own `overdue_count`, `overdue_total`,
     * `overdue_customers` and `overdue_renewals`. Every row the window used to carry is still
     * carried; each is simply under the heading it belongs to. `overdue` is kept as a synonym for
     * `overdue_count` so a client reading the older name still reads a true number.
     *
     * @param  list<int>  $companies
     * @return array{
     *     from: string,
     *     to: string,
     *     days: int,
     *     currency: string,
     *     total: string,
     *     count: int,
     *     customers: int,
     *     renewals: list<array<string, mixed>>,
     *     unconvertible: list<array{currency: string, subscriptions: int, amount: string}>,
     *     without_amount: int,
     *     is_complete: bool,
     *     overdue_is_complete: bool,
     *     converted_on: ?string,
     *     notes: list<array{en: string, ar: string}>,
     *     overdue: int,
     *     overdue_count: int,
     *     overdue_total: string,
     *     overdue_customers: int,
     *     overdue_renewals: list<array<string, mixed>>,
     * }
     */
    public function dueWithin(array $companies, int $days, string $currency, ?int $limit = null): array
    {
        $days = max(1, min($days, self::MAX_DAYS));
        $today = BusinessTime::today();
        $to = $today->addDays($days);

        $empty = [
            'from' => $today->toDateString(),
            'to' => $to->toDateString(),
            'days' => $days,
            'currency' => $currency,
            'total' => Money::zero($currency)->toResponseString(),
            'count' => 0,
            'customers' => 0,
            'renewals' => [],
            'unconvertible' => [],
            'without_amount' => 0,
            'is_complete' => true,
            'overdue_is_complete' => true,
            'converted_on' => null,
            'notes' => [],
            'overdue' => 0,
            'overdue_count' => 0,
            'overdue_total' => Money::zero($currency)->toResponseString(),
            'overdue_customers' => 0,
            'overdue_renewals' => [],
        ];

        if ($companies === []) {
            return $empty;
        }

        $rows = DB::table('sales_orders as o')
            ->leftJoin('subscription_plans as p', 'p.id', '=', 'o.subscription_plan_id')
            /*
             * The counterparty's name, from its own account only.
             *
             * `partners` is unique on `(odoo_connection_id, odoo_id)`, so two connected Odoo
             * accounts hold the same partner id as a matter of course. Joining on the id alone
             * matches both, and `coalesce(max(c.name), …)` below then takes whichever name sorts
             * highest — so a renewal in one account could be shown under a customer from
             * another. The predicate is the same one `DimensionRegistry::$partnerJoin` carries
             * for the same reason, down to the `removed_at` filter: a contact the mirror has
             * since dropped should not name a live contract.
             */
            ->leftJoin('partners as c', function ($join): void {
                $join->on('c.odoo_id', '=', DB::raw('coalesce(o.commercial_partner_odoo_id, o.partner_odoo_id)'))
                    ->on('c.odoo_connection_id', '=', 'o.odoo_connection_id')
                    ->whereNull('c.removed_at');
            })
            ->whereIn('o.company_id', $companies)
            ->whereNull('o.removed_at')
            ->where('o.is_subscription', true)
            // The running book only. A contract Odoo has already moved to churn or to a renewal
            // quotation keeps its last invoice date and is not something coming up.
            ->whereIn('o.subscription_state', SubscriptionState::BILLING)
            ->whereNotNull('o.next_invoice_date')
            ->where('o.next_invoice_date', '<=', $to->toDateString())
            ->select([
                'o.id as order_id',
                'o.odoo_id as order_odoo_id',
                'o.name as order_name',
                'o.company_id',
                'o.next_invoice_date',
                'o.recurring_monthly',
                'o.currency_code',
                'o.subscription_state',
                'o.subscription_end_date',
                DB::raw('coalesce(o.commercial_partner_odoo_id, o.partner_odoo_id) as customer_odoo_id'),
                'o.odoo_connection_id',
                DB::raw('coalesce(max(c.name), max(o.partner_name)) as customer_name'),
                DB::raw('max(p.name) as plan_name'),
                DB::raw('max(p.billing_cycle_key) as billing_cycle_key'),
            ])
            ->groupBy([
                'o.id', 'o.odoo_id', 'o.name', 'o.company_id', 'o.next_invoice_date',
                'o.recurring_monthly', 'o.currency_code', 'o.subscription_state',
                'o.subscription_end_date', 'o.commercial_partner_odoo_id', 'o.partner_odoo_id',
                'o.odoo_connection_id',
            ])
            ->orderBy('o.next_invoice_date')
            ->orderBy('o.id')
            ->get();

        if ($rows->isEmpty()) {
            return $empty;
        }

        $total = Money::zero($currency);
        $overdueTotal = Money::zero($currency);
        $unconvertible = [];
        $withoutAmount = 0;
        $isComplete = $overdueIsComplete = true;
        $convertedOn = null;
        $customers = [];
        $overdueCustomers = [];
        $renewals = [];
        $overdueRenewals = [];
        $todayDate = $today->toDateString();

        foreach ($rows as $row) {
            $due = (string) $row->next_invoice_date;
            $isOverdue = $due < $todayDate;

            /*
             * The counterparty identity: the account and the commercial partner.
             *
             * `(int) $row->customer_odoo_id` was wrong twice. Across two accounts it merged their
             * partners of the same id into one customer; and `(int) null === 0`, so every
             * contract whose partner Odoo never wrote fell into bucket 0 and the whole set
             * counted as one customer — wrong on a single connection too. The partner join above
             * already carries `odoo_connection_id`, for the reason its own comment gives; this
             * count did not.
             */
            $key = $row->customer_odoo_id === null
                ? null
                : (int) $row->odoo_connection_id.CounterpartyKey::SEPARATOR.(int) $row->customer_odoo_id;

            if ($key !== null) {

                if ($isOverdue) {
                    $overdueCustomers[$key] = true;
                } else {
                    $customers[$key] = true;
                }
            }
            $amount = null;
            $converted = null;

            if ($row->recurring_monthly !== null && $row->currency_code !== null) {
                $amount = Money::fromDatabase((string) $row->recurring_monthly, (string) $row->currency_code);

                try {
                    // At the rate of the day it was due, and of today for a day that has not come.
                    $converted = $this->converter->convert(
                        $amount,
                        $currency,
                        $isOverdue ? CarbonImmutable::parse($due) : $today,
                        (int) $row->company_id,
                    );

                    if (! $isOverdue && $amount->currency !== $currency) {
                        $convertedOn = $todayDate;
                    }

                    if ($isOverdue) {
                        $overdueTotal = $overdueTotal->plus($converted);
                    } else {
                        $total = $total->plus($converted);
                    }
                } catch (MissingExchangeRateException) {
                    $code = (string) $row->currency_code;
                    $unconvertible[$code] ??= ['subscriptions' => 0, 'amount' => Money::zero($code)];
                    $unconvertible[$code]['subscriptions']++;
                    $unconvertible[$code]['amount'] = $unconvertible[$code]['amount']->plus($amount);
                }
            } else {
                $withoutAmount++;
            }

            if ($converted === null) {
                $isOverdue ? $overdueIsComplete = false : $isComplete = false;
            }

            $renewal = [
                'order_id' => (int) $row->order_id,
                'order_odoo_id' => (int) $row->order_odoo_id,
                'order_name' => $row->order_name,
                'company_id' => (int) $row->company_id,
                'customer_odoo_id' => (int) $row->customer_odoo_id,
                // Who it is across accounts, and null where Odoo wrote nobody down.
                'customer_key' => $key,
                'customer_name' => $row->customer_name,
                'due_on' => $due,
                // Negative where the date has passed and Odoo has not moved it on. Reported rather
                // than hidden: a renewal date in the past is a fact about the mirror or about a
                // contract nobody has invoiced, and both are worth seeing.
                'days_until' => (int) $today->diffInDays(CarbonImmutable::parse($due), false),
                'overdue' => $isOverdue,
                'plan_name' => $row->plan_name,
                'billing_cycle_key' => $row->billing_cycle_key,
                'subscription_state' => $row->subscription_state,
                'ends_on' => $row->subscription_end_date === null ? null : (string) $row->subscription_end_date,
                'recurring_monthly' => $amount?->toResponseString(),
                'recurring_currency' => $row->currency_code,
                'recurring_monthly_converted' => $converted?->toResponseString(),
            ];

            if ($isOverdue) {
                $overdueRenewals[] = $renewal;
            } else {
                $renewals[] = $renewal;
            }
        }

        // Contracts of two Odoo accounts are listed together and come to no one amount.
        $valued = static fn (array $some): ?Metric => AccountsApart::among(array_column(
            array_filter($some, static fn (array $one): bool => $one['recurring_monthly_converted'] !== null), 'company_id',
        ));
        $apart = $valued($renewals);
        $overdueApart = $valued($overdueRenewals);
        $why = $apart ?? $overdueApart;

        return [
            'from' => $todayDate,
            'to' => $to->toDateString(),
            'days' => $days,
            'currency' => $currency,
            'total' => $apart === null ? $total->toResponseString() : null,
            'count' => count($renewals),
            'customers' => count($customers),
            'renewals' => $limit === null ? $renewals : array_slice($renewals, 0, $limit),
            'unconvertible' => self::listUnconvertible($unconvertible),
            'without_amount' => $withoutAmount,
            'is_complete' => $isComplete && $apart === null,
            'overdue_is_complete' => $overdueIsComplete && $overdueApart === null,
            // The day whose rate the amounts to come in another currency are at; null where there is none.
            'converted_on' => $convertedOn,
            'notes' => [
                ...($why === null ? [] : [['en' => (string) $why->detail, 'ar' => (string) $why->detailAr]]),
                ...self::notes($convertedOn !== null, $unconvertible, $withoutAmount),
            ],
            // The older name for `overdue_count`, kept so a client reading it reads a true number.
            'overdue' => count($overdueRenewals),
            'overdue_count' => count($overdueRenewals),
            'overdue_total' => $overdueApart === null ? $overdueTotal->toResponseString() : null,
            'overdue_customers' => count($overdueCustomers),
            'overdue_renewals' => $limit === null ? $overdueRenewals : array_slice($overdueRenewals, 0, $limit),
        ];
    }

    /**
     * What the totals rest on and what they are short of, in the words every reader is given.
     *
     * @param  array<string, array{subscriptions: int, amount: Money}>  $unconvertible
     * @return list<array{en: string, ar: string}>
     */
    private static function notes(bool $atTodaysRate, array $unconvertible, int $withoutAmount): array
    {
        $notes = [];

        if ($atTodaysRate) {
            $notes[] = [
                'en' => 'Amounts to come in another currency are converted at today\'s rate, because there is none yet for the day they fall due.',
                'ar' => 'المبالغ القادمة بعملة أخرى محوَّلة بسعر اليوم، إذ لا سعر بعد ليوم استحقاقها.',
            ];
        }

        if ($unconvertible !== []) {
            $named = static fn (string $many, string $between): string => implode($between, array_map(
                static fn (array $of): string => sprintf($many, $of['subscriptions'], $of['amount']->currency, $of['amount']->toResponseString()),
                array_values($unconvertible),
            ));

            $notes[] = [
                'en' => 'The total is incomplete: no exchange rate was found for '.$named('%d in %s (%s a month)', ', ').'.',
                'ar' => 'المجموع غير مكتمل: لم يوجد سعر صرف لعقود عددها '.$named('%d بعملة %s (%s شهرياً)', '، ').'.',
            ];
        }

        if ($withoutAmount > 0) {
            $notes[] = [
                'en' => 'The total is incomplete: Odoo gives no monthly amount for '.($withoutAmount === 1 ? 'one contract' : $withoutAmount.' contracts').'.',
                'ar' => $withoutAmount === 1
                    ? 'المجموع غير مكتمل: لا يذكر أودو مبلغاً شهرياً لعقد واحد.'
                    : 'المجموع غير مكتمل: عدد العقود التي لا يذكر أودو مبلغها الشهري '.$withoutAmount.'.',
            ];
        }

        return $notes;
    }

    /**
     * Currencies no rate could convert, how many contracts sit in each and what they come to a month.
     *
     * `subscriptions`, not `count`: the movement and series answers already spell it that way,
     * and a client reading all three should not have to know which endpoint it is holding to
     * read the same fact out of it.
     *
     * @param  array<string, array{subscriptions: int, amount: Money}>  $found
     * @return list<array{currency: string, subscriptions: int, amount: string}>
     */
    private static function listUnconvertible(array $found): array
    {
        $listed = [];

        foreach ($found as $code => $of) {
            $listed[] = ['currency' => (string) $code, 'subscriptions' => $of['subscriptions'], 'amount' => $of['amount']->toResponseString()];
        }

        return $listed;
    }
}
