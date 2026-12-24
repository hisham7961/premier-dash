<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * What the Odoo of one invented shop holds about one sale, from the order to the entry in its books.
 *
 * Amoxicillin is kept in units and sold by the unit and by the dozen. All of it is of June 2026, in dinars:
 *
 *   the order          10 units at 5, once more 10 units at 5, 2 dozens at 54:   44 units, 208.000
 *   its invoice        the same three lines and a down payment of 30.000:        44 units, 238.000
 *   a credit note      4 units at 5:                                               4 units,  20.000
 *   sent back           6 units, for which no credit note was written
 *
 * So 40 units and 218.000 were invoiced on balance. A unit cost 2.000: 80.000 for the 40. Odoo books that cost
 * on the invoice itself, as two more lines for each line of goods, with its product and its quantity.
 *
 * With months before June, each of them holds the same sale once more, under numbers of its own.
 */
final class InventedShop
{
    public const SHOP = [1, 'First Company'];

    public const CUSTOMER = [700, 'Al Noor Pharmacy'];

    public const GOODS = [601, 'Amoxicillin 500mg'];

    public const DOWN_PAYMENT = [602, 'Down payment'];

    public const UNITS = [13, 'Units'];

    public const DOZENS = [14, 'Dozens'];

    /** The second of two lines that say the same, and are two sales all the same. */
    public const THE_REPEATED_LINE = 8012;

    private const DINAR = [1, 'KWD'];

    private const INVOICE = [801, 'INV/2026/0801'];

    private const CREDIT_NOTE = [802, 'RINV/2026/0802'];

    private const INCOME = [41, 'Sales'];

    private const COST = [51, 'Cost of goods sold'];

    private const STOCK = [11, 'Goods sent out'];

    private const RECEIVABLE = [12, 'Customers'];

    /** What one sale brings with it, and what of a record names another of the same sale. */
    private const OF_A_SALE = ['sale.order', 'sale.order.line', 'account.move', 'account.move.line', 'stock.move'];

    private const NAMES_ANOTHER = ['order_id', 'move_id', 'reversed_entry_id', 'origin_returned_move_id'];

    /**
     * @param  int  $monthsBefore  how many months before June hold the same sale, five at the most
     * @return array<string, list<array<string, mixed>>>
     */
    public static function tables(string $release = '19.0', int $monthsBefore = 0): array
    {
        $tables = self::june($release);

        foreach (self::OF_A_SALE as $model) {
            $june = $tables[$model];

            for ($before = 1; $before <= $monthsBefore; $before++) {
                array_push($tables[$model], ...array_map(static fn (array $record): array => self::earlier($record, $before), $june));
            }
        }

        return $tables;
    }

    /**
     * The same numbers in another account: another shop, its own words and, where it is said, no credit note.
     *
     * @param  array<string, string>  $words  what is called otherwise there
     * @return array<string, list<array<string, mixed>>>
     */
    public static function another(string $release, array $words, bool $credited = true): array
    {
        $tables = json_decode(strtr((string) json_encode(self::june($release), JSON_PRESERVE_ZERO_FRACTION), $words), true);

        if (! $credited) {
            $tables['account.move'] = array_values(array_filter($tables['account.move'], static fn (array $entry): bool => $entry['id'] !== self::CREDIT_NOTE[0]));
            $tables['account.move.line'] = array_values(array_filter($tables['account.move.line'], static fn (array $line): bool => $line['move_id'][0] !== self::CREDIT_NOTE[0]));
        }

        return $tables;
    }

    /**
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>
     */
    private static function earlier(array $record, int $months): array
    {
        $record['id'] += $months * 10_000;

        foreach ($record as $field => $value) {
            $record[$field] = match (true) {
                is_string($value) => preg_replace('/^2026-06/', '2026-0'.(6 - $months), $value),
                is_array($value) && in_array($field, self::NAMES_ANOTHER, true) => [$value[0] + $months * 10_000, $value[1].'/'.$months],
                default => $value,
            };
        }

        return $record;
    }

