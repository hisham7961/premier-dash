<?php

declare(strict_types=1);

namespace App\Domain\Sync;

use App\Domain\Odoo\ModelRegistry;
use App\Domain\Sync\Mappers\AccountingEntryLineMapper;
use App\Domain\Sync\Mappers\AccountingEntryMapper;
use App\Domain\Sync\Mappers\AccountMapper;
use App\Domain\Sync\Mappers\BankStatementLineMapper;
use App\Domain\Sync\Mappers\BankStatementMapper;
use App\Domain\Sync\Mappers\CompanyMapper;
use App\Domain\Sync\Mappers\CurrencyMapper;
use App\Domain\Sync\Mappers\CurrencyRateMapper;
use App\Domain\Sync\Mappers\DocumentPaperMapper;
use App\Domain\Sync\Mappers\FiscalPositionMapper;
use App\Domain\Sync\Mappers\InvoiceLineMapper;
use App\Domain\Sync\Mappers\InvoiceMapper;
use App\Domain\Sync\Mappers\InvoiceTaxMapper;
use App\Domain\Sync\Mappers\JournalMapper;
use App\Domain\Sync\Mappers\LocationMapper;
use App\Domain\Sync\Mappers\LotMapper;
use App\Domain\Sync\Mappers\Mapper;
use App\Domain\Sync\Mappers\PartnerMapper;
use App\Domain\Sync\Mappers\PaymentMapper;
use App\Domain\Sync\Mappers\PickingMapper;
use App\Domain\Sync\Mappers\ProductCategoryMapper;
use App\Domain\Sync\Mappers\ProductMapper;
use App\Domain\Sync\Mappers\PurchaseOrderLineMapper;
use App\Domain\Sync\Mappers\PurchaseOrderMapper;
use App\Domain\Sync\Mappers\QuantMapper;
use App\Domain\Sync\Mappers\ReconciliationMapper;
use App\Domain\Sync\Mappers\SalesOrderLineMapper;
use App\Domain\Sync\Mappers\SalesOrderMapper;
use App\Domain\Sync\Mappers\StockMoveMapper;
use App\Domain\Sync\Mappers\SubscriptionPlanMapper;
use App\Domain\Sync\Mappers\TaxGroupMapper;
use App\Domain\Sync\Mappers\TaxMapper;
use App\Domain\Sync\Mappers\UomMapper;
use App\Domain\Sync\Mappers\WarehouseMapper;
use App\Models\OdooCapability;

/**
 * Which mappers run, in which order, and with what extra domain.
 *
 * A "step" is one mapper pass over one Odoo model. Two models here are read twice by
 * different mappers writing different tables (account.move -> invoices + accounting_entries;
 * account.move.line -> the ledger, invoice_items and invoice_taxes). Each pass carries a
 * disjoint domain, so no Odoo record is ever written to the same table twice.
 */
