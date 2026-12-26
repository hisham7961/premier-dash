<?php

declare(strict_types=1);

namespace App\Domain\Sync\Practice;

use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * Tells the days of an invented company in the records Odoo would hold of them: every document with its lines, every
 * entry balanced, every payment matched with what it paid. It adds up what is told and nothing besides.
 *
 * A day of the story is `on` and one of: `sells {to, lines, due?, paid?}`, `takes_back {from, lines, for}`,
 * `buys {from, lines, planned, received?}`, `spends {account, amount}`, `puts_in {amount}`,
 * `subscribes {who, product, month}`. A line is the key of a product, a quantity and a price.
 */
final class StoryInOdooWords
{
    private const CHART = [
        'bank' => ['1010', 'Bank', 'asset_cash', 'asset'],
        'debtors' => ['1100', 'Trade Receivables', 'asset_receivable', 'asset'],
        'stock' => ['1200', 'Inventory', 'asset_current', 'asset'],
        'creditors' => ['2100', 'Trade Payables', 'liability_payable', 'liability'],
        'equity' => ['3000', 'Capital', 'equity', 'equity'],
        'sales' => ['4000', 'Product Sales', 'income', 'income'],
        'cost' => ['5000', 'Cost of Goods Sold', 'expense_direct_cost', 'expense'],
        'rent' => ['6200', 'Rent', 'expense', 'expense'],
        'salaries' => ['6100', 'Salaries', 'expense', 'expense'],
    ];

    /** Every model is there, also where the story has nothing of it: nothing is an answer, and missing is another. */
    private const MODELS = [
        'res.company', 'res.currency', 'res.currency.rate', 'account.account', 'account.journal', 'account.tax.group', 'account.tax', 'account.fiscal.position',
        'res.partner', 'uom.uom', 'product.category', 'product.product', 'sale.subscription.plan', 'stock.warehouse', 'stock.location', 'stock.lot', 'sale.order',
        'sale.order.line', 'purchase.order', 'purchase.order.line', 'account.move', 'account.move.line', 'account.payment', 'account.partial.reconcile',
        'stock.picking', 'stock.move', 'stock.quant', 'account.bank.statement', 'account.bank.statement.line', 'ir.attachment',
    ];

    /** @var array<string, list<array<string, mixed>>> */
    private array $records;

    private int $next = 100;

    /** @var array{0: int, 1: string} */
    private array $company = [0, ''];

    /** @var array{0: int, 1: string} */
    private array $currency = [1, ''];

    /** @var array<string, array{0: int, 1: string}> accounts, journals, partners, products and places by their word */
    private array $known = [];

    /** @var array<string, array{product: string, on_hand: BigDecimal}> */
    private array $stock = [];

    /** @var array<string, string> what a product cost, by its key */
    private array $cost = [];

    /** @var array<string, array{move: int, line: int, left: BigDecimal}> the invoices by the word they were given */
    private array $invoices = [];

    /**
     * @param  list<array<string, mixed>>  $companies
     * @return array<string, list<array<string, mixed>>> by model
     */
    public function of(array $companies): array
    {
        $this->records = array_fill_keys(self::MODELS, []);
        $this->put('uom.uom', ['id' => 1, 'name' => 'Units', 'category_id' => [1, 'Unit'], 'factor' => 1.0, 'factor_inv' => 1.0, 'rounding' => 0.01, 'uom_type' => 'reference', 'active' => true]);
        $this->put('product.category', ['id' => 1, 'name' => 'Goods', 'parent_id' => false, 'complete_name' => 'Goods']);
        $this->put('sale.subscription.plan', ['id' => 1, 'name' => 'Monthly', 'billing_period_value' => 1, 'billing_period_unit' => 'month', 'active' => true]);

        foreach ($companies as $at => $company) {
            $this->begin($at + 1, $company);

            foreach ($company['story'] as $day) {
                $on = CarbonImmutable::parse((string) $day['on']);

                match (true) {
                    isset($day['sells']) => $this->sale($on, $day['sells']),
                    isset($day['takes_back']) => $this->takenBack($on, $day['takes_back']),
                    isset($day['buys']) => $this->purchase($on, $day['buys']),
                    isset($day['spends']) => $this->entry($on, 'general', [[$day['spends']['account'], $day['spends']['amount'], '0'], ['bank', '0', $day['spends']['amount']]]),
                    isset($day['puts_in']) => $this->entry($on, 'bank', [['bank', $day['puts_in']['amount'], '0'], ['equity', '0', $day['puts_in']['amount']]]),
                    isset($day['subscribes']) => $this->subscription($on, $day['subscribes']),
                };
            }

            $this->whatIsLeftOnTheShelf();
        }

        return $this->records;
    }

