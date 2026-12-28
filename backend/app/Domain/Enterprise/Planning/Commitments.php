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
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MissingExchangeRateException;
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
use Closure;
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

    public function __construct(private InsideOneCompany $inside, private EntityClock $clock, private RecurringCostReader $recurring, private TaxLiabilitySource $taxes, private LegalPaymentSource $legal, private Payouts $payouts, private CurrencyConverter $rates) {}

    /** @return list<Commitment> by their day, those nobody gives a day last */
    public function of(LegalEntity $company, string $until): array
    {
        return ReadOnce::of("commitments {$company->id} {$until}", function () use ($company, $until): array {
            $today = CarbonImmutable::parse($this->clock->today($company)->toDateString());
            $books = EntityBooks::verifiedCompanies($company);
            $all = $this->inside->run($company, function () use ($company, $until, $today, $books): array {
                $in = $this->inAnotherCurrency($books[0] ?? null);
                ['rents' => $rents, 'came' => $came, 'legal' => $legal, 'taxes' => $taxes] = $this->ofTheBooks($company, $books, $today, $until);
                $papers = [...$bills = self::billsSince($books, $today->startOfMonth()), ...array_filter($came, static fn (ToldPaper $one): bool => ! array_any($bills, static fn (ToldPaper $its): bool => $its->isFrom($one->who) || $its->comesTo($one->whole)))];
                ['services' => $services, 'names' => $names] = self::services($company, $today, $until);
                $services = self::servicesBesideBills($services, $names, $papers, $in);
                // An agreed legal cost names no paper, so that a bill of the same amount in its month is only perhaps the same.
                $legal = OnceEach::of($legal, $bills, static fn (Commitment $one, ToldPaper $paper): bool => $one->on !== null && $paper->isOfTheMonth($one->on) && $paper->left->compareTo($paper->whole) === 0 && $paper->comesTo($one->amount), $in, static fn (Commitment $one, Money $left, ToldPaper $paper): Commitment => $one->besideA($paper->kind, Money::zero($one->amount->currency), true));

                return [...self::ordersOfTheBooks($company, $books), ...self::ordersToldBySources($company, $books, $today, $in), ...self::bills($company, $books, $today), ...self::draftBills($company, $books), ...$services, ...self::rentsBesideServices($rents, $services, $names, $today, $in), ...$this->owedByPayers($company, $today), ...$taxes, ...$legal];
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
     * Those only a source tells of, less the bills of the books that name their number. Where the books call the supplier
     * by another name and nobody linked the two, the bill stands, and the order beside it is told to be perhaps the same.
     *
     * @param  list<int>  $books
     * @param  Closure(Money, string, string): ?Money  $in
     * @return list<Commitment>
     */
    private static function ordersToldBySources(LegalEntity $company, array $books, CarbonImmutable $today, Closure $in): array
    {
        $by = [];

        foreach (Purchases::of([(int) $company->id], $today->subDays(self::BACK_DAYS)->toDateString(), $today->toDateString(), $books !== []) as $one) {
            $isOpen = in_array($one->state, ['ordered', 'partly_received'], true) || ($one->state === 'received' && self::falls($one) >= $today->toDateString());

            if ($isOpen && ! str_starts_with($one->origin, 'odoo:') && $one->currency !== null && $one->worth()?->isPositive() === true) {
                $by['order:'.$one->origin.':'.$one->key] = $one;
            }
        }

        $all = array_map(static fn (string $key, Purchase $one): Commitment => new Commitment($key, Commitment::ORDER, (int) $company->id, self::say('papers.order', ['number' => $one->number]), $one->supplierName, self::falls($one), Money::of((string) $one->worth(), $one->currency), null, ['supplier' => $one->supplier], link: $one->link),
            array_keys($by), array_values($by));
        $papers = $by === [] || $books === [] ? [] : self::namingAnOrder($company, $books, array_values(array_unique(array_map(static fn (Purchase $one): string => mb_strtolower(trim($one->number)), array_values($by)))));
        $names = static fn (Commitment $one, ToldPaper $paper): bool => in_array(mb_strtolower(trim($by[$one->key]->number)), $paper->numbers, true);
        $isIts = static fn (?bool $asked): Closure => static fn (Commitment $one, ToldPaper $paper): bool => $names($one, $paper) && self::isOneSupplier($by[$one->key], $paper) === $asked;
        $all = OnceEach::of($all, $papers, $isIts(true), $in, static fn (Commitment $one, Money $left): ?Commitment => $left->isPositive() ? $one->with($left) : null);
        $all = OnceEach::of($all, $papers, $isIts(null), $in, static fn (Commitment $one, Money $left, ToldPaper $paper): Commitment => $one->besideA($paper->kind, $left, true));
        // Without a rate nobody can say how much of the order its bill is, and the bill is the one that counts.
        $noRate = static fn (Commitment $one, ToldPaper $paper): bool => $names($one, $paper) && self::isOneSupplier($by[$one->key], $paper) !== false && $in($paper->whole, $one->amount->currency, $paper->on) === null;

        return array_map(static fn (Commitment $one): Commitment => ($paper = array_find($papers, static fn (ToldPaper $its): bool => $noRate($one, $its))) === null ? $one : $one->besideA($paper->kind, Money::zero($one->amount->currency), true), $all);
    }

    /**
     * Bills and orders of the books that name one of these orders.
     *
     * @param  list<int>  $books
     * @param  list<string>  $numbers  in small letters
     * @return list<ToldPaper>
     */
    private static function namingAnOrder(LegalEntity $company, array $books, array $numbers): array
    {
        $links = DB::table('fabric_entity_links')->where('legal_entity_id', $company->id)->where('kind', 'supplier')->whereNull('connect_source_id')->where('state', 'linked')->whereNull('valid_to')->selectRaw("origin || ':' || key as at, fabric_entity_id as thing")->pluck('thing', 'at');
        $thing = static fn (object $one): ?string => ($its = $links["odoo:{$one->odoo_connection_id}:{$one->partner_odoo_id}"] ?? null) === null ? null : 'thing:'.$its;
        $asked = json_encode($numbers, JSON_THROW_ON_ERROR);
        $bills = DB::table('invoices')->whereIn('company_id', $books)->where('move_type', 'in_invoice')->where('state', 'posted')->whereNull('removed_at')->whereRaw("regexp_split_to_array(lower(btrim(concat_ws(',', invoice_origin, ref))), '\\s*,\\s*') && array(select jsonb_array_elements_text(?::jsonb))", [$asked])
            ->orderBy('date')->orderBy('id')->get(['odoo_connection_id', 'partner_odoo_id', 'partner_name', 'invoice_origin', 'ref', 'currency_code', 'amount_total', DB::raw('coalesce(invoice_date, date)::text as on_day')]);
        $orders = DB::table('purchase_orders')->whereIn('company_id', $books)->whereIn('state', PurchaseOrder::ELIGIBLE_STATES)->whereNull('removed_at')->whereRaw('lower(btrim(name)) = any(array(select jsonb_array_elements_text(?::jsonb)))', [$asked])
            ->orderBy('id')->get(['odoo_connection_id', 'partner_odoo_id', 'partner_name', 'name', 'currency_code', 'amount_total', DB::raw('date_order::date::text as on_day')]);

        return [
            ...$bills->map(static fn (object $one): ToldPaper => new ToldPaper(Commitment::BILL, [$one->partner_name], $one->on_day, self::money((string) $one->amount_total, $one->currency_code), numbers: preg_split('/\s*,\s*/u', mb_strtolower(trim($one->invoice_origin.','.$one->ref))) ?: [], thing: $thing($one)))->all(),
            ...$orders->map(static fn (object $one): ToldPaper => new ToldPaper(Commitment::ORDER, [$one->partner_name], $one->on_day, self::money((string) $one->amount_total, $one->currency_code), numbers: [mb_strtolower(trim($one->name))], thing: $thing($one)))->all(),
        ];
    }

    /** By the link, and else by the name. Null where the two are called differently and nobody has said whether they are one. */
    private static function isOneSupplier(Purchase $one, ToldPaper $paper): ?bool
    {
        $names = ToldPaper::names([$one->supplierName]);

        return match (true) {
            $paper->thing !== null && str_starts_with($one->supplier, 'thing:') => $paper->thing === $one->supplier,
            $names === [] || $paper->isFrom($names) => true,
            default => null,
        };
    }

    /** The day it is expected to be paid: so many days after it came, or after it is to come. */
    private static function falls(Purchase $one): ?string
    {
        $comes = $one->receivedOn ?? $one->promisedOn;

        return $comes === null ? null : CarbonImmutable::parse($comes)->addDays($one->termsDays ?? 0)->toDateString();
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
     * Bills entered for an order and not posted yet. The order counts them as billed already, and the ledger does not have them.
     *
     * @param  list<int>  $books
     * @return list<Commitment>
     */
    private static function draftBills(LegalEntity $company, array $books): array
    {
        return $books === [] ? [] : DB::table('invoices as i')->whereIn('i.company_id', $books)->where('i.move_type', 'in_invoice')->where('i.state', 'draft')->whereNull('i.removed_at')->where('i.amount_total', '>', 0)
            ->whereExists(static fn ($order) => $order->from('purchase_orders as h')->whereColumn('h.odoo_connection_id', 'i.odoo_connection_id')->whereColumn('h.company_id', 'i.company_id')->whereIn('h.state', PurchaseOrder::ELIGIBLE_STATES)->whereNull('h.removed_at')
                ->whereRaw("h.name = any(regexp_split_to_array(btrim(i.invoice_origin), '\\s*,\\s*'))"))
            ->orderBy('i.id')->get(['i.id', 'i.company_id', 'i.odoo_connection_id', 'i.invoice_origin', 'i.partner_name', 'i.partner_odoo_id', 'i.currency_code', 'i.amount_total', 'i.amount_untaxed', DB::raw('i.invoice_date_due::text as due')])
            ->map(static fn (object $one): Commitment => new Commitment('bill:draft:'.$one->id, Commitment::BILL, (int) $company->id, self::say('papers.draft_bill', ['number' => trim((string) $one->invoice_origin)]), $one->partner_name, $one->due, self::money((string) $one->amount_total, $one->currency_code), self::money((string) $one->amount_untaxed, $one->currency_code),
                ['supplier' => $one->odoo_connection_id.':'.$one->partner_odoo_id], link: '/invoices/'.$one->id, book: (int) $one->company_id))->all();
    }

    /**
     * Bills of suppliers dated since a day, paid or not: what they are for is no longer still to come.
     *
     * @param  list<int>  $books
     * @return list<ToldPaper>
     */
    private static function billsSince(array $books, CarbonImmutable $day): array
    {
        return $books === [] ? [] : DB::table('invoices')->whereIn('company_id', $books)->where('move_type', 'in_invoice')->where('state', 'posted')->whereNull('removed_at')->where('amount_total', '>', 0)->whereRaw('coalesce(invoice_date, date) >= ?', [$day->toDateString()])
            ->orderBy('id')->get(['partner_name', 'currency_code', 'amount_total', 'amount_untaxed', DB::raw('coalesce(invoice_date, date)::text as on_day')])
            ->map(static fn (object $one): ToldPaper => new ToldPaper(Commitment::BILL, [$one->partner_name], $one->on_day, self::money((string) $one->amount_total, $one->currency_code), self::money((string) $one->amount_untaxed, $one->currency_code)))->all();
    }

    /**
     * A service of a month whose bill is in the books is owed as the bill. Of the same supplier the larger of the two
     * counts, and where they are called differently only the same amount makes them perhaps one.
     *
     * @param  list<Commitment>  $services
     * @param  array<string, list<string>>  $names  of whoever tells of it, by the key of the service
     * @param  list<ToldPaper>  $papers
     * @param  Closure(Money, string, string): ?Money  $in
     * @return list<Commitment>
     */
    private static function servicesBesideBills(array $services, array $names, array $papers, Closure $in): array
    {
        $together = self::byTellerAndMonth($services, $names);
        $of = static fn (Commitment $one): Money => $together[self::month($one, $names)][$one->amount->currency];
        $mayCome = static fn (Commitment $one, ToldPaper $paper): bool => $one->on === null || $paper->isOfTheMonth($one->on);
        $services = OnceEach::of($services, $papers, static fn (Commitment $one, ToldPaper $paper): bool => $mayCome($one, $paper) && $paper->isFrom($names[$one->key]), $in,
            static fn (Commitment $one, Money $left, ToldPaper $paper): Commitment => $one->besideA(Commitment::BILL, $left, ! $paper->comesTo($one->amount, $of($one))));

        return OnceEach::of($services, $papers, static fn (Commitment $one, ToldPaper $paper): bool => $one->beside === null && $mayCome($one, $paper) && $paper->comesTo($one->amount, $of($one)), $in,
            static fn (Commitment $one, Money $left): Commitment => $one->besideA(Commitment::BILL, $left, true));
    }

    /**
     * What is rented by the month is told by its source with its own day, and the books show the same bills to come back. Of
     * one supplier the larger counts. A rent for hosting whose supplier no source is called by may be told by any of them.
     *
     * @param  list<Commitment>  $rents
     * @param  list<Commitment>  $services
     * @param  array<string, list<string>>  $names
     * @param  Closure(Money, string, string): ?Money  $in
     * @return list<Commitment>
     */
    private static function rentsBesideServices(array $rents, array $services, array $names, CarbonImmutable $today, Closure $in): array
    {
        $papers = array_map(static fn (Commitment $one): ToldPaper => new ToldPaper(Commitment::SERVICE, $names[$one->key], $one->on ?? $today->toDateString(), $one->counted()), $services);
        $together = self::byTellerAndMonth($services, $names);
        $isOne = static fn (Commitment $rent, ToldPaper $paper): bool => $paper->isFrom(ToldPaper::names([$rent->who]));
        $known = array_filter($rents, static fn (Commitment $rent): bool => array_any($papers, static fn (ToldPaper $paper): bool => $isOne($rent, $paper)));
        $isSettled = static fn (ToldPaper $paper): bool => array_any($known, static fn (Commitment $rent): bool => $isOne($rent, $paper));
        $mayBe = static fn (Commitment $rent, ToldPaper $paper): bool => ($rent->places['expense_category'] ?? null) === ExpenseCategory::HOSTING_AND_SOFTWARE && ! array_any($known, static fn (Commitment $its): bool => $its->key === $rent->key) && ! $isSettled($paper);
        $then = static fn (Commitment $rent, Money $left, ToldPaper $paper): Commitment => $rent->besideA(Commitment::SERVICE, $left, $mayBe($rent, $paper) || ! array_any($together, static fn (array $its): bool => ($its[$rent->amount->currency] ?? null)?->compareTo($rent->amount) === 0));

        // The same month first, and then what is left of the others: a year paid at once is told month by month.
        foreach ([$isOne, $mayBe] as $which) {
            $rents = OnceEach::of($rents, $papers, static fn (Commitment $rent, ToldPaper $paper): bool => $which($rent, $paper) && $rent->on !== null && $paper->isOfTheMonth($rent->on), $in, $then);
            $rents = OnceEach::of($rents, $papers, $which, $in, $then);
        }

        return $rents;
    }

    /**
     * @param  list<Commitment>  $services
     * @param  array<string, list<string>>  $names
     * @return array<string, array<string, Money>> what one teller comes to in a month, by currency
     */
    private static function byTellerAndMonth(array $services, array $names): array
    {
        $all = [];

        foreach ($services as $one) {
            $at = self::month($one, $names);
            $all[$at][$one->amount->currency] = ($all[$at][$one->amount->currency] ?? Money::zero($one->amount->currency))->plus($one->amount);
        }

        return $all;
    }

    /** @param  array<string, list<string>>  $names */
    private static function month(Commitment $one, array $names): string
    {
        return implode('|', $names[$one->key]).' '.substr($one->on ?? '', 0, 7);
    }

    /** @return Closure(Money, string, string): ?Money */
    private function inAnotherCurrency(?int $book): Closure
    {
        return function (Money $one, string $currency, string $on) use ($book): ?Money {
            try {
                return $this->rates->convert($one, $currency, CarbonImmutable::parse($on), $book);
            } catch (MissingExchangeRateException) {
                return null;
            }
        };
    }

    /**
     * The next bill of what is rented by the month, and those after it while it goes on. This month's is in the costs that
     * were told already, unless its day is still ahead and nothing was told of it.
     *
     * @return array{services: list<Commitment>, names: array<string, list<string>>} with what whoever tells of each is called
     */
    private static function services(LegalEntity $company, CarbonImmutable $today, string $until): array
    {
        $all = $names = [];
        $tellers = DB::table('connect_sources as s')->leftJoin('connect_accounts as a', 'a.id', '=', 's.connect_account_id')->where('s.legal_entity_id', $company->id)->get(['s.id', 's.name', 'a.name as account'])->keyBy('id');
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
                    self::placesOf($one), isAssumed: ! $isNext, link: '/enterprise/technology?view=technology.'.(Rentals::isLicence($one->kind) ? 'licences' : 'clouds').'&entity='.$company->id);
                $names[$all[count($all) - 1]->key] = ToldPaper::names([$tellers[$one->connect_source_id]->name ?? null, $tellers[$one->connect_source_id]->account ?? null]);
                $isNext = false;
            }
        }

        return ['services' => $all, 'names' => $names];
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
     * @return array{rents: list<Commitment>, came: list<ToldPaper>, taxes: list<Commitment>, legal: list<Commitment>} `came`: the costs of these that came this month already
     */
    private function ofTheBooks(LegalEntity $company, array $books, CarbonImmutable $today, string $until): array
    {
        if ($books === [] || EntityBooks::whyKeptApart($books) !== null) {
            return ['rents' => [], 'came' => [], 'taxes' => [], 'legal' => []];
        }

        $currency = FigureNow::currencyOf($company);
        $context = MetricContext::from(app(CompanyContext::class), DateRange::of($today, $today), $currency);
        $horizon = Horizon::of($today, max(1, (int) $today->diffInDays(CarbonImmutable::parse($until)) + 1), 'month');
        $taxes = $this->taxes->fallingDue($context, $horizon);
        $all = ['rents' => [], 'came' => [], 'taxes' => [], 'legal' => []];
        $kinds = self::kindsOfAccounts($books);
        // A cost that repeats is told which entries of the books are a tax, by account and number, as `TaxLiabilitySchedule`
        // tells them: a tax that is already named among the taxes below may not repeat here as a cost as well.
        $taxEntries = array_values(array_unique(array_filter(array_map(static fn (TaxLiability $tax): ?string => $tax->isEntry, $taxes))));

        foreach ($this->recurring->schedule($context, $horizon, $taxEntries)['series'] as $at => $one) {
            $kind = $kinds[$one['account_code']] ?? null;
            $named = ['en' => implode(', ', array_filter([$one['account_name'], $one['partner_name']])), 'ar' => implode('، ', array_filter([$one['account_name'], $one['partner_name']]))];

            $one['last_seen'] < $today->startOfMonth()->toDateString() || $all['came'][] = new ToldPaper(Commitment::BILL, [$one['partner_name']], $one['last_seen'], Money::of($one['amount'], $one['currency']));

            for ($on = CarbonImmutable::parse($one['last_seen']), $n = 0; $n < 400; $n++) {
                $on = $one['period_days'] % 30 === 0 || $one['period_days'] >= 28 ? $on->addMonthsNoOverflow(max(1, intdiv($one['period_days'] + 15, 30))) : $on->addDays($one['period_days']);

                if ($on->toDateString() > $until) {
                    break;
                }

                // One that should have come and did not is a question about the books, and no day ahead.
                $on->lessThan($today) || $all['rents'][] = new Commitment("rent:{$one['company_id']}:{$one['account_code']}:{$at}:{$on->toDateString()}", Commitment::RENT, (int) $company->id, self::say('papers.rent', ['name' => $named]), $one['partner_name'], $on->toDateString(), Money::of($one['amount'], $one['currency']), null,
                    $kind === null ? [] : ['expense_category' => $kind], isAssumed: true, book: $one['company_id']);
            }
        }

        foreach ($taxes as $one) {
            if (! in_array($one->standing, TaxLiability::SPOKEN_FOR, true) && ($owed = $one->amount->money())?->isPositive()) {
                $all['taxes'][] = new Commitment('tax:'.$one->ref, Commitment::TAX, (int) $company->id, self::say('papers.tax', ['name' => ['en' => $one->label, 'ar' => $one->labelAr], 'from' => $one->from, 'to' => $one->to]), $one->place, $one->on, $owed, isAssumed: $one->amount->isEstimated(), link: '/legal/calendar?entity='.$company->id, book: $one->companyId);
            }
        }

        foreach ($this->legal->agreed($context, $horizon) as $one) {
            if (($owed = $one->amount->money())?->isPositive()) {
                $all['legal'][] = new Commitment('legal:'.$one->key, Commitment::LEGAL, (int) $company->id, self::say('papers.legal', ['name' => ['en' => $one->label, 'ar' => $one->labelAr]]), null, $one->on, $owed, isAssumed: $one->amount->isEstimated(), link: $one->page, book: $one->companyId);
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
