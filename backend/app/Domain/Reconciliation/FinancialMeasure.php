<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Models\Invoice;
use App\Models\SalesOrder;
use App\Models\User;
use Closure;

/**
 * The eight financial figures V3 §31 asks to be reconciled, each declared once.
 *
 * §31 names them: *sales totals; invoiced revenue; payments; receivables; payables; taxes;
 * inventory quantities; inventory value*. Each is declared here as a pair of equivalent questions —
 * one asked of Odoo with `read_group`, one asked of the mirror with `sum()` — so that the two can
 * never drift apart in the way they would if each were written twice at two call sites.
 *
 * ## What "like for like" costs, and why it is worth it
 *
 * §31 is explicit: *"Compare like-for-like document types, states, dates, currencies, and tax
 * bases."* Each of those is a decision this catalogue has to make and state:
 *
 * - **Document types and states.** A measure filters both sides to the same ones, and to the ones
 *   the owner's figure actually uses — sales totals cover confirmed and done orders, because that
 *   is what the revenue card counts. A reconciliation that agreed on every draft quotation would
 *   be arithmetic about numbers nobody reads.
 * - **Dates.** The date each side is bounded by is the same business date, read in the same place:
 *   the order date, the invoice date, the payment date. Not the write date, which moves when
 *   somebody edits a note.
 * - **Currencies.** A flow measure is grouped by the document's own currency on both sides and
 *   compared within each currency, because summing across currencies would make a difference of
 *   one dinar and one dollar look like two of something. A balance measure is read in the company's
 *   own currency, which Odoo already holds as a single figure per company.
 * - **Tax bases.** Sales and invoiced revenue reconcile the *untaxed* total and tax reconciles the
 *   tax, separately, so a disagreement says which of the two moved. Comparing tax-inclusive totals
 *   would hide a tax error inside a revenue figure.
 * - **Signs.** Where a measure covers a population that contains both a document and its reversal —
 *   customer invoices and their credit notes — it reconciles Odoo's *signed* company-currency
 *   column, because that is the column every metric it declares aggregates. Reconciling the
 *   unsigned magnitude instead compares 1,000 + 400 on both sides and agrees, while the figure the
 *   owner is shown is 1,000 - 400; worse, it agrees with a mirror in which an invoice has been
 *   inverted, which is precisely the fault a reconciliation exists to catch. A signed column is
 *   denominated in the company's currency, so such a measure is not grouped by document currency.
 *
 *   §31's eight measures are unchanged by this: the measure still asks Odoo and the mirror the same
 *   question about the same documents, over the same dates, on the same tax basis.
 *
 * ## The one thing it deliberately cannot do
 *
 * There is no measure here whose two sides are allowed to be computed differently — no "Odoo's
 * number adjusted for X". §31 forbids modifying Odoo to make reconciliation pass, and the same
 * principle applies in the other direction: a comparison that massages either side is not a
 * comparison. Where the mirror cannot ask the equivalent question, the measure reports that it
 * could not be verified, which is what the `unverifiable` status is for.
 */
final class FinancialMeasure
{
    public const SALES_TOTAL = 'sales_total';

    public const INVOICED_REVENUE = 'invoiced_revenue';

    public const TAXES = 'taxes';

    public const PAYMENTS = 'payments';

    public const RECEIVABLES = 'receivables';

    public const PAYABLES = 'payables';

    public const INVENTORY_QUANTITY = 'inventory_quantity';

    public const INVENTORY_VALUE = 'inventory_value';

    /** In the order §31 lists them. */
    public const ALL = [
        self::SALES_TOTAL,
        self::INVOICED_REVENUE,
        self::PAYMENTS,
        self::RECEIVABLES,
        self::PAYABLES,
        self::TAXES,
        self::INVENTORY_QUANTITY,
        self::INVENTORY_VALUE,
    ];

    /** What the figure itself costs wherever else it is shown. */
    private const OPENED_BY = [
        self::SALES_TOTAL => Permissions::SALES_VIEW,
        self::INVOICED_REVENUE => Permissions::FINANCE_VIEW,
        self::PAYMENTS => Permissions::FINANCE_VIEW,
        self::RECEIVABLES => Permissions::FINANCE_VIEW_RECEIVABLES,
        self::PAYABLES => Permissions::FINANCE_VIEW_PAYABLES,
        self::TAXES => Permissions::FINANCE_VIEW_TAX,
        self::INVENTORY_QUANTITY => Permissions::INVENTORY_VIEW,
        self::INVENTORY_VALUE => Permissions::INVENTORY_VIEW_VALUATION,
    ];

    /**
     * What it takes to see the two amounts of a comparison and what lies between them: the permission for
     * such amounts, and the one for the figure. In a file the permission to take them away as well.
     *
     * Whether the two agree is no amount, and is for whoever watches over the reading.
     *
     * @return non-empty-list<string>
     */
    public static function permissionsFor(string $measure, bool $inAFile = false): array
    {
        return array_values(array_unique([
            Permissions::FINANCE_VIEW_RECONCILIATIONS,
            // A figure added later is closed to everybody but an owner until it is said what it costs.
            ...Permissions::figuresNeed(self::OPENED_BY[$measure] ?? Permissions::FINANCE_VIEW_SENSITIVE_ACCOUNTS, $inAFile),
            ...($inAFile ? [Permissions::FINANCE_EXPORT_SENSITIVE_JOURNALS] : []),
        ]));
    }