    /** @param  array<string, mixed>  $told */
    private function begin(int $id, array $told): void
    {
        [$this->known, $this->stock, $this->cost, $this->invoices] = [[], [], [], []];
        $this->company = [$id, (string) $told['name']];
        $currency = array_find($this->records['res.currency'], static fn (array $one): bool => $one['name'] === $told['currency']);
        $this->currency = [(int) ($currency['id'] ?? count($this->records['res.currency']) + 1), (string) $told['currency']];
        $currency === null && $this->put('res.currency', ['id' => $this->currency[0], 'name' => $told['currency'], 'full_name' => $told['currency'], 'symbol' => $told['currency'], 'decimal_places' => 3, 'rounding' => 0.001, 'position' => 'before', 'active' => true]);
        $this->put('res.company', ['id' => $id, 'name' => $told['name'], 'currency_id' => $this->currency, 'country_id' => $told['country'], 'parent_id' => false, 'vat' => false, 'email' => false, 'phone' => false, 'sequence' => $id, 'active' => true]);

        foreach (self::CHART as $word => [$code, $name, $type, $group]) {
            $this->known['account.'.$word] = [$this->next, $name];
            $this->put('account.account', ['id' => $this->next++, 'code' => $code, 'name' => $name, 'account_type' => $type, 'internal_group' => $group, 'reconcile' => in_array($word, ['debtors', 'creditors'], true), 'deprecated' => false, 'company_id' => $this->company, 'currency_id' => false]);
        }

        foreach (['bank' => 'bank', 'sale' => 'sales', 'purchase' => 'stock', 'general' => 'rent'] as $type => $account) {
            $this->known['journal.'.$type] = [$this->next, ucfirst($type)];
            $this->put('account.journal', ['id' => $this->next++, 'name' => ucfirst($type), 'code' => strtoupper(substr($type, 0, 4)), 'type' => $type, 'company_id' => $this->company, 'currency_id' => false, 'default_account_id' => $this->known['account.'.$account], 'active' => true]);
        }

        foreach ($told['partners'] as $word => $name) {
            $this->known['partner.'.$word] = [$this->next, $name];
            $this->put('res.partner', ['id' => $this->next, 'name' => $name, 'display_name' => $name, 'commercial_partner_id' => [$this->next, $name], 'parent_id' => false, 'company_id' => $this->company, 'is_company' => true, 'customer_rank' => 1, 'supplier_rank' => 1, 'email' => false, 'phone' => false, 'mobile' => false, 'vat' => false, 'street' => false, 'street2' => false, 'city' => false, 'state_id' => false, 'zip' => false, 'country_id' => $told['country'], 'lang' => 'en_US', 'active' => true, 'create_date' => self::at(CarbonImmutable::now()->subYear())]);
            $this->next++;
        }

        foreach ($told['products'] as $word => $one) {
            $this->known['product.'.$word] = [$this->next, $one['name']];
            $this->cost[$word] = $one['cost'];
            $this->put('product.product', ['id' => $this->next, 'name' => $one['name'], 'product_tmpl_id' => [$this->next, $one['name']], 'default_code' => $one['code'], 'barcode' => false, 'categ_id' => [1, 'Goods'], 'company_id' => $this->company, 'type' => 'consu', 'is_storable' => true, 'uom_id' => [1, 'Units'], 'list_price' => $one['price'], 'lst_price' => $one['price'], 'standard_price' => $one['cost'], 'currency_id' => $this->currency, 'active' => true]);
            $this->next++;
        }

        foreach (['shelf' => 'internal', 'suppliers' => 'supplier', 'customers' => 'customer'] as $word => $usage) {
            $this->known['place.'.$word] = [$this->next, ucfirst($word)];
            $this->put('stock.location', ['id' => $this->next++, 'name' => ucfirst($word), 'complete_name' => ucfirst($word), 'usage' => $usage, 'location_id' => false, 'warehouse_id' => false, 'company_id' => $this->company, 'active' => true]);
        }

        $this->known['house'] = [$this->next, 'Store'];
        $this->put('stock.warehouse', ['id' => $this->next++, 'name' => 'Store', 'code' => 'ST'.$id, 'company_id' => $this->company, 'view_location_id' => $this->known['place.shelf'], 'lot_stock_id' => $this->known['place.shelf'], 'active' => true]);
    }

