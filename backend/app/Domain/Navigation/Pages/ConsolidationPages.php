<?php

declare(strict_types=1);

namespace App\Domain\Navigation\Pages;

use App\Domain\Access\Permissions as P;
use App\Domain\Navigation\Page;

/** The accounts of a group, and what they are made of. {@see Page} says what stands in a row. */
final class ConsolidationPages
{
    /** What a figure of a group is made of, all of which its reader has to be allowed to see. */
    private const FIGURES = [
        P::FINANCE_VIEW, P::FINANCE_VIEW_EXPENSES, P::FINANCE_VIEW_PAYROLL_EXPENSES, P::FINANCE_VIEW_PROFIT,
        P::FINANCE_VIEW_RECEIVABLES, P::FINANCE_VIEW_PAYABLES, P::FINANCE_VIEW_BANK_BALANCES, P::FINANCE_VIEW_COST_OF_SALES,
        P::FINANCE_VIEW_TAX_JOURNALS, P::FINANCE_VIEW_STOCK_JOURNALS, P::FINANCE_VIEW_SENSITIVE_ACCOUNTS,
    ];

    /** @return list<Page> */
    public static function all(): array
    {
        return [
            new Page('consolidation', '/finance/consolidation', [P::FINANCE_VIEW_CONSOLIDATION], ['finance.consolidation.groups.index']),
            new Page('consolidation.group', '/finance/consolidation/:group', [P::FINANCE_VIEW_CONSOLIDATION], ['finance.consolidation.groups.show'], parts: ['figures' => self::FIGURES]),
            new Page('consolidation.reports', '/finance/consolidation/:group/reports', [P::FINANCE_VIEW_CONSOLIDATION], ['finance.consolidation.groups.reports.index'], parts: ['figures' => self::FIGURES]),
            new Page('consolidation.report', '/finance/consolidation/:group/reports/:report', [P::FINANCE_VIEW_CONSOLIDATION, ...self::FIGURES], ['finance.consolidation.groups.reports.show']),
            new Page('consolidation.line', '/finance/consolidation/:group/reports/:report/lines/:line', [P::FINANCE_VIEW_CONSOLIDATION, ...self::FIGURES], ['finance.consolidation.groups.reports.parts']),
            new Page('consolidation.part', '/finance/consolidation/:group/reports/:report/parts/:part', [P::FINANCE_VIEW_CONSOLIDATION, P::FINANCE_VIEW_JOURNAL_DETAILS, ...self::FIGURES], ['finance.consolidation.groups.reports.entries']),
            new Page('consolidation.matches', '/finance/consolidation/:group/matches', [P::FINANCE_VIEW_CONSOLIDATION, ...self::FIGURES], ['finance.consolidation.groups.matches.index']),
            new Page('consolidation.entries', '/finance/consolidation/:group/entries', [P::FINANCE_VIEW_CONSOLIDATION, ...self::FIGURES], ['finance.consolidation.groups.entries.index']),
            new Page('consolidation.entry', '/finance/consolidation/:group/entries/:paper', [P::FINANCE_VIEW_CONSOLIDATION], ['finance.consolidation.groups.show']),
            new Page('consolidation.structures', '/finance/consolidation/:group/structures', [P::FINANCE_VIEW_CONSOLIDATION], ['finance.consolidation.groups.structures.index']),
            new Page('consolidation.structure', '/finance/consolidation/:group/structures/:paper', [P::FINANCE_VIEW_CONSOLIDATION], ['finance.consolidation.groups.structures.show']),
            new Page('consolidation.policies', '/finance/consolidation/:group/policies', [P::FINANCE_VIEW_CONSOLIDATION], ['finance.consolidation.groups.policies.index']),
            new Page('consolidation.policy', '/finance/consolidation/:group/policies/:paper', [P::FINANCE_VIEW_CONSOLIDATION], ['finance.consolidation.groups.policies.show']),
            new Page('consolidation.charts', '/finance/consolidation/:group/charts', [P::FINANCE_VIEW_CONSOLIDATION], ['finance.consolidation.groups.charts.index']),
            new Page('consolidation.chart', '/finance/consolidation/:group/charts/:paper', [P::FINANCE_VIEW_CONSOLIDATION], ['finance.consolidation.groups.charts.show']),
        ];
    }
}
