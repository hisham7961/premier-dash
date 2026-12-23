<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Business\Subscriptions\SubscriptionAvailability;
use App\Models\AccountingEntryLine;
use App\Models\Company;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * One company's mirrored books, written the way the mappers write them.
 *
 * A document here is the whole of it: the header, its commercial line, the tax line Odoo posted
 * and the ledger lines behind both, with the ids shared exactly as they are in the source (an
 * invoice line, a tax line and a ledger line are one `account.move.line` read three times). A
 * fixture that wrote only the header would let a check pass for want of anything to disagree with.
 *
 * Every builder starts from the same Odoo id unless told otherwise, so two companies on two
 * connections collide by default. That is what real databases do.
 */
final class MirroredBooks
{
    private int $next;

    /** @var array<string, object> */
    private array $accounts = [];

    /** @var array<string, int> */
    private array $journals = [];

    public function __construct(public readonly Company $company, int $firstOdooId = 1000)
    {
        $this->next = $firstOdooId;
    }

    public function odooId(): int
    {
        return ++$this->next;
    }

    /** These datasets have been read. A real checkpoint names no company: it covers the connection. */
    public function read(string ...$steps): self
    {
        foreach ($steps as $step) {
            DB::table('sync_checkpoints')->updateOrInsert(
                ['odoo_connection_id' => $this->company->odoo_connection_id, 'step_key' => $step, 'company_id' => null],
                ['model' => $step, 'last_success_at' => now()->subMinutes(10), 'backfill_complete' => true, 'created_at' => now(), 'updated_at' => now()],
            );
        }

        return $this;
    }

    /** Everything the mirror can hold has been read. */
    public function readEverything(): self
    {
        return $this->read(
            'accounts', 'journals', 'taxes', 'tax_groups', 'fiscal_positions', 'partners', 'products',
            'sales_orders', 'sales_order_lines', 'purchase_orders', 'purchase_order_lines', 'invoices',
            'accounting_entries', 'ledger_lines', 'invoice_items', 'invoice_taxes', 'payments',
            'reconciliations', 'quants', 'currency_rates', 'stock_moves',
        );
    }

    /** Which documents have a file has been read from beginning to end, after all that is written so far. */
    public function readPapers(): self
    {
        $this->read('document_papers');

        DB::table('sync_checkpoints')
            ->where('odoo_connection_id', $this->company->odoo_connection_id)
            ->where('step_key', 'document_papers')
            ->update(['full_import_completed_at' => now()]);

        return $this;
    }

    /** @return object{id: int, odoo_id: int, code: string, name: string, type: string} */
    public function account(string $type, string $name, ?string $code = null): object
    {
        $key = $type.'|'.$name;

        if (isset($this->accounts[$key])) {
            return $this->accounts[$key];
        }

        $odooId = $this->odooId();
        $code ??= (string) (100000 + $odooId);

        $id = DB::table('accounting_accounts')->insertGetId([
            ...$this->owned($odooId),
            'code' => $code,
            'name' => $name,
            'account_type' => $type,
            'internal_group' => self::groupOf($type),
            'reconcile' => in_array($type, ['asset_receivable', 'liability_payable'], true),
        ]);

        return $this->accounts[$key] = (object) [
            'id' => $id, 'odoo_id' => $odooId, 'code' => $code, 'name' => $name, 'type' => $type,
        ];
    }

    public function journal(string $type): int
    {
        if (isset($this->journals[$type])) {
            return $this->journals[$type];
        }

        $odooId = $this->odooId();

        DB::table('journals')->insert([
            ...$this->owned($odooId),
            'name' => 'Fixture '.$type.' journal',
            'code' => strtoupper(substr($type, 0, 3)),
            'type' => $type,
        ]);

        return $this->journals[$type] = $odooId;
    }