    /** @param  array<string, mixed>  $told */
    private function sale(CarbonImmutable $on, array $told): void
    {
        $order = $this->order($on, $told);
        $invoice = $this->document('out_invoice', $on, $told['to'], $told['lines'], $on->addDays((int) ($told['due'] ?? 30)), $order[1]);
        isset($told['word']) && $this->invoices[$told['word']] = $invoice;

        foreach ($told['lines'] as [$product, $quantity]) {
            $this->moved($on, $product, $quantity, 'shelf', 'customers', $told['to'], $order);
        }

        foreach ($told['paid'] ?? [] as $day => $amount) {
            $this->payment(CarbonImmutable::parse($day), $told['to'], $amount, $invoice);
        }
    }

    /**
     * @param  array<string, mixed>  $told
     * @param  array<string, mixed>  $with
     * @return array{0: int, 1: string}
     */
    private function order(CarbonImmutable $on, array $told, array $with = []): array
    {
        $order = [$this->next, 'S'.$this->next++];
        $total = self::worth($told['lines']);
        $this->put('sale.order', $with + [
            'id' => $order[0], 'name' => $order[1], 'company_id' => $this->company, 'partner_id' => $this->known['partner.'.$told['to']], 'date_order' => self::at($on), 'commitment_date' => false,
            'state' => 'sale', 'invoice_status' => 'invoiced', 'delivery_status' => 'full', 'currency_id' => $this->currency, 'amount_untaxed' => $total, 'amount_tax' => '0', 'amount_total' => $total,
            'user_id' => false, 'team_id' => false, 'client_order_ref' => false, 'note' => false, 'create_date' => self::at($on), 'is_subscription' => false, 'subscription_state' => false,
            'recurring_monthly' => '0', 'plan_id' => false, 'next_invoice_date' => false, 'start_date' => false, 'end_date' => false,
        ]);

        foreach ($told['lines'] as $at => [$product, $quantity, $price]) {
            $worth = self::times($quantity, $price);
            $this->put('sale.order.line', [
                'id' => $this->next++, 'order_id' => $order, 'company_id' => $this->company, 'product_id' => $this->known['product.'.$product], 'name' => $this->known['product.'.$product][1],
                'product_uom_qty' => $quantity, 'product_uom_id' => [1, 'Units'], 'qty_delivered' => $quantity, 'qty_invoiced' => $quantity, 'price_unit' => $price, 'discount' => '0', 'price_subtotal' => $worth,
                'price_total' => $worth, 'price_tax' => '0', 'currency_id' => $this->currency, 'sequence' => 10 + $at, 'display_type' => false, 'is_downpayment' => false, 'tax_id' => [], 'purchase_price' => $this->cost[$product],
            ]);
        }

        return $order;
    }