final class MapperRegistry
{
    /**
     * @return list<array{key:string, model:string, mapper:class-string<Mapper>, domain:list<mixed>, tier:string}>
     */
    public static function steps(): array
    {
        return [
            ['key' => 'companies', 'model' => 'res.company', 'mapper' => CompanyMapper::class, 'domain' => [], 'tier' => 'core'],
            ['key' => 'currencies', 'model' => 'res.currency', 'mapper' => CurrencyMapper::class, 'domain' => [], 'tier' => 'core'],
            ['key' => 'currency_rates', 'model' => 'res.currency.rate', 'mapper' => CurrencyRateMapper::class, 'domain' => [], 'tier' => 'core'],
            ['key' => 'accounts', 'model' => 'account.account', 'mapper' => AccountMapper::class, 'domain' => [], 'tier' => 'core'],
            ['key' => 'journals', 'model' => 'account.journal', 'mapper' => JournalMapper::class, 'domain' => [], 'tier' => 'core'],

            // The tax configuration, before anything that references it. A group is read
            // first because a tax points at one.
            ['key' => 'tax_groups', 'model' => 'account.tax.group', 'mapper' => TaxGroupMapper::class, 'domain' => [], 'tier' => 'core'],
            ['key' => 'taxes', 'model' => 'account.tax', 'mapper' => TaxMapper::class, 'domain' => [], 'tier' => 'core'],
            ['key' => 'fiscal_positions', 'model' => 'account.fiscal.position', 'mapper' => FiscalPositionMapper::class, 'domain' => [], 'tier' => 'core'],

            ['key' => 'partners', 'model' => 'res.partner', 'mapper' => PartnerMapper::class, 'domain' => [], 'tier' => 'master'],
            // Units before anything that is counted in them: a quantity metric reads the
            // line's unit to decide whether the quantities it is adding are the same kind of
            // thing, and an unmirrored unit reads as "unknown", not as pieces.
            ['key' => 'units_of_measure', 'model' => 'uom.uom', 'mapper' => UomMapper::class, 'domain' => [], 'tier' => 'master'],
            ['key' => 'product_categories', 'model' => 'product.category', 'mapper' => ProductCategoryMapper::class, 'domain' => [], 'tier' => 'master'],
            ['key' => 'products', 'model' => 'product.product', 'mapper' => ProductMapper::class, 'domain' => [], 'tier' => 'master'],
            /*
             * The billing cycles behind Odoo 17-and-newer subscriptions, before the orders that
             * point at them (V3 §17).
             *
             * Absent on any database without Odoo's enterprise subscription module, which is most
             * of them. The step is then reported skipped with the model named — the same answer
             * `delivery_status` and the 19.0 unit scheme get, and the reason §17 asks for the
             * source to be discovered instead of assumed.
             */
            ['key' => 'subscription_plans', 'model' => 'sale.subscription.plan', 'mapper' => SubscriptionPlanMapper::class, 'domain' => [], 'tier' => 'master'],

            ['key' => 'warehouses', 'model' => 'stock.warehouse', 'mapper' => WarehouseMapper::class, 'domain' => [], 'tier' => 'inventory'],
            ['key' => 'locations', 'model' => 'stock.location', 'mapper' => LocationMapper::class, 'domain' => [], 'tier' => 'inventory'],
            ['key' => 'lots', 'model' => 'stock.lot', 'mapper' => LotMapper::class, 'domain' => [], 'tier' => 'inventory'],

            ['key' => 'sales_orders', 'model' => 'sale.order', 'mapper' => SalesOrderMapper::class, 'domain' => [], 'tier' => 'transaction'],
            ['key' => 'sales_order_lines', 'model' => 'sale.order.line', 'mapper' => SalesOrderLineMapper::class, 'domain' => [], 'tier' => 'transaction'],

            ['key' => 'purchase_orders', 'model' => 'purchase.order', 'mapper' => PurchaseOrderMapper::class, 'domain' => [], 'tier' => 'transaction'],
            ['key' => 'purchase_order_lines', 'model' => 'purchase.order.line', 'mapper' => PurchaseOrderLineMapper::class, 'domain' => [], 'tier' => 'transaction'],

            // account.move, split into the two disjoint halves.
            [
                'key' => 'invoices',
                'model' => 'account.move',
                'mapper' => InvoiceMapper::class,
                'domain' => [['move_type', 'in', ['out_invoice', 'out_refund', 'out_receipt', 'in_invoice', 'in_refund', 'in_receipt']]],
                'tier' => 'transaction',
            ],
            [
                'key' => 'accounting_entries',
                'model' => 'account.move',
                'mapper' => AccountingEntryMapper::class,
                'domain' => [['move_type', 'not in', ['out_invoice', 'out_refund', 'out_receipt', 'in_invoice', 'in_refund', 'in_receipt']]],
                'tier' => 'transaction',
            ],

            // The ledger must land before invoice_items, which reads the mirrored invoices.
            ['key' => 'ledger_lines', 'model' => 'account.move.line', 'mapper' => AccountingEntryLineMapper::class, 'domain' => [], 'tier' => 'transaction'],
            /*
             * Both of these read their domain from the mapper rather than restating it.
             *
             * Each mapper carries a `domain()` naming exactly the lines it can use — a product
             * line, or a tax line, **of a mirrored document** — and each step restated the first
             * half and dropped the second, so the two methods were dead and a full sync asked
             * Odoo for every product line and every tax line in the ledger (TAX-12). The mappers
             * skip what is not part of a mirrored document, so nothing wrong was ever stored;
             * what it cost was the read, on the largest table in the database, twice, in an
             * installation whose journal entries outnumber its invoices.
             */
            [
                'key' => 'invoice_items',
                'model' => 'account.move.line',
                'mapper' => InvoiceLineMapper::class,
                'domain' => InvoiceLineMapper::domain(),
                'tier' => 'transaction',
            ],
            // The third disjoint slice of account.move.line: the lines Odoo posted as a tax.
            [
                'key' => 'invoice_taxes',
                'model' => 'account.move.line',
                'mapper' => InvoiceTaxMapper::class,
                'domain' => InvoiceTaxMapper::domain(),
                'tier' => 'transaction',
            ],

            ['key' => 'payments', 'model' => 'account.payment', 'mapper' => PaymentMapper::class, 'domain' => [], 'tier' => 'transaction'],
            ['key' => 'reconciliations', 'model' => 'account.partial.reconcile', 'mapper' => ReconciliationMapper::class, 'domain' => [], 'tier' => 'transaction'],

            ['key' => 'shipments', 'model' => 'stock.picking', 'mapper' => PickingMapper::class, 'domain' => [], 'tier' => 'inventory'],
            ['key' => 'stock_moves', 'model' => 'stock.move', 'mapper' => StockMoveMapper::class, 'domain' => [], 'tier' => 'inventory'],
            ['key' => 'quants', 'model' => 'stock.quant', 'mapper' => QuantMapper::class, 'domain' => [], 'tier' => 'inventory'],

            /*
             * What an account may do without, after everything it may not. No figure waits for these,
             * so a long first reading of them holds nothing up but themselves.
             */
            ['key' => 'bank_statements', 'model' => 'account.bank.statement', 'mapper' => BankStatementMapper::class, 'domain' => [], 'tier' => 'transaction'],
            ['key' => 'bank_statement_lines', 'model' => 'account.bank.statement.line', 'mapper' => BankStatementLineMapper::class, 'domain' => [], 'tier' => 'transaction'],
            ['key' => 'document_papers', 'model' => 'ir.attachment', 'mapper' => DocumentPaperMapper::class, 'domain' => DocumentPaperMapper::domain(), 'tier' => 'transaction'],
        ];
    }

