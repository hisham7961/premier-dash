<?php

declare(strict_types=1);

namespace App\Domain\Analytics;

use App\Domain\Access\Permissions;

/**
 * How each figure is produced, in the owner's words.
 *
 * Served at GET /api/v1/kpis/definitions and shown behind the ⓘ on every card. The point is
 * that the owner can always see which records a number came from, which date it was measured
 * on, and when it refuses to be calculated — without reading the code or asking anyone.
 *
 * Kept in step with docs/KPI_DEFINITIONS.md, which carries the same text in long form.
 */
final class KpiDefinitions
{
    /**
     * @return array<string, array{
     *     name: string, name_ar: string, source: string, formula: string,
     *     date_basis: string, currency: string, unavailable_when: string,
     *     permission: string, caution: ?string
     * }>
     */
    public static function all(): array
    {
        return [
            'confirmed_orders' => [
                'name' => 'Confirmed sales orders',
                'name_ar' => 'طلبات البيع المؤكدة',
                'source' => 'Sales orders mirrored from Odoo (sale.order), in state Sale or Done.',
                'formula' => 'Sum of each order\'s untaxed amount, converted to your reporting currency at the rate for that order\'s date.',
                'date_basis' => 'Order date.',
                'currency' => 'Each order is converted from its own currency at the rate for its order date.',
                'unavailable_when' => 'No exchange rate is recorded for part of the period.',
                'permission' => Permissions::SALES_VIEW,
                'caution' => 'This is what customers have committed to buy, not revenue. It is never added to invoiced sales — an order and the invoice raised against it are the same money at two different stages.',
            ],

            'order_count' => [
                'name' => 'Order count',
                'name_ar' => 'عدد الطلبات',
                'source' => 'Sales orders in state Sale or Done.',
                'formula' => 'Count of orders.',
                'date_basis' => 'Order date.',
                'currency' => 'Not applicable.',
                'unavailable_when' => 'Never — a period with no orders returns zero, which is a true answer.',
                'permission' => Permissions::SALES_VIEW,
                'caution' => null,
            ],

            'average_order_value' => [
                'name' => 'Average order value',
                'name_ar' => 'متوسط قيمة الطلب',
                'source' => 'Confirmed sales orders.',
                'formula' => 'Confirmed order value divided by order count.',
                'date_basis' => 'Order date.',
                'currency' => 'Reporting currency.',
                'unavailable_when' => 'There were no orders. It is shown as not available rather than zero, because zero would read as "our average order is worth nothing".',
                'permission' => Permissions::SALES_VIEW,
                'caution' => null,
            ],

            'net_invoiced_sales' => [
                'name' => 'Net invoiced sales',
                'name_ar' => 'صافي المبيعات المفوترة',
                'source' => 'Posted customer invoices and credit notes (account.move).',
                'formula' => 'Customer invoices less credit notes, excluding tax. Credit notes already carry a negative sign in Odoo, so they subtract themselves.',
                'date_basis' => 'Invoice date (the document date), not the accounting date.',
                'currency' => 'Company-currency amounts converted at the rate for the invoice date.',
                'unavailable_when' => 'No exchange rate is recorded for part of the period.',
                'permission' => Permissions::FINANCE_VIEW,
                'caution' => 'Receipts (out_receipt) are excluded, because whether they are revenue depends on how each company configures them.',
            ],

            'ledger_revenue' => [
                'name' => 'Revenue in the ledger',
                'name_ar' => 'الإيراد في دفتر الأستاذ',
                'source' => 'Posted journal lines on income accounts (account.move.line).',
                'formula' => 'Credits less debits on income accounts.',
                'date_basis' => 'Accounting date.',
                'currency' => 'Company currency, converted at the rate for the accounting date.',
                'unavailable_when' => 'No exchange rate is recorded, or your chart of accounts does not mark any account as income.',
                'permission' => Permissions::FINANCE_VIEW,
                'caution' => 'This is the figure that ties to your trial balance. It can differ from net invoiced sales when revenue is posted by something other than a customer invoice, which is why both are shown.',
            ],

            'cost_of_sales' => [
                'name' => 'Cost of sales',
                'name_ar' => 'تكلفة المبيعات',
                'source' => 'Posted journal lines on cost-of-revenue accounts.',
                'formula' => 'Debits less credits on cost-of-revenue accounts.',
                'date_basis' => 'Accounting date.',
                'currency' => 'Company currency, converted at the rate for the accounting date.',
                'unavailable_when' => 'No cost-of-revenue entries were posted. The platform does not substitute an estimate for a recorded cost.',
                'permission' => Permissions::FINANCE_VIEW_PROFIT,
                'caution' => null,
            ],

            'gross_profit' => [
                'name' => 'Gross profit',
                'name_ar' => 'إجمالي الربح',
                'source' => 'Ledger revenue and cost of sales.',
                'formula' => 'Revenue in the ledger less cost of sales.',
                'date_basis' => 'Accounting date.',
                'currency' => 'Reporting currency.',
                'unavailable_when' => 'Either side is unavailable. Profit is never shown with cost treated as zero, because that would read as a 100% margin.',
                'permission' => Permissions::FINANCE_VIEW_PROFIT,
                'caution' => null,
            ],

            'gross_margin_percent' => [
                'name' => 'Gross margin',
                'name_ar' => 'هامش الربح الإجمالي',
                'source' => 'Gross profit and ledger revenue.',
                'formula' => 'Gross profit divided by revenue, as a percentage.',
                'date_basis' => 'Accounting date.',
                'currency' => 'Not applicable.',
                'unavailable_when' => 'There was no revenue in the period. Zero per cent would suggest you sold at cost.',
                'permission' => Permissions::FINANCE_VIEW_PROFIT,
                'caution' => null,
            ],

            'operating_expenses' => [
                'name' => 'Operating expenses',
                'name_ar' => 'المصروفات التشغيلية',
                'source' => 'Posted journal lines on expense accounts, excluding cost of revenue.',
                'formula' => 'Debits less credits on expense accounts.',
                'date_basis' => 'Accounting date.',
                'currency' => 'Company currency, converted at the rate for the accounting date.',
                'unavailable_when' => 'No exchange rate is recorded for part of the period.',
                'permission' => Permissions::FINANCE_VIEW_EXPENSES,
                'caution' => 'Cost of sales is deliberately excluded here, so that revenue less cost of sales less expenses is a clean chain with nothing subtracted twice.',
            ],

            'net_profit' => [
                'name' => 'Net profit',
                'name_ar' => 'صافي الربح',
                'source' => 'Gross profit and operating expenses.',
                'formula' => 'Gross profit less operating expenses.',
                'date_basis' => 'Accounting date.',
                'currency' => 'Reporting currency.',
                'unavailable_when' => 'Any contributing figure is unavailable.',
                'permission' => Permissions::FINANCE_VIEW_PROFIT,
                'caution' => 'A management figure from your ledger, not a statutory income statement. It does not include tax, depreciation policy or year-end adjustments unless those are already posted.',
            ],

            'collections' => [
                'name' => 'Cash collected',
                'name_ar' => 'المبالغ المحصلة',
                'source' => 'Posted journal lines on bank and cash accounts.',
                'formula' => 'Money received into bank and cash accounts.',
                'date_basis' => 'Accounting date.',
                'currency' => 'Company currency, converted at the rate for the accounting date.',
                'unavailable_when' => 'No exchange rate is recorded for part of the period.',
                'permission' => Permissions::FINANCE_VIEW,
                'caution' => 'Read from the ledger rather than from payment records, so a receipt entered straight into a bank journal is counted and an unposted payment is not. Internal transfers between your own accounts are not collections.',
            ],

            'receivables' => [
                'name' => 'Owed by customers',
                'name_ar' => 'المستحق على العملاء',
                'source' => 'Posted journal lines on receivable accounts.',
                'formula' => 'The balance of the receivable accounts up to the selected date. Payments post their own entries to the same accounts, so the balance is what is genuinely outstanding.',
                'date_basis' => 'Accounting date, up to and including the end of the selected period.',
                'currency' => 'Company currency, converted at the rate for each entry\'s date.',
                'unavailable_when' => 'No exchange rate is recorded.',
                'permission' => Permissions::FINANCE_VIEW_RECEIVABLES,
                'caution' => null,
            ],

            'receivables_ageing' => [
                'name' => 'Receivables ageing',
                'name_ar' => 'أعمار الذمم المدينة',
                'source' => 'Posted journal lines on receivable accounts.',
                'formula' => 'The same balance, split by how many days past the due date each entry is.',
                'date_basis' => 'Due date where one is recorded, otherwise the accounting date.',
                'currency' => 'Reporting currency.',
                'unavailable_when' => 'Any bucket cannot be converted — the total is withheld rather than understated.',
                'permission' => Permissions::FINANCE_VIEW_RECEIVABLES,
                'caution' => 'Each bucket is rounded to your currency\'s precision and the total is the sum of those rounded buckets, so the table adds up. That total can differ by a thousandth from the headline receivables figure, which is rounded once from full precision.',
            ],

            'payables' => [
                'name' => 'Owed to suppliers',
                'name_ar' => 'المستحق للموردين',
                'source' => 'Posted journal lines on payable accounts.',
                'formula' => 'The balance of the payable accounts up to the selected date.',
                'date_basis' => 'Accounting date, up to the end of the selected period.',
                'currency' => 'Company currency, converted at the rate for each entry\'s date.',
                'unavailable_when' => 'No exchange rate is recorded.',
                'permission' => Permissions::FINANCE_VIEW_PAYABLES,
                'caution' => null,
            ],

            'cash_position' => [
                'name' => 'Bank and cash balance',
                'name_ar' => 'رصيد البنوك والنقد',
                'source' => 'Posted journal lines on bank and cash accounts.',
                'formula' => 'The balance of those accounts up to the selected date.',
                'date_basis' => 'Accounting date.',
                'currency' => 'Company currency, converted at the rate for each entry\'s date.',
                'unavailable_when' => 'No exchange rate is recorded.',
                'permission' => Permissions::FINANCE_VIEW_BANK_BALANCES,
                'caution' => 'This is the balance recorded in Odoo, not a bank statement balance. The two differ whenever something is unreconciled.',
            ],

            'stock_value' => [
                'name' => 'Stock value',
                'name_ar' => 'قيمة المخزون',
                'source' => 'Stock quantities mirrored from Odoo, in internal storage locations only.',
                'formula' => 'The value Odoo records against each quantity on hand.',
                'date_basis' => 'Current position; converted at today\'s rate.',
                'currency' => 'Converted to your reporting currency.',
                'unavailable_when' => 'Odoo does not report a value — stock valuation needs stock accounting enabled and readable.',
                'permission' => Permissions::INVENTORY_VIEW_VALUATION,
                'caution' => 'Counts only internal storage locations. Stock sitting in a customer or supplier location has already moved and is not yours to count.',
            ],

            'estimated_stock_value' => [
                'name' => 'Estimated stock value',
                'name_ar' => 'القيمة التقديرية للمخزون',
                'source' => 'Quantities on hand and each product\'s current cost.',
                'formula' => 'Quantity multiplied by the product\'s cost as it stands today.',
                'date_basis' => 'Current position.',
                'currency' => 'Converted to your reporting currency.',
                'unavailable_when' => 'No product costs are recorded.',
                'permission' => Permissions::INVENTORY_VIEW_VALUATION,
                'caution' => 'Always marked as an estimate. It uses today\'s cost, not the cost each unit was actually bought at, so it is an indication rather than a valuation.',
            ],

            'new_vs_returning' => [
                'name' => 'New and returning customers',
                'name_ar' => 'العملاء الجدد والعائدون',
                'source' => 'Confirmed sales orders.',
                'formula' => 'A customer is new when their first-ever confirmed order falls inside the selected period.',
                'date_basis' => 'Order date.',
                'currency' => 'Not applicable.',
                'unavailable_when' => 'Never.',
                'permission' => Permissions::SALES_VIEW_CUSTOMERS,
                'caution' => 'Counted by parent company, so a hospital\'s several delivery addresses are one customer. "New" means first order ever, not merely absent from the previous period — otherwise a customer returning after a quiet year would be counted as new.',
            ],

            'target_progress' => [
                'name' => 'Target progress',
                'name_ar' => 'التقدم نحو الهدف',
                'source' => 'Targets you set in this platform, and the figure each target was set against.',
                'formula' => 'Achieved divided by target, as a percentage. Pace compares achieved against an even run-rate for the days elapsed.',
                'date_basis' => 'The target\'s own period.',
                'currency' => 'Targets are converted to your reporting currency at the rate for the period start.',
                'unavailable_when' => 'No target is set for the period.',
                'permission' => Permissions::TARGETS_VIEW,
                'caution' => 'Targets live only here and are never written to Odoo. Pace is a straight line across the period; real sales are seasonal, so treat it as "where an even month would put me", not a forecast.',
            ],

            'growth' => [
                'name' => 'Change against the previous period',
                'name_ar' => 'التغير مقارنة بالفترة السابقة',
                'source' => 'The same figure, computed again over the comparable earlier period.',
                'formula' => 'Current less previous, and that difference as a percentage of previous.',
                'date_basis' => 'The same basis as the figure being compared.',
                'currency' => 'Reporting currency.',
                'unavailable_when' => 'The previous period was zero. With nothing in either period it reads "no activity"; with activity only now it reads "New". It is never shown as an infinite or 100% increase.',
                'permission' => 'Follows the figure being compared.',
                'caution' => 'Calendar periods compare against the same stretch of the previous calendar period — "this month" on the 9th compares against the first 9 days of last month, not against an arbitrary nine-day window.',
            ],
        ];
    }

    /**
     * Only the definitions the caller is allowed to see, so the help text cannot hint at
     * figures their role hides.
     *
     * @param  list<string>  $permissionKeys
     * @return array<string, mixed>
     */
    public static function visibleTo(array $permissionKeys, bool $isOwner = false): array
    {
        return array_filter(
            self::all(),
            static fn (array $definition) => $isOwner
                || $definition['permission'] === 'Follows the figure being compared.'
                || in_array($definition['permission'], $permissionKeys, true),
        );
    }
}
