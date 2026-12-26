<?php

declare(strict_types=1);

/*
 * The offices of the workforce, who is in them and who comes to look.
 *
 * `trading` has lived for three weeks and everything happened in it at least once. `group` stands over it and the
 * second company, with enough people for three floors. `small` was opened yesterday. `planned` belongs to a company
 * that has no books. The other companies of the world have no office.
 */

use App\Domain\Access\Permissions as P;

require_once __DIR__.'/../WorkforceCenter.php';

return static function (LegalDemoWorld $world): void {
    $center = WorkforceCenter::in($world);

    $center->on(24, static function () use ($center): void {
        $all = array_keys(P::catalogue());
        $both = ['trading', 'emirates', 'holding', 'planned'];
        $finance = [
            P::DASHBOARD_VIEW, P::FINANCE_VIEW, P::SALES_VIEW, P::SALES_VIEW_CUSTOMERS, P::INVENTORY_VIEW, P::PRODUCTS_VIEW, P::REPORTS_VIEW, P::REPORTS_EXPORT, P::AI_USE,
            P::FINANCE_VIEW_PROFIT, P::FINANCE_VIEW_EXPENSES, P::FINANCE_VIEW_RECEIVABLES, P::FINANCE_VIEW_PAYABLES, P::FINANCE_VIEW_BANK_BALANCES, P::FINANCE_PLAN_CASH, P::FINANCE_VIEW_SIMULATIONS,
        ];

        // Runs the staff of every office. Whatever he writes is approved by the owner.
        $center->person('chief', 'طارق السحابي', array_values(array_diff($all, [P::WORKFORCE_ADMINISTER, P::STRATEGY_ADMINISTER])), $both);
        // Leads finance in one office: gives work there, looks at results and sees what they cost.
        $center->person('manager', 'هدى النخيل', [...$finance, P::WORKFORCE_VIEW, P::WORKFORCE_USE_AI, P::WORKFORCE_ASSIGN, P::WORKFORCE_PLAN, P::WORKFORCE_REVIEW, P::WORKFORCE_VIEW_COSTS, P::STRATEGY_VIEW, P::STRATEGY_VIEW_FINANCE], ['trading']);
        // Approves employees and results of the law.
        $center->person('counsel', 'Dalal Al-Marsa', [
            P::DASHBOARD_VIEW, P::REPORTS_VIEW, P::LEGAL_VIEW, P::AI_USE, P::WORKFORCE_VIEW, P::WORKFORCE_USE_AI, P::WORKFORCE_ASSIGN, P::WORKFORCE_REVIEW, P::WORKFORCE_APPOINT, P::WORKFORCE_STOP, P::WORKFORCE_VIEW_AUDIT,
        ], ['trading']);
        // May only read.
        $center->person('colleague', 'ناصر الواحة', [P::DASHBOARD_VIEW, P::SALES_VIEW, P::PRODUCTS_VIEW, P::REPORTS_VIEW, P::WORKFORCE_VIEW], ['trading']);
        // Holds everything for one company of the group and nothing for the other.
        $center->person('half', 'Ruba Al-Kawthar', array_values(array_diff($all, [P::WORKFORCE_ADMINISTER])), ['trading']);
        // Has an account and works in finance, and no right to the center.
        $center->person('without', 'Sami Al-Rabwa', $finance, ['trading']);

        $center->say('owner', 'PUT', '', '/workforce/center/switch', ['on' => true]);
        $center->open('trading', ['trading']);

        $center->say('chief', 'POST', 'trading', 'departments', ['keys' => ['direction', 'finance', 'strategy', 'law', 'operations', 'commerce', 'products', 'data', 'audit']]);
        $center->say('chief', 'POST', 'trading', 'departments', ['name_en' => 'Cold chain', 'name_ar' => 'سلسلة التبريد', 'parent_id' => $center->department('trading', 'operations')]);

        foreach ([
            ['chief', 'manager', 'General Manager', 'المدير العام', 'direction', null], ['manager', 'manager', 'Finance Manager', 'مديرة المالية', 'finance', 'chief'],
            ['counsel', 'expert', 'Legal Counsel', 'المستشارة القانونية', 'law', 'chief'], ['colleague', 'member', 'Sales Coordinator', 'منسق المبيعات', 'commerce', 'chief'],
        ] as [$who, $part, $title, $titleAr, $department, $above]) {
            $center->colleague('trading', $who, $part, $title, $titleAr, $department, $above);
        }

        $center->reviewTheSkills('contract_draft', 'listen', 'speak');
    });
};