    /** @param  array<string, mixed>  $told */
    private function takenBack(CarbonImmutable $on, array $told): void
    {
        $this->document('out_refund', $on, $told['from'], $told['lines'], $on, null, $this->invoices[$told['for']] ?? null);

        foreach ($told['lines'] as [$product, $quantity]) {
            $this->moved($on, $product, $quantity, 'customers', 'shelf', $told['from']);
        }
    }

    /** @param  array<string, mixed>  $told */
    private function purchase(CarbonImmutable $on, array $told): void
    {
        $order = [$this->next, 'P'.$this->next++];
        $total = self::worth($told['lines']);
        $planned = CarbonImmutable::parse($told['planned']);
        $here = isset($told['received']) ? CarbonImmutable::parse($told['received']) : null;
        $this->put('purchase.order', [
            'id' => $order[0], 'name' => $order[1], 'company_id' => $this->company, 'partner_id' => $this->known['partner.'.$told['from']], 'date_order' => self::at($on), 'date_approve' => self::at($on),
            'date_planned' => self::at($planned), 'effective_date' => $here === null ? false : self::at($here), 'state' => 'purchase', 'invoice_status' => 'invoiced', 'receipt_status' => $here === null ? 'pending' : 'full', 'currency_id' => $this->currency,
            'amount_untaxed' => $total, 'amount_tax' => '0', 'amount_total' => $total, 'user_id' => false, 'partner_ref' => false, 'create_date' => self::at($on),
        ]);

        foreach ($told['lines'] as [$product, $quantity, $price]) {
            $worth = self::times($quantity, $price);
            $this->put('purchase.order.line', [
                'id' => $this->next++, 'order_id' => $order, 'company_id' => $this->company, 'product_id' => $this->known['product.'.$product], 'name' => $this->known['product.'.$product][1], 'product_qty' => $quantity,
                'product_uom_id' => [1, 'Units'], 'qty_received' => $here === null ? '0' : $quantity, 'qty_invoiced' => $quantity, 'price_unit' => $price, 'discount' => '0', 'price_subtotal' => $worth, 'price_total' => $worth,
                'price_tax' => '0', 'currency_id' => $this->currency, 'taxes_id' => [], 'date_planned' => self::at($planned),
            ]);
            $here === null || $this->moved($here, $product, $quantity, 'suppliers', 'shelf', $told['from'], null, $order, $planned);
        }

        // Odoo opens the receipt with the order. Goods that never came leave it open, and nothing moves.
        $here === null && $this->put('stock.picking', [
            'id' => $this->next, 'name' => 'PICK/'.$this->next++, 'company_id' => $this->company, 'partner_id' => $this->known['partner.'.$told['from']], 'picking_type_code' => 'incoming', 'state' => 'assigned',
            'scheduled_date' => self::at($planned), 'date_done' => false, 'origin' => $order[1], 'sale_id' => false, 'purchase_id' => $order,
        ]);

        $this->document('in_invoice', $here ?? $on, $told['from'], $told['lines'], ($here ?? $on)->addDays((int) ($told['due'] ?? 60)), $order[1]);
    }

    /** @param  array{who: string, product: string, month: string}  $told */
    private function subscription(CarbonImmutable $on, array $told): void
    {
        $this->order($on, ['to' => $told['who'], 'lines' => [[$told['product'], '1', $told['month']]]], [
            'is_subscription' => true, 'subscription_state' => '3_progress', 'recurring_monthly' => $told['month'], 'plan_id' => [1, 'Monthly'], 'invoice_status' => 'no',
            'start_date' => $on->toDateString(), 'next_invoice_date' => CarbonImmutable::now()->addMonth()->toDateString(),
        ]);
    }