    /** @return array<string, list<array<string, mixed>>> */
    private static function june(string $release): array
    {
        return [
            'res.company' => [['id' => 1, 'name' => 'First Company', 'currency_id' => self::DINAR, 'country_id' => [118, 'Kuwait'], ...self::written('2026-06-01')]],
            'res.currency' => [['id' => 1, 'name' => 'KWD', 'symbol' => 'KWD', 'full_name' => 'Dinar', 'decimal_places' => 3, 'rounding' => 0.001, 'active' => true, 'position' => 'after', ...self::written('2026-06-01')]],
            'res.partner' => [[
                'id' => self::CUSTOMER[0], 'name' => self::CUSTOMER[1], 'display_name' => self::CUSTOMER[1], 'is_company' => true, 'active' => true,
                'company_id' => false, 'commercial_partner_id' => self::CUSTOMER, 'customer_rank' => 1, 'supplier_rank' => 0,
                'create_date' => '2026-06-01 08:00:00', ...self::written('2026-06-01'),
            ]],
            'uom.uom' => self::unitsOf($release),
            'product.product' => [self::product(self::GOODS, 'consu', true), self::product(self::DOWN_PAYMENT, 'service', false)],
            'account.account' => array_map(self::account(...), [
                [self::INCOME, '400000', 'income', 'income'], [self::COST, '500000', 'expense_direct_cost', 'expense'],
                [self::STOCK, '110000', 'asset_current', 'asset'], [self::RECEIVABLE, '120000', 'asset_receivable', 'asset'],
            ]),
            'account.journal' => [['id' => 1, 'name' => 'Customer invoices', 'code' => 'INV', 'type' => 'sale', 'company_id' => self::SHOP, 'active' => true, ...self::written('2026-06-01')]],
            'sale.order' => [[
                'id' => 501, 'name' => 'S00501', 'partner_id' => self::CUSTOMER, 'company_id' => self::SHOP, 'currency_id' => self::DINAR, 'state' => 'sale',
                'date_order' => '2026-06-10 09:00:00', 'create_date' => '2026-06-10 09:00:00', 'amount_untaxed' => 208.0, 'amount_tax' => 0.0, 'amount_total' => 208.0,
                'invoice_status' => 'invoiced', 'delivery_status' => 'full', ...self::written('2026-06-10'),
            ]],
            'sale.order.line' => [
                self::ordered(5011, self::GOODS, 10.0, self::UNITS, 5.0, $release), self::ordered(5012, self::GOODS, 10.0, self::UNITS, 5.0, $release),
                self::ordered(5013, self::GOODS, 2.0, self::DOZENS, 54.0, $release), self::ordered(5014, self::DOWN_PAYMENT, 0.0, self::UNITS, 30.0, $release, true),
            ],
            'account.move' => [
                self::document(self::INVOICE, 'out_invoice', '2026-06-12', 238.0),
                [...self::document(self::CREDIT_NOTE, 'out_refund', '2026-06-20', 20.0), 'reversed_entry_id' => self::INVOICE],
            ],
            'account.move.line' => self::lines($release),
            'stock.location' => [
                ['id' => 8, 'name' => 'Stock', 'complete_name' => 'WH/Stock', 'usage' => 'internal', 'company_id' => self::SHOP, 'warehouse_id' => [1, 'Main'], 'active' => true, ...self::written('2026-06-01')],
                ['id' => 5, 'name' => 'Customers', 'complete_name' => 'Partners/Customers', 'usage' => 'customer', 'company_id' => false, 'active' => true, ...self::written('2026-06-01')],
            ],
            'stock.warehouse' => [['id' => 1, 'name' => 'Main', 'code' => 'WH', 'company_id' => self::SHOP, 'lot_stock_id' => [8, 'WH/Stock'], 'active' => true, ...self::written('2026-06-01')]],
            'stock.move' => [self::moved(901, 'WH/OUT/901', '2026-06-11', 44.0, 8, 5), [...self::moved(902, 'WH/IN/902', '2026-06-25', 6.0, 5, 8), 'origin_returned_move_id' => [901, 'WH/OUT/901']]],
            'stock.quant' => [[
                'id' => 1, 'product_id' => self::GOODS, 'company_id' => self::SHOP, 'location_id' => [8, 'WH/Stock'], 'quantity' => 12.0, 'available_quantity' => 12.0,
                'reserved_quantity' => 0.0, 'value' => 24.0, ...self::written('2026-06-25'),
            ]],
        ];
    }

    /** @return array{write_date: string} */
    private static function written(string $day): array
    {
        return ['write_date' => $day.' 10:00:00'];
    }

    /** @return list<array<string, mixed>> Up to 18.0 in a category and by a factor, from 19.0 on by the unit it is made of. */
    private static function unitsOf(string $release): array
    {
        $since19 = version_compare($release, '19.0', '>=');

        return [
            ['id' => self::UNITS[0], 'name' => self::UNITS[1], 'active' => true, 'factor' => 1.0, ...self::written('2026-06-01'),
                ...($since19 ? ['relative_factor' => 1.0, 'relative_uom_id' => false, 'parent_path' => '13/'] : ['category_id' => [1, 'Unit'], 'factor_inv' => 1.0, 'uom_type' => 'reference'])],
            ['id' => self::DOZENS[0], 'name' => self::DOZENS[1], 'active' => true, 'factor' => $since19 ? 12.0 : 1 / 12, ...self::written('2026-06-01'),
                ...($since19 ? ['relative_factor' => 12.0, 'relative_uom_id' => self::UNITS, 'parent_path' => '13/14/'] : ['category_id' => [1, 'Unit'], 'factor_inv' => 12.0, 'uom_type' => 'bigger'])],
        ];
    }