    /**
     * The first permission this reader lacks for the amounts of each measure in one company, or null.
     * Kept for the length of one answer.
     *
     * @return Closure(string, int): ?string
     */
    public static function lacks(User $reader, bool $inAFile = false): Closure
    {
        $found = [];

        return static function (string $measure, int $companyId) use ($reader, $inAFile, &$found): ?string {
            $key = $measure.'|'.$companyId;

            if (! array_key_exists($key, $found)) {
                $found[$key] = array_find(
                    self::permissionsFor($measure, $inAFile),
                    static fn (string $permission): bool => ! CompanyAuthority::holds($reader, $permission, $companyId),
                );
            }

            return $found[$key];
        };
    }

    /** How an Odoo up to 15.0 is asked for the same accounts: what one is for is a field of its own there. */
    private const UP_TO_15 = [
        'asset_receivable' => ['account_id.internal_type', '=', 'receivable'],
        'liability_payable' => ['account_id.internal_type', '=', 'payable'],
    ];

    /**
     * Every measure, fully declared.
     *
     * `kind` is `flow` for something that happens over a period and `balance` for something that
     * stands at a moment; a balance measure is read as at the end of the window and its period
     * start and end are that same day.
     *
     * @return array<string, array{
     *     key: string, label: string, label_ar: string, model: string, sum_field: string,
     *     source_domain: list<mixed>, source_date_field: ?string, group_by_currency: bool,
     *     kind: string, unit: string, local_table: string, local_column: string,
     *     local_date_column: ?string, metrics: list<string>,
     * }>
     */
    public static function all(): array
    {
        return [
            self::SALES_TOTAL => [
                'key' => self::SALES_TOTAL,
                'label' => 'Sales totals',
                'label_ar' => 'إجماليات المبيعات',
                'model' => 'sale.order',
                'sum_field' => 'amount_untaxed',
                'source_domain' => [['state', 'in', SalesOrder::ELIGIBLE_STATES]],
                'source_date_field' => 'date_order',
                'group_by_currency' => true,
                'kind' => 'flow',
                'unit' => 'money',
                'local_table' => 'sales_orders',
                'local_column' => 'amount_untaxed',
                'local_date_column' => 'date_order',
                'metrics' => ['revenue', 'average_order_value', 'order_count'],
            ],
            self::INVOICED_REVENUE => [
                'key' => self::INVOICED_REVENUE,
                'label' => 'Invoiced revenue',
                'label_ar' => 'الإيراد المفوتر',
                'model' => 'account.move',
                // Signed, and therefore in the company's own currency. See the note on signs
                // above the catalogue: every metric this measure declares reads
                // `amount_untaxed_signed`, so that is the column reconciled. The unsigned
                // `amount_untaxed` summed over a population that includes credit notes is a
                // magnitude nothing on a screen states, and it agrees with a mirror whose signs
                // are inverted.
                'sum_field' => 'amount_untaxed_signed',
                'source_domain' => [
                    ['move_type', 'in', Invoice::CUSTOMER_TYPES],
                    ['state', '=', 'posted'],
                ],
                'source_date_field' => 'invoice_date',
                // False because the signed columns are denominated in the company's currency on
                // both sides, not in each document's own. Grouping them by document currency
                // would label a company-currency figure with a currency it is not in.
                'group_by_currency' => false,
                'kind' => 'flow',
                'unit' => 'money',
                'local_table' => 'invoices',
                'local_column' => 'amount_untaxed_signed',
                'local_date_column' => 'invoice_date',
                'metrics' => ['invoiced_revenue', 'invoiced_total'],
            ],
            self::PAYMENTS => [
                'key' => self::PAYMENTS,
                'label' => 'Payments',
                'label_ar' => 'المدفوعات',
                'model' => 'account.payment',
                'sum_field' => 'amount',
                'source_domain' => [],
                'source_date_field' => 'date',
                'group_by_currency' => true,
                'kind' => 'flow',
                'unit' => 'money',
                'local_table' => 'payments',
                'local_column' => 'amount',
                'local_date_column' => 'date',
                'metrics' => ['collections', 'payment_count', 'average_payment'],
            ],
            self::RECEIVABLES => [
                'key' => self::RECEIVABLES,
                'label' => 'Receivables outstanding',
                'label_ar' => 'الذمم المدينة القائمة',
                'model' => 'account.move.line',
                'sum_field' => 'amount_residual',
                'source_domain' => [
                    // Traversed rather than read off the line: `account_type` is a related field
                    // and is not stored on every Odoo version, so it is not always searchable.
                    // The mirror holds the same fact as a column, and
                    // FinancialReconciler::localFilters() declares that pair next to this one.
                    ['account_id.account_type', '=', 'asset_receivable'],
                    ['parent_state', '=', 'posted'],
                ],
                'source_date_field' => 'date',
                'group_by_currency' => false,
                'kind' => 'balance',
                'unit' => 'money',
                'local_table' => 'accounting_entry_lines',
                'local_column' => 'amount_residual',
                'local_date_column' => 'date',
                'metrics' => ['outstanding_balance', 'collection_rate', 'settled_amount'],
            ],
            self::PAYABLES => [
                'key' => self::PAYABLES,
                'label' => 'Payables outstanding',
                'label_ar' => 'الذمم الدائنة القائمة',
                'model' => 'account.move.line',
                'sum_field' => 'amount_residual',
                'source_domain' => [
                    // Traversed rather than read off the line: `account_type` is a related field
                    // and is not stored on every Odoo version, so it is not always searchable.
                    // The mirror holds the same fact as a column, and
                    // FinancialReconciler::localFilters() declares that pair next to this one.
                    ['account_id.account_type', '=', 'liability_payable'],
                    ['parent_state', '=', 'posted'],
                ],
                'source_date_field' => 'date',
                'group_by_currency' => false,
                'kind' => 'balance',
                'unit' => 'money',
                'local_table' => 'accounting_entry_lines',
                'local_column' => 'amount_residual',
                'local_date_column' => 'date',
                'metrics' => ['purchase_total', 'purchase_cost'],
            ],
            self::TAXES => [
                'key' => self::TAXES,
                'label' => 'Tax charged',
                'label_ar' => 'الضريبة المحمَّلة',
                'model' => 'account.move',
                // Odoo computes all three signed totals in one pass, so `amount_tax_signed` is
                // exactly `amount_total_signed - amount_untaxed_signed`, which is how
                // MetricRegistry's `invoice_tax` reads it from the mirror. The mirror has no
                // column of its own for it, so the difference is summed instead — see
                // `local_column` below.
                'sum_field' => 'amount_tax_signed',
                'source_domain' => [
                    ['move_type', 'in', Invoice::CUSTOMER_TYPES],
                    ['state', '=', 'posted'],
                ],
                'source_date_field' => 'invoice_date',
                'group_by_currency' => false,
                'kind' => 'flow',
                'unit' => 'money',
                'local_table' => 'invoices',
                // An expression, not a bare column: FinancialReconciler::fromMirror() sums
                // `t.<local_column>`, and the mirror carries the signed tax only as the
                // difference of the two signed totals it does store. Both are company currency.
                'local_column' => 'amount_total_signed - t.amount_untaxed_signed',
                'local_date_column' => 'invoice_date',
                'metrics' => ['tax_collected', 'invoice_tax', 'taxable_base_collected'],
            ],
            self::INVENTORY_QUANTITY => [
                'key' => self::INVENTORY_QUANTITY,
                'label' => 'Inventory quantity on hand',
                'label_ar' => 'كمية المخزون المتاحة',
                'model' => 'stock.quant',
                'sum_field' => 'quantity',
                'source_domain' => [['location_id.usage', '=', 'internal']],
                'source_date_field' => null,
                'group_by_currency' => false,
                'kind' => 'balance',
                'unit' => 'quantity',
                'local_table' => 'inventory_balances',
                'local_column' => 'quantity',
                'local_date_column' => null,
                'metrics' => ['stock_quantity', 'available_quantity', 'reserved_quantity'],
            ],
            self::INVENTORY_VALUE => [
                'key' => self::INVENTORY_VALUE,
                'label' => 'Inventory value',
                'label_ar' => 'قيمة المخزون',
                'model' => 'stock.quant',
                'sum_field' => 'value',
                'source_domain' => [['location_id.usage', '=', 'internal']],
                'source_date_field' => null,
                'group_by_currency' => false,
                'kind' => 'balance',
                'unit' => 'money',
                'local_table' => 'inventory_balances',
                'local_column' => 'value',
                'local_date_column' => null,
                'metrics' => ['inventory_value', 'inventory_turnover'],
            ],
        ];
    }

    /**
     * The filter of a measure in the words of the Odoo it is asked of.
     *
     * @param  array{source_domain: list<mixed>}  $measure
     * @param  bool  $namesKinds  whether an account of this Odoo says its kind in the present words
     * @return list<mixed>
     */
    public static function domain(array $measure, bool $namesKinds): array
    {
        return $namesKinds ? $measure['source_domain'] : array_map(
            static fn (mixed $leaf): mixed => is_array($leaf) && $leaf[0] === 'account_id.account_type' ? self::UP_TO_15[$leaf[2]] : $leaf,
            $measure['source_domain'],
        );
    }

    /**
     * @return array{
     *     key: string, label: string, label_ar: string, model: string, sum_field: string,
     *     source_domain: list<mixed>, source_date_field: ?string, group_by_currency: bool,
     *     kind: string, unit: string, local_table: string, local_column: string,
     *     local_date_column: ?string, metrics: list<string>,
     * }|null
     */
    public static function get(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return self::ALL;
    }

    /** The Odoo models the financial half reads, for a capability check before a run. */
    public static function models(): array
    {
        return array_values(array_unique(array_column(self::all(), 'model')));
    }
}
