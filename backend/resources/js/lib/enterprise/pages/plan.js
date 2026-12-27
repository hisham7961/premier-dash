/* Budgets in versions: which there are, and one with all that stood before it. What came of them is told by the server's own pages. */
const budgets = 'enterprise.budgets';

export default [
    { id: budgets, to: '/enterprise/budgets', key: 'budgets', within: 'enterprise.treasury', of: 'company', component: () => import('../../../pages/enterprise/plan/BudgetsPage.vue') },
    { id: 'enterprise.budget', to: '/enterprise/budgets/:version(\\d+)', key: 'budget', within: budgets, of: 'company', component: () => import('../../../pages/enterprise/plan/BudgetPage.vue') },
];
