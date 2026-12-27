<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Planning;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Business\ExpenseCategory;
use App\Domain\Enterprise\Supply\Purchase;
use App\Domain\Enterprise\Supply\Purchases;
use App\Domain\Enterprise\Technology\Rentals;
use App\Domain\Enterprise\Treasury\Payout;
use App\Domain\Enterprise\Treasury\Payouts;
use App\Domain\Enterprise\Trust\FigureNow;
use App\Domain\Intelligence\CashFlow\Horizon;
use App\Domain\Intelligence\CashFlow\LegalPaymentSource;
use App\Domain\Intelligence\CashFlow\RecurringCostReader;
use App\Domain\Intelligence\CashFlow\TaxLiability;
use App\Domain\Intelligence\CashFlow\TaxLiabilitySource;
use App\Domain\Legal\EntityBooks;
use App\Domain\Money\Money;
use App\Domain\Strategy\Center\InsideOneCompany;
use App\Domain\Strategy\Said;
use App\Domain\Support\ReadOnce;
use App\Models\AccountingEntryLine;
use App\Models\FabricResource;
use App\Models\LegalEntity;
use App\Models\PurchaseOrder;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * What one company is bound to already, each thing once and with its paper. An order counts with what is not billed of it;
 * what is billed stands as the bill. Read as nobody: whoever is shown one is asked for the right to its kind where it is
 * shown ({@see Commitment::NEEDS}).
 */
