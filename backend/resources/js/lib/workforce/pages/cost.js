const within = 'workforce.costs';

export default [
    { id: 'workforce.costs', to: '/workforce/costs', key: 'cost', group: 'learning', component: () => import('../../../pages/workforce/cost/CostPage.vue') },
    { id: 'workforce.costs.budgets', to: '/workforce/costs/budgets', key: 'budgets', within, component: () => import('../../../pages/workforce/cost/BudgetsPage.vue') },
    { id: 'workforce.costs.lines', to: '/workforce/costs/lines', key: 'lines', within, component: () => import('../../../pages/workforce/cost/LinesPage.vue') },
    { id: 'workforce.costs.load', to: '/workforce/costs/load', key: 'load', within, component: () => import('../../../pages/workforce/cost/LoadPage.vue') },
];
