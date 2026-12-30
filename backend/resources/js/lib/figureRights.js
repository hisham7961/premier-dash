/*
 * The rights the figures want which a page asks for by itself, beside its own answer. What the reader may not have is not asked for: the question is
 * answered here with the refusal the server would give, and the page leaves the place out or says so, as it does with the server's own.
 *
 * The server decides. That both name the same rights is held by tests/Architecture/WhatAPageAsksForTest.php.
 */
import { ApiError } from '../api/client.js';
import { useAuthStore } from '../stores/auth.js';

/** What the engine wants before any figure: the questions and the panels both stand behind this right. */
export const ENGINE_WANTS = 'dashboard.view';

/** The panels of the statistics that pages draw, each with the rights of all its figures. */
export const PANEL_WANTS = {
    company_trend: ['sales.view'],
    collection_trend: ['finance.view'],
    customer_activity: ['sales.view', 'sales.view_customers'],
    category_ranking: ['finance.view_profit', 'products.view', 'sales.view'],
    revenue_by_country: ['sales.view', 'sales.view_customers'],
    sales_by_salesperson: ['finance.view_profit', 'sales.view', 'sales.view_customers'],
    company_comparison: ['finance.view_profit', 'sales.view'],
    invoicing_trend: ['finance.view'],
};

/** The figures of the questions pages put to the engine themselves. */
export const FIGURE_WANTS = {
    invoiced_total: ['finance.view'],
    settled_amount: ['finance.view_receivables'],
    outstanding_balance: ['finance.view_receivables'],
    ledger_revenue: ['finance.view'],
    operating_expenses: ['finance.view_expenses'],
};

/** `ask()` where the reader may open the engine and holds every one of these rights, else the refusal without a request. */
export function askIfOpen(wants, ask) {
    const { can } = useAuthStore();

    return [ENGINE_WANTS, ...wants].every((one) => can(one)) ? ask() : Promise.reject(new ApiError(403, { error: 'forbidden' }));
}