    /**
     * @param  array{0: int, 1: string}  $what
     * @return array<string, mixed>
     */
    private static function product(array $what, string $kind, bool $kept): array
    {
        return [
            'id' => $what[0], 'name' => $what[1], 'default_code' => 'P-'.$what[0], 'barcode' => false, 'type' => $kind, 'is_storable' => $kept, 'active' => true,
            'company_id' => false, 'currency_id' => self::DINAR, 'uom_id' => self::UNITS, 'product_tmpl_id' => $what, 'categ_id' => false,
            'lst_price' => 5.0, 'list_price' => 5.0, 'standard_price' => $kept ? 2.0 : 0.0, ...self::written('2026-06-01'),
        ];
    }

    /**
     * @param  array{0: array{0: int, 1: string}, 1: string, 2: string, 3: string}  $account
     * @return array<string, mixed>
     */
    private static function account(array $account): array
    {
        [$is, $code, $kind, $group] = $account;

        return [
            'id' => $is[0], 'name' => $is[1], 'code' => $code, 'account_type' => $kind, 'internal_group' => $group, 'reconcile' => $kind === 'asset_receivable',
            'company_id' => self::SHOP, 'company_ids' => [1], 'active' => true, 'deprecated' => false, 'currency_id' => false, ...self::written('2026-06-01'),
        ];
    }

    /**
     * @param  array{0: int, 1: string}  $product
     * @param  array{0: int, 1: string}  $unit
     * @return array<string, mixed>
     */
    private static function ordered(int $id, array $product, float $quantity, array $unit, float $price, string $release, bool $downPayment = false): array
    {
        return [
            'id' => $id, 'order_id' => [501, 'S00501'], 'company_id' => self::SHOP, 'product_id' => $product, 'name' => $product[1], 'display_type' => false,
            'product_uom_qty' => $quantity, 'qty_delivered' => $quantity, 'qty_invoiced' => $downPayment ? 1.0 : $quantity, 'price_unit' => $price, 'discount' => 0.0,
            'price_subtotal' => $quantity * $price, 'price_tax' => 0.0, 'price_total' => $quantity * $price, 'purchase_price' => $unit === self::DOZENS ? 24.0 : 2.0,
            'currency_id' => self::DINAR, 'is_downpayment' => $downPayment, 'sequence' => 10,
            version_compare($release, '19.0', '>=') ? 'product_uom_id' : 'product_uom' => $unit, ...self::written('2026-06-10'),
        ];
    }

    /**
     * @param  array{0: int, 1: string}  $is
     * @return array<string, mixed>
     */
    private static function document(array $is, string $type, string $day, float $amount): array
    {
        $sign = $type === 'out_refund' ? -1 : 1;

        return [
            'id' => $is[0], 'name' => $is[1], 'move_type' => $type, 'state' => 'posted', 'company_id' => self::SHOP, 'journal_id' => [1, 'Customer invoices'],
            'partner_id' => self::CUSTOMER, 'commercial_partner_id' => self::CUSTOMER, 'currency_id' => self::DINAR, 'invoice_date' => $day, 'date' => $day,
            'invoice_date_due' => $day, 'amount_untaxed' => $amount, 'amount_tax' => 0.0, 'amount_total' => $amount, 'amount_residual' => $amount,
            'amount_untaxed_signed' => $sign * $amount, 'amount_total_signed' => $sign * $amount, 'amount_residual_signed' => $sign * $amount,
            'payment_state' => 'not_paid', 'invoice_origin' => 'S00501', 'reversed_entry_id' => false, 'create_date' => $day.' 09:00:00', ...self::written($day),
        ];
    }

