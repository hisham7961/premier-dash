<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills\Library;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\Skills\Ways\AsksATool;
use App\Domain\Workforce\Skills\Ways\Fields;
use App\Domain\Workforce\Skills\Ways\ReadsFigures;
use App\Domain\Workforce\Skills\WhatIsThere;

/** Money of a company: what the books say, what the engines expect, and what an assumption would do. */
final class Finance extends Shelf
{
    private const STATEMENTS = ['financial_summary', 'profit_and_loss', 'balance_sheet', 'cash_flow_statement', 'trial_balance', 'budget_variance'];

    public static function skills(): array
    {
        $days = static fn (string $report): AsksATool => self::tool('run_report', AsksATool::BOOKS, ['report' => $report], overDays: true);

        return [
            self::skill('financial_analysis', 'read_figures', ['finance', 'strategy'], [Permissions::FINANCE_VIEW], [
                new ReadsFigures(['net_invoiced_sales', 'operating_expenses', 'operating_profit', 'net_profit', 'cash']),
            ], opens: [Permissions::FINANCE_VIEW_EXPENSES, Permissions::FINANCE_VIEW_PROFIT, Permissions::FINANCE_VIEW_BANK_BALANCES], needs: [WhatIsThere::BOOKS], instead: ['financial_reports', 'own_figures_check']),

            self::skill('own_figures_check', 'read_records', ['finance', 'audit'], [Permissions::DASHBOARD_VIEW], [
                self::tool('financial_audit', AsksATool::BOOKS, twice: true),
            ], opens: [Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::FINANCE_VIEW_EXPENSES, Permissions::FINANCE_VIEW_RECEIVABLES], needs: [WhatIsThere::BOOKS_IN_ODOO], instead: ['financial_analysis']),

            self::skill('financial_reports', 'read_figures', ['finance'], [Permissions::REPORTS_VIEW, Permissions::FINANCE_VIEW], [
                self::tool('run_report', AsksATool::BOOKS, takes: ['report' => Fields::oneOf(self::STATEMENTS)], requires: ['report'], overDays: true),
            ], opens: [Permissions::FINANCE_VIEW_PROFIT, Permissions::FINANCE_VIEW_EXPENSES, Permissions::FINANCE_VIEW_BANK_BALANCES], needs: [WhatIsThere::BOOKS_IN_ODOO], instead: ['financial_analysis']),

            self::skill('expense_analysis', 'read_figures', ['finance'], [Permissions::FINANCE_VIEW_EXPENSES], [
                new ReadsFigures(['operating_expenses', 'unclassified_expenses']), $days('expenses_by_category'), $days('expenses_over_time'),
            ], opens: [Permissions::REPORTS_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_PAYROLL_EXPENSES], needs: [WhatIsThere::BOOKS], instead: ['financial_analysis']),

            // Facts out of the books. What is owed is concluded by the tax rules of the legal center and by nobody else.
            self::skill('tax_facts', 'read_figures', ['finance', 'legal'], [Permissions::FINANCE_VIEW_TAX, Permissions::REPORTS_VIEW], [
                $days('tax_summary'), $days('tax_by_rate'),
            ], needs: [WhatIsThere::BOOKS_IN_ODOO], instead: ['tax_position'], review: 'qualified'),

            self::skill('cash_forecast', 'read_figures', ['finance'], [Permissions::FINANCE_VIEW], [
                self::tool('cash_flow_plan', AsksATool::BOOKS, takes: ['days' => Fields::number(7, 365), 'basis' => Fields::oneOf(['confirmed', 'expected']), 'scenario' => Fields::oneOf(['optimistic', 'base', 'conservative'])]),
            ], opens: [Permissions::FINANCE_VIEW_BANK_BALANCES, Permissions::FINANCE_VIEW_RECEIVABLES, Permissions::FINANCE_VIEW_PAYABLES, Permissions::FINANCE_VIEW_EXPENSES, Permissions::PURCHASES_VIEW, Permissions::SALES_VIEW, Permissions::SALES_VIEW_SUBSCRIPTIONS, Permissions::DASHBOARD_VIEW_FORECASTS], needs: [WhatIsThere::BOOKS_IN_ODOO], instead: ['financial_analysis', 'receivables_review']),

            self::skill('profitability', 'read_figures', ['finance', 'commercial', 'products'], [Permissions::FINANCE_VIEW_PROFIT], [
                new ReadsFigures(['gross_profit', 'margin_percent', 'operating_profit', 'net_profit']), $days('sales_by_product'), $days('sales_by_category'),
            ], opens: [Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_EXPENSES, Permissions::REPORTS_VIEW, Permissions::SALES_VIEW], needs: [WhatIsThere::BOOKS], instead: ['financial_analysis', 'product_analysis']),

            self::skill('receivables_review', 'read_figures', ['finance', 'commercial'], [Permissions::FINANCE_VIEW_RECEIVABLES], [
                new ReadsFigures(['receivables']), $days('receivables_ageing'),
            ], opens: [Permissions::FINANCE_VIEW, Permissions::REPORTS_VIEW, Permissions::SALES_VIEW_CUSTOMERS], needs: [WhatIsThere::BOOKS], instead: ['cash_forecast']),

            self::skill('what_if', 'simulate', ['finance', 'strategy', 'commercial'], [Permissions::FINANCE_VIEW_SIMULATIONS], [
                self::tool('simulate_scenario', AsksATool::BOOKS, takes: ['assumptions' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 8, 'items' => [
                    'type' => 'object', 'properties' => ['lever' => Fields::words(40), 'change_percent' => ['type' => 'string', 'pattern' => '^-?\d{1,4}(\.\d{1,4})?$']], 'required' => ['lever', 'change_percent'],
                ]]], requires: ['assumptions'], overDays: true),
            ], opens: [Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_PROFIT, Permissions::FINANCE_VIEW_EXPENSES, Permissions::SALES_VIEW], needs: [WhatIsThere::BOOKS_IN_ODOO], instead: ['financial_analysis', 'plan_draft']),
        ];
    }
}