    /**
     * An invoice, a credit note or a bill, with the entry behind it. What was sold leaves the stock at its cost.
     *
     * @param  list<array{0: string, 1: string, 2: string}>  $lines
     * @param  array{move: int, line: int, left: BigDecimal}|null  $against
     * @return array{move: int, line: int, left: BigDecimal}
     */
    private function document(string $type, CarbonImmutable $on, string $partner, array $lines, CarbonImmutable $due, ?string $origin, ?array $against = null): array
    {
        $total = self::worth($lines);
        [$sale, $refund] = [str_starts_with($type, 'out_'), str_ends_with($type, '_refund')];
        $signed = $sale === $refund ? (string) BigDecimal::of($total)->negated() : $total;
        $move = $this->move($type, $on, $sale ? 'sale' : 'purchase', $partner, $total, $signed, $due, $origin, $against['move'] ?? null);
        $owed = $this->line($move, $type, $on, $sale ? 'debtors' : 'creditors', $sale !== $refund ? $total : '0', $sale !== $refund ? '0' : $total, $partner, ['date_maturity' => $due->toDateString(), 'amount_residual' => $signed, 'amount_residual_currency' => $signed]);

        foreach ($lines as [$product, $quantity, $price]) {
            $worth = self::times($quantity, $price);
            $what = ['product_id' => $this->known['product.'.$product], 'name' => $this->known['product.'.$product][1], 'quantity' => $quantity, 'price_unit' => $price, 'price_subtotal' => $worth, 'price_total' => $worth, 'display_type' => 'product'];
            $this->line($move, $type, $on, $sale ? 'sales' : 'stock', $sale !== $refund ? '0' : $worth, $sale !== $refund ? $worth : '0', $partner, $what);

            if ($sale) {
                $cost = self::times($quantity, $this->cost[$product]);
                $aside = ['product_id' => $this->known['product.'.$product], 'display_type' => 'cogs'];
                $this->line($move, $type, $on, 'cost', $refund ? '0' : $cost, $refund ? $cost : '0', $partner, $aside);
                $this->line($move, $type, $on, 'stock', $refund ? $cost : '0', $refund ? '0' : $cost, $partner, $aside);
            }
        }

        return ['move' => $move[0], 'line' => $owed, 'left' => BigDecimal::of($total)];
    }

    /** @param  array{move: int, line: int, left: BigDecimal}  $invoice */
    private function payment(CarbonImmutable $on, string $partner, string $amount, array $invoice): void
    {
        $name = 'PAY/'.$this->next;
        $id = $this->next++;
        $move = $this->move('entry', $on, 'bank', $partner, $amount, $amount, null, null, null, $name);
        $this->line($move, 'entry', $on, 'bank', $amount, '0', $partner);
        $settled = $this->line($move, 'entry', $on, 'debtors', '0', $amount, $partner, ['display_type' => 'payment_term']);
        $this->put('account.payment', ['id' => $id, 'name' => $name, 'company_id' => $this->company, 'payment_type' => 'inbound', 'partner_type' => 'customer', 'partner_id' => $this->known['partner.'.$partner], 'date' => $on->toDateString(), 'amount' => $amount, 'currency_id' => $this->currency, 'state' => 'paid', 'journal_id' => $this->known['journal.bank'], 'move_id' => $move, 'paired_internal_transfer_payment_id' => false, 'is_reconciled' => true, 'memo' => false, 'ref' => false]);
        $this->put('account.partial.reconcile', ['id' => $this->next++, 'debit_move_id' => [$invoice['line'], 'Invoice'], 'credit_move_id' => [$settled, 'Payment'], 'amount' => $amount, 'debit_amount_currency' => $amount, 'credit_amount_currency' => $amount, 'credit_currency_id' => $this->currency, 'company_id' => $this->company, 'max_date' => $on->toDateString(), 'full_reconcile_id' => false]);
        $left = (string) $invoice['left']->minus($amount);

        foreach ($this->records['account.move'] as $at => $one) {
            $one['id'] === $invoice['move'] && $this->records['account.move'][$at] = ['amount_residual' => $left, 'amount_residual_signed' => $left, 'payment_state' => BigDecimal::of($left)->isZero() ? 'paid' : 'partial'] + $one;
        }

        foreach ($this->records['account.move.line'] as $at => $one) {
            $one['id'] === $invoice['line'] && $this->records['account.move.line'][$at] = ['amount_residual' => $left, 'amount_residual_currency' => $left, 'reconciled' => BigDecimal::of($left)->isZero()] + $one;
        }
    }