    /**
     * What a step asks of this account, whose release may tell some records apart by a field of its own.
     *
     * The reading and the comparison with Odoo both take it from here. Asked one way by the one and
     * another by the other, a dataset would be short for good.
     *
     * @param  array{key:string, domain:list<mixed>}  $step
     * @return list<mixed>
     */
    public static function domainFor(array $step, OdooCapability $capability): array
    {
        return $step['key'] === 'invoice_items' && $capability->hasField('exclude_from_invoice_tab')
            ? [...$step['domain'], ...InvoiceLineMapper::askedUpTo15()]
            : $step['domain'];
    }

    /**
     * @return array{key:string, model:string, mapper:class-string<Mapper>, domain:list<mixed>, tier:string}|null
     */
    public static function step(string $key): ?array
    {
        foreach (self::steps() as $step) {
            if ($step['key'] === $key) {
                return $step;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_column(self::steps(), 'key');
    }

    /**
     * The datasets an account is as healthy without. {@see ModelRegistry::mayBeLeftOut()}
     *
     * @return list<string>
     */
    public static function keysThatMayBeLeftOut(): array
    {
        return array_values(array_column(
            array_filter(self::steps(), static fn (array $s): bool => ModelRegistry::mayBeLeftOut($s['model'])),
            'key',
        ));
    }

    /**
     * Models whose rows change constantly and must be polled most often.
     *
     * @return list<string>
     */
    public static function keysForTier(string $tier): array
    {
        return array_values(array_column(
            array_filter(self::steps(), fn (array $s) => $s['tier'] === $tier),
            'key',
        ));
    }
}
