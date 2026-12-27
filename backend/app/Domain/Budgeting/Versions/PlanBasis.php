<?php

declare(strict_types=1);

namespace App\Domain\Budgeting\Versions;

use App\Domain\Budgeting\BudgetMeasure;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\Told\ToldSources as Told;

/**
 * When a figure counts an amount: once it is ordered, billed, recognised in the books or paid. A budget has the one of
 * its figure, and only plans with the same one, and with tax alike, may be added.
 */
final class PlanBasis
{
    public const RECOGNISED = 'recognised';

    public const BILLED = 'billed';

    public const PAID = 'paid';

    public const ORDERED = 'ordered';

    public const ALL = [self::RECOGNISED, self::BILLED, self::PAID, self::ORDERED];

    private const OF = [
        FactSource::SALES_LINES => self::ORDERED, FactSource::SALES_ORDERS => self::ORDERED, FactSource::PURCHASE_LINES => self::ORDERED, FactSource::PURCHASE_ORDERS => self::ORDERED,
        Told::STORE_ORDERS => self::ORDERED, Told::STORE_LINES => self::ORDERED, Told::STORE_LEFT => self::ORDERED, Told::STORE_SOLD => self::ORDERED,
        FactSource::INVOICE_LINES => self::BILLED, FactSource::INVOICES => self::BILLED, Told::COST_LINES => self::BILLED, Told::PARCELS => self::BILLED,
        FactSource::INCOME_LINES => self::RECOGNISED, FactSource::OPERATING_EXPENSE_LINES => self::RECOGNISED, FactSource::RESULT_LINES => self::RECOGNISED, Told::AD_DAYS => self::RECOGNISED,
        FactSource::PAYMENTS => self::PAID, Told::CHARGES => self::PAID, Told::CHARGE_REFUNDS => self::PAID, Told::PAYOUTS => self::PAID, Told::MOVEMENTS => self::PAID,
    ];

    /** Figures nobody plans by: a part of another one, what still waits, or a tax, which V4 works out. */
    private const NOT_PLANNED = [
        'revenue_with_cost', 'invoiced_revenue_gross_of_returns', 'returned_value', 'unclassified_expenses', 'sales_tax', 'invoice_tax', 'store_tax', 'captured_with_fee', 'payments_not_settled', 'payments_only_held',
        'payouts_coming', 'payouts_held', 'received_from_payouts', 'store_article_sales_with_cost', 'store_sales_unpaid',
    ];

    /** Null for a figure that is no plan: a claim, a tax, something that still waits. */
    public static function of(string $measure): ?string
    {
        return ! BudgetMeasure::has($measure) || in_array($measure, self::NOT_PLANNED, true) ? null : self::OF[BudgetMeasure::definition($measure)->source] ?? null;
    }

    /** Whether tax is in the figure, and null where the books or the source do not say it. */
    public static function withTax(string $measure): ?bool
    {
        return match (BudgetMeasure::definition($measure)->taxBasis) {
            'net' => false,
            'gross' => true,
            default => null,
        };
    }

    /** @return list<string> */
    public static function measures(): array
    {
        return array_values(array_filter(BudgetMeasure::all(), static fn (string $one): bool => self::of($one) !== null));
    }
}