    /** @return list<array<string, mixed>> every line of both entries, as the books hold them */
    private static function lines(string $release): array
    {
        $sale = static fn (int $id, array $entry, array $product, float $quantity, array $unit, float $price, bool $downPayment = false): array => self::line(
            $id, $entry, 'product', self::INCOME, ($entry === self::CREDIT_NOTE ? 1 : -1) * $quantity * $price, $release,
            ['product_id' => $product, 'name' => $product[1], 'quantity' => $quantity, 'product_uom_id' => $unit, 'price_unit' => $price,
                'price_subtotal' => $quantity * $price, 'price_total' => $quantity * $price, 'is_downpayment' => $downPayment],
        );
        // The two halves say the same quantity and cancel each other out in money.
        $cost = static function (int $id, array $entry, float $quantity, array $unit, float $each) use ($release): array {
            $sign = $entry === self::CREDIT_NOTE ? -1 : 1;
            $half = static fn (int $line, array $account, int $side): array => self::line($line, $entry, 'cogs', $account, $side * $quantity * $each, $release, [
                'product_id' => self::GOODS, 'name' => self::GOODS[1], 'quantity' => $quantity, 'product_uom_id' => $unit, 'price_unit' => -$side * $each,
                'price_subtotal' => -$side * $quantity * $each, 'price_total' => -$side * $quantity * $each,
            ]);

            return [$half($id, self::COST, $sign), $half($id + 1, self::STOCK, -$sign)];
        };

        return [
            $sale(8011, self::INVOICE, self::GOODS, 10.0, self::UNITS, 5.0),
            $sale(self::THE_REPEATED_LINE, self::INVOICE, self::GOODS, 10.0, self::UNITS, 5.0),
            $sale(8013, self::INVOICE, self::GOODS, 2.0, self::DOZENS, 54.0),
            $sale(8014, self::INVOICE, self::DOWN_PAYMENT, 1.0, self::UNITS, 30.0, true),
            self::line(8015, self::INVOICE, 'line_section', false, 0.0, $release, ['name' => 'Medicines', 'quantity' => 0.0]),
            self::line(8016, self::INVOICE, 'line_note', false, 0.0, $release, ['name' => 'To be kept below 25 degrees', 'quantity' => 0.0]),
            self::line(8017, self::INVOICE, 'payment_term', self::RECEIVABLE, 238.0, $release, ['name' => 'INV/2026/0801', 'quantity' => 1.0]),
            ...$cost(8021, self::INVOICE, 10.0, self::UNITS, 2.0),
            ...$cost(8023, self::INVOICE, 10.0, self::UNITS, 2.0),
            ...$cost(8025, self::INVOICE, 2.0, self::DOZENS, 24.0),
            $sale(8031, self::CREDIT_NOTE, self::GOODS, 4.0, self::UNITS, 5.0),
            self::line(8032, self::CREDIT_NOTE, 'payment_term', self::RECEIVABLE, -20.0, $release, ['name' => 'RINV/2026/0802', 'quantity' => 1.0]),
            ...$cost(8033, self::CREDIT_NOTE, 4.0, self::UNITS, 2.0),
        ];
    }

    /**
     * @param  array{0: int, 1: string}  $entry
     * @param  array{0: int, 1: string}|false  $account
     * @param  array<string, mixed>  $more
     * @return array<string, mixed>
     */
    private static function line(int $id, array $entry, string $kind, array|false $account, float $balance, string $release, array $more): array
    {
        $refund = $entry === self::CREDIT_NOTE;
        $day = $refund ? '2026-06-20' : '2026-06-12';
        // Up to 15.0 the kind is not said for a product, and another field marks what is no line of the document.
        $said = version_compare($release, '16.0', '>=')
            ? ['display_type' => $kind]
            : ['display_type' => str_starts_with($kind, 'line_') ? $kind : false, 'exclude_from_invoice_tab' => in_array($kind, ['cogs', 'payment_term'], true)];

        return [
            'id' => $id, 'move_id' => $entry, 'move_id.move_type' => $refund ? 'out_refund' : 'out_invoice', 'move_id.state' => 'posted', 'move_name' => $entry[1],
            'move_type' => $refund ? 'out_refund' : 'out_invoice', 'parent_state' => 'posted', 'company_id' => self::SHOP, 'journal_id' => [1, 'Customer invoices'],
            'account_id' => $account, 'partner_id' => self::CUSTOMER, 'product_id' => false, 'currency_id' => self::DINAR, 'date' => $day,
            'debit' => max($balance, 0.0), 'credit' => max(-$balance, 0.0), 'balance' => $balance, 'amount_currency' => $balance,
            'amount_residual' => $kind === 'payment_term' ? $balance : 0.0, 'reconciled' => false, 'discount' => 0.0, 'tax_ids' => [], 'tax_line_id' => false,
            'price_unit' => 0.0, 'price_subtotal' => 0.0, 'price_total' => 0.0, ...$said, ...$more, ...self::written($day),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function moved(int $id, string $reference, string $day, float $quantity, int $from, int $to): array
    {
        return [
            'id' => $id, 'reference' => $reference, 'product_id' => self::GOODS, 'company_id' => self::SHOP, 'state' => 'done', 'date' => $day.' 09:00:00',
            'product_uom_qty' => $quantity, 'quantity' => $quantity, 'quantity_done' => $quantity, 'product_uom' => self::UNITS, 'uom_id' => self::UNITS,
            'location_id' => [$from, 'from'], 'location_dest_id' => [$to, 'to'], 'partner_id' => self::CUSTOMER, 'origin' => 'S00501', 'picking_id' => false, ...self::written($day),
        ];
    }
}