    /** @param  array<string, mixed>  $with */
    public function partner(string $name, array $with = []): int
    {
        $odooId = $with['odoo_id'] ?? $this->odooId();

        DB::table('partners')->insert([
            ...$this->owned($odooId),
            'name' => $name,
            'display_name' => $name,
            'commercial_partner_odoo_id' => $odooId,
            'is_company' => true,
            'is_customer' => true,
            'is_supplier' => true,
            ...$with,
        ]);

        return $odooId;
    }

    /** @param  string  $type  Odoo's own: `consu` for goods, `service` for work */
    public function product(string $name, string $type = 'consu', ?int $odooId = null): int
    {
        $odooId ??= $this->odooId();

        // Every company of one account has the same products, so another's books may have written it.
        DB::table('products')->updateOrInsert(['odoo_connection_id' => $this->company->odoo_connection_id, 'odoo_id' => $odooId], [
            'name' => $name,
            'product_type' => $type,
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $odooId;
    }

    /** A tax of one country, or of none that Odoo names. */
    public function tax(string $name, ?string $country, string $use = 'sale', string $rate = '5'): int
    {
        $odooId = $this->odooId();

        DB::table('taxes')->insert([
            ...$this->owned($odooId),
            'name' => $name,
            'type_tax_use' => $use,
            'amount_type' => 'percent',
            'amount' => $rate,
            'country_code' => $country,
        ]);

        return $odooId;
    }

    public function fiscalPosition(string $name, ?string $country): int
    {
        $odooId = $this->odooId();

        DB::table('fiscal_positions')->insert([...$this->owned($odooId), 'name' => $name, 'country_code' => $country]);

        return $odooId;
    }

    /** Units of the currency for one unit of the company's own, from this day on, as Odoo keeps it. */
    public function rate(string $currency, string $date, string $rate): void
    {
        DB::table('currency_rates')->insert([
            'odoo_connection_id' => $this->company->odoo_connection_id,
            'odoo_id' => $this->odooId(),
            'company_id' => $this->company->id,
            'currency_code' => $currency,
            'base_currency_code' => $this->company->currency_code,
            'rate_date' => $date,
            'rate' => $rate,
            'inverse_rate' => (string) BigDecimal::one()->dividedBy($rate, 12, RoundingMode::HalfUp),
            'source' => 'odoo',
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * A subscription and what was observed of it, one row for every day something changed.
     *
     * @param  array<string, array{0: string, 1: string, 2?: string}>  $history  day => state, monthly amount, billing cycle
     */
    public function subscription(string $name, array $history, ?int $partner = null): object
    {
        $last = end($history);
        $order = $this->order($name, (string) array_key_first($history), [['subtotal' => $last[1]]], [
            'partner' => $partner, 'is_subscription' => true, 'subscription_state' => $last[0], 'recurring_monthly' => $last[1],
        ]);

        foreach ($history as $day => $row) {
            DB::table('subscription_observations')->insert([
                'odoo_connection_id' => $this->company->odoo_connection_id,
                'company_id' => $this->company->id,
                'sales_order_id' => $order->id,
                'order_odoo_id' => $order->odoo_id,
                'observed_on' => $day,
                'subscription_state' => $row[0],
                'recurring_monthly' => $row[1],
                'currency_code' => $this->company->currency_code,
                'billing_cycle_key' => $row[2] ?? 'month',
                'first_sighting' => $day === array_key_first($history),
            ]);
        }

        return $order;
    }

    /** The observer ran on every day from one to another, and this Odoo account does record subscriptions. */
    public function watched(string $from, string $to): self
    {
        DB::table('odoo_connections')->where('id', $this->company->odoo_connection_id)->update([
            'subscription_state' => SubscriptionAvailability::DISCOVERED, 'subscription_shape' => SubscriptionAvailability::ORDER_FLAG,
        ]);

        for ($day = CarbonImmutable::parse($from); $day->toDateString() <= $to; $day = $day->addDay()) {
            DB::table('subscription_observation_runs')->insert([
                'odoo_connection_id' => $this->company->odoo_connection_id,
                'observed_on' => $day->toDateString(),
                'subscriptions_seen' => 1,
                'observations_written' => 0,
                'ran_at' => $day->toDateString().' 03:00:00',
            ]);
        }

        return $this;
    }

    /**
     * One document with everything a posted one has.
     *
     * @param  array<string, mixed>  $with  `untaxed`, `tax`, `partner`, `account` (its commercial
     *                                      account), `lines` (subtotals; one line of the whole
     *                                      amount by default), `ledger`, `items` and `tax_line`
     *                                      switched off one at a time; anything else is a column
     * @return object{id: int, odoo_id: int, name: ?string, line_odoo_ids: list<int>}
     */
    public function document(string $type, ?string $name, string $date, array $with = []): object
    {
        $untaxed = (string) ($with['untaxed'] ?? '100.000');
        $tax = (string) ($with['tax'] ?? '0');
        $total = (string) BigDecimal::of($untaxed)->plus($tax);
        $lines = $with['lines'] ?? [$untaxed];
        $partner = $with['partner'] ?? null;
        $refund = str_ends_with($type, '_refund');
        $sale = str_starts_with($type, 'out_');
        $sign = $refund ? '-1' : '1';
        // Odoo signs a total by which way the money goes: a bill is negative, and its refund positive.
        $flow = $sale !== $refund ? '1' : '-1';
        $state = $with['state'] ?? 'posted';
        $odooId = $with['odoo_id'] ?? $this->odooId();
        $account = $with['account'] ?? ($sale
            ? $this->account('income', 'Fixture sales')
            : $this->account('expense', 'Fixture running costs'));
        $partnerId = $partner === null ? null : DB::table('partners')
            ->where('odoo_connection_id', $this->company->odoo_connection_id)
            ->where('odoo_id', $partner)->value('id');
        $partnerName = $partner === null ? null : DB::table('partners')->where('id', $partnerId)->value('name');
        $currency = $with['currency_code'] ?? $this->company->currency_code;
        $rate = (string) ($with['rate'] ?? '1');
        $inBooks = static fn (string $amount): string => (string) BigDecimal::of($amount)->multipliedBy($rate);
        $columns = array_diff_key($with, array_flip([
            'untaxed', 'tax', 'lines', 'partner', 'account', 'ledger', 'items', 'tax_line', 'rate', 'odoo_id', 'tax_odoo_id', 'tax_odoo_ids', 'product', 'quantity',
        ]));

        $id = DB::table('invoices')->insertGetId([
            ...$this->owned($odooId),
            'name' => $name,
            'move_type' => $type,
            'state' => $state,
            'payment_state' => 'not_paid',
            'partner_id' => $partnerId,
            'partner_odoo_id' => $partner,
            'commercial_partner_odoo_id' => $partner,
            'partner_name' => $partnerName,
            'invoice_date' => $date,
            'date' => $date,
            'currency_code' => $currency,
            'amount_untaxed' => $untaxed,
            'amount_tax' => $tax,
            'amount_total' => $total,
            'amount_residual' => $total,
            'amount_untaxed_signed' => $inBooks((string) BigDecimal::of($untaxed)->multipliedBy($flow)),
            'amount_total_signed' => $inBooks((string) BigDecimal::of($total)->multipliedBy($flow)),
            'amount_residual_signed' => $inBooks((string) BigDecimal::of($total)->multipliedBy($flow)),
            'company_currency_code' => $this->company->currency_code,
            'rate_to_company' => $rate,
            'journal_odoo_id' => $this->journal($sale ? 'sale' : 'purchase'),
            'ref' => $sale ? null : 'SUP-'.$odooId,
            'odoo_create_date' => $date.' 08:00:00',
            ...$columns,
        ]);

        $header = DB::table('invoices')->where('id', $id)->first();
        $context = [
            'invoice_id' => $id,
            'move_odoo_id' => $odooId,
            'move_name' => $name,
            'move_type' => $type,
            'move_state' => $state,
            'partner_id' => $partnerId,
            'partner_odoo_id' => $partner,
            'journal_odoo_id' => $header->journal_odoo_id,
            'journal_type' => $sale ? 'sale' : 'purchase',
            'date' => $header->date,
            'currency_code' => $currency,
        ];

        // A sale credits its account and debits the customer; a refund and a purchase each turn it once.
        $credit = $sale !== $refund;
        $lineIds = [];

        foreach ($lines as $subtotal) {
            $lineId = $this->odooId();
            $lineIds[] = $lineId;

            if ($with['ledger'] ?? true) {
                $this->ledgerLine($account, $inBooks((string) $subtotal), $credit, [
                    ...$context, 'odoo_id' => $lineId, 'product_odoo_id' => ($with['items'] ?? true) ? $with['product'] ?? 900000 + $lineId : null,
                    'amount_currency' => $credit ? '-'.$subtotal : $subtotal,
                ]);
            }

            if ($with['items'] ?? true) {
                DB::table('invoice_items')->insert([
                    ...$this->owned($lineId),
                    'invoice_id' => $id,
                    'move_odoo_id' => $odooId,
                    'product_odoo_id' => $with['product'] ?? 900000 + $lineId,
                    'product_id' => isset($with['product']) ? DB::table('products')->where(['odoo_connection_id' => $this->company->odoo_connection_id, 'odoo_id' => $with['product']])->value('id') : null,
                    'name' => 'Fixture product',
                    'quantity' => $with['quantity'] ?? '1',
                    'price_unit' => $subtotal,
                    'price_subtotal' => $subtotal,
                    'price_total' => $subtotal,
                    'currency_code' => $currency,
                    'account_odoo_id' => $account->odoo_id,
                    'move_type' => $type,
                    'move_state' => $state,
                    'invoice_date' => $header->invoice_date,
                    'sign' => $sign,
                    'display_type' => 'product',
                    'is_downpayment' => false,
                    'tax_odoo_ids' => json_encode($with['tax_odoo_ids'] ?? []),
                ]);
            }
        }

        if (! BigDecimal::of($tax)->isZero()) {
            $lineId = $this->odooId();

            if ($with['ledger'] ?? true) {
                $this->ledgerLine(
                    $this->account('liability_current', 'Fixture tax account'),
                    $inBooks($tax), $credit, [...$context, 'odoo_id' => $lineId, 'amount_currency' => $credit ? '-'.$tax : $tax],
                );
            }

            if ($with['tax_line'] ?? true) {
                DB::table('invoice_taxes')->insert([
                    ...$this->owned($lineId),
                    'invoice_id' => $id,
                    'move_odoo_id' => $odooId,
                    'tax_odoo_id' => $with['tax_odoo_id'] ?? null,
                    'tax_id' => isset($with['tax_odoo_id']) ? DB::table('taxes')
                        ->where('odoo_connection_id', $this->company->odoo_connection_id)
                        ->where('odoo_id', $with['tax_odoo_id'])->value('id') : null,
                    'name' => 'Fixture tax',
                    'base_amount_company' => $inBooks($untaxed),
                    'tax_amount_company' => $inBooks($tax),
                    'tax_amount' => $tax,
                    'currency_code' => $currency,
                    'company_currency_code' => $this->company->currency_code,
                    'move_type' => $type,
                    'move_state' => $state,
                    'invoice_date' => $header->invoice_date,
                    'sign' => $sign,
                ]);
            }
        }

        if ($with['ledger'] ?? true) {
            $this->ledgerLine(
                $sale ? $this->account('asset_receivable', 'Fixture customers') : $this->account('liability_payable', 'Fixture suppliers'),
                $inBooks($total), ! $credit, [
                    ...$context, 'odoo_id' => $this->odooId(), 'amount_residual' => $inBooks($total),
                    'amount_currency' => $credit ? $total : '-'.$total,
                ],
            );
        }

        return (object) ['id' => $id, 'odoo_id' => $odooId, 'name' => $name, 'line_odoo_ids' => $lineIds];
    }

    /** @param  array<string, mixed>  $with */
    public function invoice(string $name, string $date, array $with = []): object
    {
        return $this->document('out_invoice', $name, $date, $with);
    }

    /** @param  array<string, mixed>  $with */
    public function creditNote(string $name, string $date, array $with = []): object
    {
        return $this->document('out_refund', $name, $date, $with);
    }

    /** @param  array<string, mixed>  $with */
    public function bill(string $name, string $date, array $with = []): object
    {
        return $this->document('in_invoice', $name, $date, $with);
    }

    /**
     * An entry that is not a document.
     *
     * @param  list<array{0: object, 1: string, 2: string}>  $legs  account, debit, credit
     * @param  array<string, mixed>  $with  `journal` is the journal's type, and `journal_odoo_id` one of several of a type
     * @return object{id: int, odoo_id: int, name: ?string}
     */
    public function entry(?string $name, string $date, array $legs, array $with = []): object
    {
        $odooId = $with['odoo_id'] ?? $this->odooId();
        $journal = $with['journal'] ?? 'general';
        $journalOdooId = $with['journal_odoo_id'] ?? $this->journal($journal);
        $state = $with['state'] ?? 'posted';
        $debits = BigDecimal::zero();

        foreach ($legs as $leg) {
            $debits = $debits->plus($leg[1]);
        }

        $id = DB::table('accounting_entries')->insertGetId([
            ...$this->owned($odooId),
            'name' => $name,
            'ref' => $with['ref'] ?? null,
            'date' => $date,
            'state' => $state,
            'move_type' => 'entry',
            'journal_odoo_id' => $journalOdooId,
            'amount_total_signed' => (string) $debits,
            'currency_code' => $this->company->currency_code,
            'removed_at' => $with['removed_at'] ?? null,
        ]);

        foreach ($legs as $leg) {
            $credit = BigDecimal::of($leg[2])->isPositive();

            $this->ledgerLine($leg[0], $credit ? $leg[2] : $leg[1], $credit, [
                'accounting_entry_id' => $id,
                'move_odoo_id' => $odooId,
                'move_name' => $name,
                'move_type' => 'entry',
                'move_state' => $state,
                'journal_odoo_id' => $journalOdooId,
                'journal_type' => $journal,
                'date' => $date,
                'odoo_id' => $this->odooId(),
                ...($leg[3] ?? []),
            ]);
        }

        return (object) ['id' => $id, 'odoo_id' => $odooId, 'name' => $name];
    }

    /** @param  array<string, mixed>  $with */
    public function ledgerLine(object $account, string $amount, bool $credit, array $with): int
    {
        $odooId = $with['odoo_id'] ?? $this->odooId();
        // A negative amount on one side is written on the other, as Odoo writes it.
        $value = BigDecimal::of($amount);
        $credit = $value->isNegative() ? ! $credit : $credit;
        $amount = (string) $value->abs();

        return DB::table('accounting_entry_lines')->insertGetId([
            ...$this->owned($odooId),
            'accounting_account_id' => $account->id,
            'account_odoo_id' => $account->odoo_id,
            'account_code' => $account->code,
            'account_type' => $account->type,
            'internal_group' => self::groupOf($account->type),
            'debit' => $credit ? '0' : $amount,
            'credit' => $credit ? $amount : '0',
            'balance' => $credit ? '-'.$amount : $amount,
            'company_currency_code' => $this->company->currency_code,
            'currency_code' => $this->company->currency_code,
            'amount_currency' => $credit ? '-'.$amount : $amount,
            'amount_residual' => '0',
            'reconciled' => false,
            ...$with,
        ]);
    }

    /**
     * @param  array<string, mixed>  $with  any column; `journal` is the journal's type
     * @return object{id: int, odoo_id: int, name: ?string, receivable_line: int}
     */
    public function payment(?string $name, string $date, string $amount, array $with = []): object
    {
        $odooId = $with['odoo_id'] ?? $this->odooId();
        $moveOdooId = array_key_exists('move_odoo_id', $with) ? $with['move_odoo_id'] : $this->odooId();
        $inbound = ($with['payment_type'] ?? 'inbound') === 'inbound';
        $journal = $with['journal'] ?? 'bank';
        $partner = $with['partner'] ?? null;
        $columns = array_diff_key($with, array_flip(['journal', 'partner', 'odoo_id', 'move_odoo_id', 'ledger']));

        $id = DB::table('payments')->insertGetId([
            ...$this->owned($odooId),
            'name' => $name,
            'payment_type' => 'inbound',
            'partner_type' => $inbound ? 'customer' : 'supplier',
            'partner_odoo_id' => $partner,
            'partner_id' => $partner === null ? null : DB::table('partners')
                ->where('odoo_connection_id', $this->company->odoo_connection_id)->where('odoo_id', $partner)->value('id'),
            'state' => 'paid',
            'date' => $date,
            'amount' => $amount,
            'currency_code' => $this->company->currency_code,
            'amount_company' => $amount,
            'company_currency_code' => $this->company->currency_code,
            'journal_odoo_id' => $this->journal($journal),
            'journal_type' => $journal,
            'move_odoo_id' => $moveOdooId,
            'is_internal_transfer' => false,
            'is_reconciled' => false,
            ...$columns,
        ]);

        $line = 0;

        if ($moveOdooId !== null && ($with['ledger'] ?? true)) {
            $line = $this->odooId();
            $context = [
                'move_odoo_id' => $moveOdooId, 'move_name' => $name, 'move_type' => 'entry', 'move_state' => 'posted',
                'journal_odoo_id' => $this->journal($journal), 'journal_type' => $journal, 'date' => $date,
                'partner_odoo_id' => $partner,
            ];

            $this->ledgerLine($this->account('asset_cash', 'Fixture bank'), $amount, ! $inbound, [...$context, 'odoo_id' => $this->odooId()]);
            $this->ledgerLine(
                $inbound ? $this->account('asset_receivable', 'Fixture customers') : $this->account('liability_payable', 'Fixture suppliers'),
                $amount, $inbound, [...$context, 'odoo_id' => $line, 'amount_residual' => $inbound ? '-'.$amount : $amount],
            );
        }

        return (object) ['id' => $id, 'odoo_id' => $odooId, 'name' => $name, 'receivable_line' => $line];
    }

    /**
     * A journal of its own with the account it is kept on.
     *
     * @param  array<string, mixed>  $with  any column of the journal
     * @return object{odoo_id: int, code: string, type: string, account: object, currency: string}
     */
    public function bankJournal(string $code, array $with = []): object
    {
        $odooId = $this->odooId();
        $type = $with['type'] ?? 'bank';
        $account = $this->account('asset_cash', 'Fixture '.$code);

        DB::table('journals')->insert([
            ...$this->owned($odooId),
            'name' => 'Fixture '.$code,
            'code' => $code,
            'type' => $type,
            'default_account_odoo_id' => $account->odoo_id,
            ...$with,
        ]);

        return (object) [
            'odoo_id' => $odooId, 'code' => $code, 'type' => $type, 'account' => $account,
            'currency' => $with['currency_code'] ?? $this->company->currency_code,
        ];
    }

    /**
     * One statement of the bank, with its lines and the entry Odoo writes for each of them.
     *
     * @param  list<array{0: string, 1: string, 2?: array<string, mixed>}>  $lines  day, amount, and any column of the line
     * @param  array<string, mixed>  $with  any column of the statement
     * @return object{odoo_id: int, line_odoo_ids: list<int>}
     */
    public function statement(object $journal, string $opening, array $lines, array $with = []): object
    {
        $odooId = $with['odoo_id'] ?? $this->odooId();
        $closing = BigDecimal::of($opening);
        $ids = [];
        $order = null;

        foreach ($lines as $line) {
            [$id, $key] = $this->bankLine($journal, $line[0], $line[1], ['statement_odoo_id' => $odooId, ...($line[2] ?? [])]);
            $ids[] = $id;
            $order ??= $key;
            $closing = $closing->plus($line[1]);
        }

        DB::table('bank_statements')->insert([
            ...$this->owned($odooId),
            'journal_odoo_id' => $journal->odoo_id,
            'date' => $lines === [] ? null : end($lines)[0],
            'order_key' => $order,
            'currency_code' => $journal->currency,
            'opening_balance' => $opening,
            'stated_balance' => (string) $closing,
            'computed_balance' => (string) $closing,
            ...array_diff_key($with, ['odoo_id' => true]),
        ]);

        return (object) ['odoo_id' => $odooId, 'line_odoo_ids' => $ids];
    }

    /**
     * One movement the bank recorded, matched unless the columns given say otherwise.
     *
     * @param  array<string, mixed>  $with  any column; `state` is the entry's, and `ledger` switches it off
     * @return array{0: int, 1: string} its Odoo id and the key Odoo orders it by
     */
    public function bankLine(object $journal, string $date, string $amount, array $with = []): array
    {
        $odooId = $with['odoo_id'] ?? $this->odooId();
        $key = str_replace('-', '', $date).'2147483646'.str_pad((string) $odooId, 10, '0', STR_PAD_LEFT);
        $value = BigDecimal::of($amount)->abs();
        $in = BigDecimal::of($amount)->isPositive();
        $entry = null;

        if ($with['ledger'] ?? true) {
            $legs = [[$journal->account, (string) $value, '0'], [$this->account('asset_receivable', 'Fixture customers'), '0', (string) $value]];
            $legs = $in ? $legs : [[$legs[1][0], (string) $value, '0'], [$legs[0][0], '0', (string) $value]];
            $entry = $this->entry($journal->code.'/'.$odooId, $date, $legs, [
                'journal' => $journal->type, 'journal_odoo_id' => $journal->odoo_id, 'state' => $with['state'] ?? 'posted',
            ])->odoo_id;
        }

        DB::table('bank_statement_lines')->insert([
            ...$this->owned($odooId),
            'journal_odoo_id' => $journal->odoo_id,
            'entry_odoo_id' => $entry,
            'date' => $date,
            'order_key' => $key,
            'currency_code' => $journal->currency,
            'amount' => $amount,
            'is_reconciled' => true,
            'amount_residual' => '0',
            ...array_diff_key($with, array_flip(['odoo_id', 'state', 'ledger'])),
        ]);

        return [$odooId, $key];
    }

    /**
     * A file somebody attached to a document.
     *
     * @param  array<string, mixed>  $with  any column
     */
    public function paper(object $document, array $with = []): int
    {
        $odooId = $with['odoo_id'] ?? $this->odooId();

        DB::table('document_papers')->insert([
            ...$this->owned($odooId),
            'document_odoo_id' => $document->odoo_id,
            'kept_since' => now(),
            ...$with,
        ]);

        return $odooId;
    }

    /** A partial reconcile between two ledger lines, as `account.partial.reconcile` records one. */
    public function match(int $debitLineOdooId, int $creditLineOdooId, string $amount, string $on): void
    {
        DB::table('accounting_reconciliations')->insert([
            ...$this->owned($this->odooId()),
            'debit_move_line_odoo_id' => $debitLineOdooId,
            'credit_move_line_odoo_id' => $creditLineOdooId,
            'amount' => $amount,
            'max_date' => $on,
        ]);
    }

    /** The receivable or payable line of a document: what a payment is matched against. */
    public function openLine(object $document): int
    {
        return (int) DB::table('accounting_entry_lines')
            ->where('odoo_connection_id', $this->company->odoo_connection_id)
            ->where('move_odoo_id', $document->odoo_id)
            ->whereIn('account_type', [AccountingEntryLine::RECEIVABLE_TYPE, AccountingEntryLine::PAYABLE_TYPE])
            ->value('odoo_id');
    }

    /**
     * @param  list<array<string, mixed>>  $lines  each with `ordered`, `moved` (delivered or received),
     *                                             `invoiced`, `subtotal`, `product` and `uom`
     * @param  array<string, mixed>  $with
     * @return object{id: int, odoo_id: int, name: string}
     */
    public function order(string $name, string $date, array $lines, array $with = []): object
    {
        return $this->anOrder('sales_orders', 'sales_order_items', 'sales_order_id', ['product_uom_qty', 'qty_delivered'], $name, $date, $lines, [
            'state' => 'sale', ...$with,
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  array<string, mixed>  $with
     * @return object{id: int, odoo_id: int, name: string}
     */
    public function purchase(string $name, string $date, array $lines, array $with = []): object
    {
        return $this->anOrder('purchase_orders', 'purchase_order_items', 'purchase_order_id', ['product_qty', 'qty_received'], $name, $date, $lines, [
            'state' => 'purchase', ...$with,
        ]);
    }

    /**
     * @param  array{0: string, 1: string}  $quantities
     * @param  list<array<string, mixed>>  $lines
     * @param  array<string, mixed>  $with
     */
    private function anOrder(string $table, string $items, string $foreign, array $quantities, string $name, string $date, array $lines, array $with): object
    {
        $odooId = $with['odoo_id'] ?? $this->odooId();
        $partner = $with['partner'] ?? null;
        $untaxed = BigDecimal::zero();

        foreach ($lines as $line) {
            $untaxed = $untaxed->plus($line['subtotal'] ?? '100.000');
        }

        $id = DB::table($table)->insertGetId([
            ...$this->owned($odooId),
            'name' => $name,
            'partner_odoo_id' => $partner,
            'date_order' => $date.' 07:00:00',
            'currency_code' => $this->company->currency_code,
            'company_currency_code' => $this->company->currency_code,
            'amount_untaxed' => (string) $untaxed,
            'amount_total' => (string) $untaxed,
            ...array_diff_key($with, array_flip(['odoo_id', 'partner'])),
        ]);

        foreach ($lines as $line) {
            DB::table($items)->insert([
                ...$this->owned($this->odooId()),
                $foreign => $id,
                'order_odoo_id' => $odooId,
                'product_odoo_id' => $line['product'] ?? 900001,
                'uom_odoo_id' => $line['uom'] ?? 1,
                'name' => 'Fixture product',
                $quantities[0] => $line['ordered'] ?? '1',
                $quantities[1] => $line['moved'] ?? '0',
                'qty_invoiced' => $line['invoiced'] ?? '0',
                'price_unit' => $line['subtotal'] ?? '100.000',
                'price_subtotal' => $line['subtotal'] ?? '100.000',
                'price_total' => $line['subtotal'] ?? '100.000',
                'currency_code' => $this->company->currency_code,
                'order_date' => $date.' 07:00:00',
            ]);
        }

        return (object) ['id' => $id, 'odoo_id' => $odooId, 'name' => $name];
    }

    /** A quantity on a shelf, with the value Odoo gives it or none. */
    public function stock(string $quantity, ?string $value, string $usage = 'internal'): void
    {
        DB::table('inventory_balances')->insert([
            ...array_diff_key($this->owned($this->odooId()), ['created_at' => true, 'updated_at' => true]),
            'product_odoo_id' => 900001,
            'location_odoo_id' => 8,
            'location_usage' => $usage,
            'quantity' => $quantity,
            'value' => $value,
            'currency_code' => $this->company->currency_code,
        ]);
    }

    /** @return array<string, mixed> */
    private function owned(int $odooId): array
    {
        return [
            'odoo_connection_id' => $this->company->odoo_connection_id,
            'odoo_id' => $odooId,
            'company_id' => $this->company->id,
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    private static function groupOf(string $type): string
    {
        return match (true) {
            str_starts_with($type, 'asset') => 'asset',
            str_starts_with($type, 'liability') => 'liability',
            str_starts_with($type, 'income') => 'income',
            str_starts_with($type, 'expense') => 'expense',
            default => 'equity',
        };
    }
}