final readonly class Commitments
{
    /** How far back an order or a payout may lie and still be open. */
    private const int BACK_DAYS = 365;

    public function __construct(private InsideOneCompany $inside, private EntityClock $clock, private RecurringCostReader $recurring, private TaxLiabilitySource $taxes, private LegalPaymentSource $legal, private Payouts $payouts) {}

    /** @return list<Commitment> by their day, those nobody gives a day last */
    public function of(LegalEntity $company, string $until): array
    {
        return ReadOnce::of("commitments {$company->id} {$until}", function () use ($company, $until): array {
            $today = CarbonImmutable::parse($this->clock->today($company)->toDateString());
            $books = EntityBooks::verifiedCompanies($company);
            $all = $this->inside->run($company, function () use ($company, $until, $today, $books): array {
                $orders = [...self::ordersOfTheBooks($company, $books), ...self::ordersToldBySources($company, $books, $today)];

                return [...$orders, ...self::bills($company, $books, $today), ...self::services($company, $today, $until), ...$this->owedByPayers($company, $today), ...$this->ofTheBooks($company, $books, $today, $until)];
            });
            $all = array_values(array_filter($all, static fn (Commitment $one): bool => $one->on === null || $one->on <= $until));
            usort($all, static fn (Commitment $one, Commitment $other): int => [$one->on ?? '9999', $one->kind, $one->key] <=> [$other->on ?? '9999', $other->kind, $other->key]);

            return $all;
        });
    }

    /**
     * @param  list<int>  $books
     * @return list<Commitment>
     */
    private static function ordersOfTheBooks(LegalEntity $company, array $books): array
    {
        $left = static fn (string $amount): string => "sum(f.{$amount} * (f.product_qty - f.qty_invoiced) / f.product_qty)";

        return $books === [] ? [] : DB::table('purchase_order_items as f')->join('purchase_orders as h', 'h.id', '=', 'f.purchase_order_id')
            ->whereIn('f.company_id', $books)->whereIn('h.state', PurchaseOrder::ELIGIBLE_STATES)->whereNull('f.removed_at')->whereNull('h.removed_at')->where('f.product_qty', '>', 0)->whereRaw('f.qty_invoiced < f.product_qty')
            ->groupBy('h.id', 'h.company_id', 'h.odoo_connection_id', 'h.name', 'h.partner_name', 'h.partner_odoo_id', 'h.currency_code')
            ->selectRaw("h.id, h.company_id, h.odoo_connection_id, h.name, h.partner_name, h.partner_odoo_id, h.currency_code, min(coalesce(f.date_planned, h.date_planned))::date::text as due, {$left('price_total')} as gross, {$left('price_subtotal')} as net")
            ->get()->map(static fn (object $one): Commitment => new Commitment(
                'order:odoo:'.$one->id, Commitment::ORDER, (int) $company->id, self::say('papers.order', ['number' => (string) $one->name]), $one->partner_name, $one->due, self::money($one->gross, $one->currency_code), self::money($one->net, $one->currency_code),
                ['supplier' => $one->odoo_connection_id.':'.$one->partner_odoo_id], link: '/purchase-orders/'.$one->id, book: (int) $one->company_id,
            ))->all();
    }

    /**
     * Those only a source tells of, less the bills of the books that name their number.
     *
     * @param  list<int>  $books
     * @return list<Commitment>
     */
    private static function ordersToldBySources(LegalEntity $company, array $books, CarbonImmutable $today): array
    {
        $told = array_filter(Purchases::of([(int) $company->id], $today->subDays(self::BACK_DAYS)->toDateString(), $today->toDateString(), $books !== []), static fn ($one): bool => ! str_starts_with($one->origin, 'odoo:') && $one->currency !== null && $one->worth() !== null
            && (in_array($one->state, ['ordered', 'partly_received'], true) || ($one->state === 'received' && self::falls($one) >= $today->toDateString())));
        $billed = $told === [] || $books === [] ? [] : DB::table('invoices')->whereIn('company_id', $books)->where('move_type', 'in_invoice')->where('state', 'posted')->whereNull('removed_at')
            ->where(static fn ($its) => $its->whereIn('invoice_origin', array_map(static fn ($one): string => $one->number, $told))->orWhereIn('ref', array_map(static fn ($one): string => $one->number, $told)))->get(['invoice_origin', 'ref', 'currency_code', 'amount_total', 'partner_name']);
        $all = [];

        foreach ($told as $one) {
            $left = $billed === [] ? $one->worth() : $billed->filter(static fn (object $bill): bool => in_array($one->number, [$bill->invoice_origin, $bill->ref], true) && trim((string) $bill->currency_code) === $one->currency && self::isOneName((string) $bill->partner_name, $one->supplierName))
                ->reduce(static fn (BigDecimal $left, object $bill): BigDecimal => $left->minus((string) $bill->amount_total), $one->worth());

            if ($left->isPositive()) {
                $all[] = new Commitment('order:'.$one->origin.':'.$one->key, Commitment::ORDER, (int) $company->id, self::say('papers.order', ['number' => $one->number]), $one->supplierName, self::falls($one), Money::of((string) $left, $one->currency), null, ['supplier' => $one->supplier], link: $one->link);
            }
        }

        return $all;
    }

    /** The day it is expected to be paid: so many days after it came, or after it is to come. */
    private static function falls(Purchase $one): ?string
    {
        $comes = $one->receivedOn ?? $one->promisedOn;

        return $comes === null ? null : CarbonImmutable::parse($comes)->addDays($one->termsDays ?? 0)->toDateString();
    }

    private static function isOneName(string $one, string $other): bool
    {
        return mb_strtolower(trim($one)) === mb_strtolower(trim($other)) || trim($other) === '-';
    }

    /**
     * Lines of the ledger that are owed to suppliers and not paid, each on its day: a bill in three parts is three. What was
     * paid to a supplier and not matched with a bill yet is taken off the earliest ones.
     *
     * @param  list<int>  $books
     * @return list<Commitment>
     */
    private static function bills(LegalEntity $company, array $books, CarbonImmutable $today): array
    {
        if ($books === []) {
            return [];
        }

        $asOf = "'{$today->toDateString()}'";
        $left = AccountingEntryLine::residualAsOfSql($asOf, AccountingEntryLine::RECONCILED_ALIAS);
        $lines = AccountingEntryLine::query()->withoutGlobalScopes()->whereIn('accounting_entry_lines.company_id', $books)->posted()->whereNull('accounting_entry_lines.removed_at')
            ->where('account_type', AccountingEntryLine::PAYABLE_TYPE)->where('date', '<=', $today->toDateString());
        AccountingEntryLine::joinReconciledUpTo($lines, $asOf, AccountingEntryLine::RECONCILED_ALIAS, $books);
        $open = $lines->whereRaw("({$left}) <> 0")->orderByRaw('coalesce(date_maturity, date), accounting_entry_lines.id')
            ->selectRaw("accounting_entry_lines.id, accounting_entry_lines.odoo_connection_id, accounting_entry_lines.company_id, invoice_id, move_name, partner_odoo_id, coalesce(date_maturity, date)::text as due, company_currency_code, ({$left})::text as open_amount")->toBase()->get();
        $names = DB::table('partners')->whereIn('odoo_connection_id', $open->pluck('odoo_connection_id')->unique())->whereIn('odoo_id', $open->pluck('partner_odoo_id')->filter()->unique())->get(['odoo_connection_id', 'odoo_id', 'name'])->keyBy(static fn (object $one): string => $one->odoo_connection_id.':'.$one->odoo_id);
        $whose = static fn (object $one): string => $one->company_id.' '.$one->odoo_connection_id.':'.($one->partner_odoo_id ?? '-');
        $paidAhead = [];

        foreach ($open as $one) {
            BigDecimal::of($one->open_amount)->isPositive() && $paidAhead[$whose($one)] = ($paidAhead[$whose($one)] ?? BigDecimal::zero())->plus($one->open_amount);
        }

        $all = [];

        foreach ($open as $one) {
            $owed = BigDecimal::of($one->open_amount)->negated();

            if (! $owed->isPositive()) {
                continue;
            }

            $taken = $one->partner_odoo_id === null ? BigDecimal::zero() : BigDecimal::min($owed, $paidAhead[$whose($one)] ?? BigDecimal::zero());
            $paidAhead[$whose($one)] = ($paidAhead[$whose($one)] ?? BigDecimal::zero())->minus($taken);
            $supplier = $one->odoo_connection_id.':'.$one->partner_odoo_id;

            $owed->isGreaterThan($taken) && $all[] = new Commitment('bill:'.$one->id, Commitment::BILL, (int) $company->id, self::say('papers.bill', ['number' => (string) $one->move_name]), $names[$supplier]->name ?? null, $one->due,
                self::money((string) $owed->minus($taken), (string) $one->company_currency_code), null, ['supplier' => $supplier], link: $one->invoice_id === null ? null : '/invoices/'.$one->invoice_id, book: (int) $one->company_id);
        }

        return $all;
    }

    /**
     * The next bill of what is rented by the month, and those after it while it goes on. This month's is in the costs that
     * were told already, unless its day is still ahead and nothing was told of it.
     *
     * @return list<Commitment>
     */
    private static function services(LegalEntity $company, CarbonImmutable $today, string $until): array
    {
        $all = [];
        $told = DB::table('fabric_cost_lines')->where('legal_entity_id', $company->id)->whereNull('gone_at')->where('on_day', '>=', $today->startOfMonth()->toDateString())->distinct()->pluck('connect_source_id')->all();

        foreach (Rentals::of((int) $company->id) as $one) {
            if ($one->price_month === null || $one->currency === null || ! BigDecimal::of((string) $one->price_month)->isPositive()) {
                continue;
            }

            $renews = $one->renews_on === null ? null : CarbonImmutable::parse($one->renews_on);
            $ends = min($until, $one->ends_on === null ? $until : CarbonImmutable::parse($one->ends_on)->toDateString());
            $day = $renews->day ?? 1;

            for ($month = $today->startOfMonth(), $isNext = true; $month->toDateString() <= $ends; $month = $month->addMonth()) {
                $on = $month->day(min($day, $month->daysInMonth))->toDateString();

                if ($on < $today->toDateString() || $on > $ends || ($renews !== null && $on < $renews->toDateString() && $renews->greaterThan($today)) || ($month->isSameMonth($today) && in_array($one->connect_source_id, $told, false))) {
                    continue;
                }

                $all[] = new Commitment("service:{$one->id}:{$on}", Commitment::SERVICE, (int) $company->id, self::say('papers.service', ['name' => $one->name]), null, $renews === null && $isNext ? null : $on, self::money((string) $one->price_month, (string) $one->currency), null,
                    self::placesOf($one), isAssumed: ! $isNext, link: '/enterprise/technology?view=technology.renewals&entity='.$company->id);
                $isNext = false;
            }
        }

        return $all;
    }

    /** @return array<string, string> */
    private static function placesOf(FabricResource $one): array
    {
        return array_filter(['project' => $one->project_key === null ? null : $one->connect_source_id.':'.$one->project_key], static fn (?string $its): bool => $its !== null);
    }

    /** @return list<Commitment> */
    private function owedByPayers(LegalEntity $company, CarbonImmutable $today): array
    {
        // What the payer said it sends, or what it owes for what it took. One of neither stands on the page of payouts alone.
        $much = static fn (Payout $one): ?Money => $one->settled->told->money() ?? $one->settled->expected->money();
        $open = array_filter($this->payouts->of([(int) $company->id], $today->subDays(self::BACK_DAYS)->toDateString(), $today->addDays(90)->toDateString()), static fn (Payout $one): bool => in_array($one->state, Payout::OPEN, true) && $much($one)?->isPositive() === true);

        return array_values(array_map(static fn (Payout $one): Commitment => new Commitment('payout:'.$one->id, Commitment::PAYOUT, (int) $company->id, self::say('papers.payout', ['number' => $one->reference ?? $one->key]), $one->payer, $one->due ?? $one->day, $much($one),
            link: '/enterprise/treasury?view=treasury.payouts&entity='.$company->id), $open));
    }

    /**
     * Rents and other costs that come back, tax days and legal costs, as the forecast of cash takes them.
     *
     * @param  list<int>  $books
     * @return list<Commitment>
     */
    private function ofTheBooks(LegalEntity $company, array $books, CarbonImmutable $today, string $until): array
    {
        if ($books === [] || EntityBooks::whyKeptApart($books) !== null) {
            return [];
        }

        $currency = FigureNow::currencyOf($company);
        $context = MetricContext::from(app(CompanyContext::class), DateRange::of($today, $today), $currency);
        $horizon = Horizon::of($today, max(1, (int) $today->diffInDays(CarbonImmutable::parse($until)) + 1), 'month');
        $taxes = $this->taxes->fallingDue($context, $horizon);
        $all = [];
        $kinds = self::kindsOfAccounts($books);
        // What is rented by the month is told by its source with its own day. The same bill in the books is not counted beside it.
        $isRentTold = Rentals::of((int) $company->id)->contains(static fn (FabricResource $its): bool => $its->price_month !== null && $its->currency !== null);

        foreach ($this->recurring->schedule($context, $horizon, $taxes)['series'] as $at => $one) {
            $kind = $kinds[$one['account_code']] ?? null;
            $named = ['en' => implode(', ', array_filter([$one['account_name'], $one['partner_name']])), 'ar' => implode('، ', array_filter([$one['account_name'], $one['partner_name']]))];

            for ($on = CarbonImmutable::parse($one['last_seen']), $n = 0; $n < 400; $n++) {
                $on = $one['period_days'] % 30 === 0 || $one['period_days'] >= 28 ? $on->addMonthsNoOverflow(max(1, intdiv($one['period_days'] + 15, 30))) : $on->addDays($one['period_days']);

                if ($on->toDateString() > $until) {
                    break;
                }

                // One that should have come and did not is a question about the books, and no day ahead.
                $on->lessThan($today) || $all[] = new Commitment("rent:{$one['company_id']}:{$one['account_code']}:{$at}:{$on->toDateString()}", Commitment::RENT, (int) $company->id, self::say('papers.rent', ['name' => $named]), $one['partner_name'], $on->toDateString(), Money::of($one['amount'], $one['currency']), null,
                    $kind === null ? [] : ['expense_category' => $kind], isAssumed: true, book: $one['company_id'], isToldTwice: $isRentTold && $kind === ExpenseCategory::HOSTING_AND_SOFTWARE);
            }
        }

        foreach ($taxes as $one) {
            if (! in_array($one->standing, TaxLiability::SPOKEN_FOR, true) && ($owed = $one->amount->money())?->isPositive()) {
                $all[] = new Commitment('tax:'.$one->ref, Commitment::TAX, (int) $company->id, self::say('papers.tax', ['name' => ['en' => $one->label, 'ar' => $one->labelAr], 'from' => $one->from, 'to' => $one->to]), $one->place, $one->on, $owed, isAssumed: $one->amount->isEstimated(), link: '/legal/calendar?entity='.$company->id, book: $one->companyId);
            }
        }

        foreach ($this->legal->agreed($context, $horizon) as $one) {
            if (($owed = $one->amount->money())?->isPositive()) {
                $all[] = new Commitment('legal:'.$one->key, Commitment::LEGAL, (int) $company->id, self::say('papers.legal', ['name' => ['en' => $one->label, 'ar' => $one->labelAr]]), null, $one->on, $owed, isAssumed: $one->amount->isEstimated(), link: $one->page, book: $one->companyId);
            }
        }

        return $all;
    }

    /**
     * Which kind of expense each account was given to. One chart may serve several books of a connection.
     *
     * @param  list<int>  $books
     * @return array<string, string>
     */
    private static function kindsOfAccounts(array $books): array
    {
        return DB::table('expense_account_categories as c')->join('accounting_accounts as a', 'a.id', '=', 'c.accounting_account_id')
            ->whereIn('a.odoo_connection_id', DB::table('companies')->whereIn('id', $books)->select('odoo_connection_id'))->pluck('c.category', 'a.code')->all();
    }

    private static function money(string $amount, string $currency): Money
    {
        return Money::of((string) BigDecimal::of($amount)->toScale(6, RoundingMode::HalfUp), trim($currency));
    }

    /** @param  array<string, string|array{en: string, ar: string}>  $with */
    private static function say(string $what, array $with): Said
    {
        return Said::of('enterprise_plan.'.$what, $with);
    }
}