    /** @param  list<array{0: string, 1: string, 2: string}>  $legs */
    private function entry(CarbonImmutable $on, string $journal, array $legs): void
    {
        $move = $this->move('entry', $on, $journal, null, $legs[0][1], $legs[0][1], null, null);

        foreach ($legs as [$account, $debit, $credit]) {
            $this->line($move, 'entry', $on, $account, $debit, $credit, null);
        }
    }

    /** @return array{0: int, 1: string} */
    private function move(string $type, CarbonImmutable $on, string $journal, ?string $partner, string $total, string $signed, ?CarbonImmutable $due, ?string $origin, ?int $reversed = null, ?string $name = null): array
    {
        $move = [$this->next, $name ?? strtoupper(substr($type, 0, 3)).'/'.$this->next];
        $this->next++;
        $who = $partner === null ? false : $this->known['partner.'.$partner];
        $isADocument = $type !== 'entry';
        $this->put('account.move', [
            'id' => $move[0], 'name' => $move[1], 'company_id' => $this->company, 'move_type' => $type, 'state' => 'posted', 'payment_state' => $isADocument ? 'not_paid' : false, 'partner_id' => $who, 'commercial_partner_id' => $who,
            'invoice_date' => $isADocument ? $on->toDateString() : false, 'date' => $on->toDateString(), 'invoice_date_due' => $due?->toDateString() ?? false, 'currency_id' => $this->currency,
            'amount_untaxed' => $isADocument ? $total : '0', 'amount_tax' => '0', 'amount_total' => $total, 'amount_residual' => $isADocument ? $total : '0', 'amount_untaxed_signed' => $isADocument ? $signed : '0', 'amount_total_signed' => $signed,
            'amount_residual_signed' => $isADocument ? $signed : '0', 'journal_id' => $this->known['journal.'.$journal], 'fiscal_position_id' => false, 'invoice_origin' => $origin ?? false, 'ref' => false,
            'reversed_entry_id' => $reversed === null ? false : [$reversed, 'Invoice'], 'invoice_user_id' => false, 'create_date' => self::at($on),
        ]);

        return $move;
    }

    /**
     * @param  array{0: int, 1: string}  $move
     * @param  array<string, mixed>  $with
     */
    private function line(array $move, string $type, CarbonImmutable $on, string $account, string $debit, string $credit, ?string $partner, array $with = []): int
    {
        $balance = (string) BigDecimal::of($debit)->minus($credit);
        $kind = self::CHART[$account][2];
        $this->put('account.move.line', $with + [
            'id' => $this->next, 'move_id' => $move, 'move_name' => $move[1], 'move_type' => $type, 'parent_state' => 'posted', 'company_id' => $this->company, 'account_id' => $this->known['account.'.$account], 'account_type' => $kind,
            'journal_id' => array_find($this->records['account.move'], static fn (array $one): bool => $one['id'] === $move[0])['journal_id'], 'partner_id' => $partner === null ? false : $this->known['partner.'.$partner],
            'product_id' => false, 'date' => $on->toDateString(), 'date_maturity' => false, 'name' => self::CHART[$account][1], 'debit' => $debit, 'credit' => $credit, 'balance' => $balance, 'amount_currency' => $balance, 'currency_id' => $this->currency,
            'company_currency_id' => $this->currency, 'amount_residual' => '0', 'amount_residual_currency' => '0', 'full_reconcile_id' => false, 'matching_number' => false, 'reconciled' => false,
            'display_type' => in_array($kind, ['asset_receivable', 'liability_payable'], true) ? 'payment_term' : false, 'is_downpayment' => false, 'quantity' => '0', 'price_unit' => '0', 'discount' => '0', 'price_subtotal' => '0', 'price_total' => '0',
            'tax_ids' => [], 'tax_line_id' => false, 'tax_group_id' => false, 'tax_base_amount' => '0',
        ]);

        return $this->next++;
    }

