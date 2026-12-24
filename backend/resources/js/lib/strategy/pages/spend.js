export default [
    {
        id: 'strategy.budget', to: '/strategy/budget', key: 'budget', group: 'administration', of: 'either',
        component: () => import('../../../pages/strategy/spend/BudgetPage.vue'),
    },
];