    /**
     * @param  array{0: int, 1: string}|null  $sale
     * @param  array{0: int, 1: string}|null  $purchase
     */
    private function moved(CarbonImmutable $on, string $product, string $quantity, string $from, string $to, string $partner, ?array $sale = null, ?array $purchase = null, ?CarbonImmutable $planned = null): void
    {
        $picking = [$this->next, 'PICK/'.$this->next++];
        $this->put('stock.picking', ['id' => $picking[0], 'name' => $picking[1], 'company_id' => $this->company, 'partner_id' => $this->known['partner.'.$partner], 'picking_type_code' => $to === 'shelf' ? 'incoming' : 'outgoing', 'state' => 'done', 'scheduled_date' => self::at($planned ?? $on), 'date_done' => self::at($on), 'origin' => $sale[1] ?? $purchase[1] ?? false, 'sale_id' => $sale ?? false, 'purchase_id' => $purchase ?? false]);
        $this->put('stock.move', ['id' => $this->next++, 'reference' => $picking[1], 'product_id' => $this->known['product.'.$product], 'company_id' => $this->company, 'state' => 'done', 'date' => self::at($on), 'quantity' => $quantity, 'product_uom_qty' => $quantity, 'product_uom' => [1, 'Units'], 'location_id' => $this->known['place.'.$from], 'location_dest_id' => $this->known['place.'.$to], 'picking_id' => $picking, 'origin' => $sale[1] ?? $purchase[1] ?? false, 'partner_id' => $this->known['partner.'.$partner], 'origin_returned_move_id' => false]);
        $this->stock[$product] = ['product' => $product, 'on_hand' => ($this->stock[$product]['on_hand'] ?? BigDecimal::zero())->plus($to === 'shelf' ? $quantity : BigDecimal::of($quantity)->negated())];
    }

    private function whatIsLeftOnTheShelf(): void
    {
        foreach ($this->stock as $product => ['on_hand' => $left]) {
            $this->put('stock.quant', ['id' => $this->next++, 'product_id' => $this->known['product.'.$product], 'location_id' => $this->known['place.shelf'], 'warehouse_id' => $this->known['house'], 'company_id' => $this->company, 'lot_id' => false, 'quantity' => (string) $left, 'reserved_quantity' => '0', 'available_quantity' => (string) $left, 'inventory_date' => self::at(CarbonImmutable::now()), 'value' => (string) $left->multipliedBy($this->cost[$product]), 'currency_id' => $this->currency]);
        }
    }

    /** @param  array<string, mixed>  $record */
    private function put(string $model, array $record): void
    {
        $this->records[$model][] = $record + ['write_date' => self::at(CarbonImmutable::now()->subDay())];
    }

    /** @param  list<array{0: string, 1: string, 2: string}>  $lines */
    private static function worth(array $lines): string
    {
        return (string) array_reduce($lines, static fn (BigDecimal $sum, array $one): BigDecimal => $sum->plus(self::times($one[1], $one[2])), BigDecimal::of('0.000'));
    }

    private static function times(string $quantity, string $price): string
    {
        return (string) BigDecimal::of($quantity)->multipliedBy($price);
    }

    private static function at(CarbonImmutable $moment): string
    {
        return $moment->isStartOfDay() ? $moment->setTime(9, 0)->format('Y-m-d H:i:s') : $moment->format('Y-m-d H:i:s');
    }
}
