export default [
    {
        id: 'strategy.rivals', to: '/strategy/competitors', key: 'competitors', group: 'market', of: 'company', takes: ['country'],
        component: () => import('../../../pages/strategy/rivals/CompetitorsPage.vue'),
    },
    {
        id: 'strategy.rival', to: '/strategy/competitors/:party(\\d+)', key: 'competitor', within: 'strategy.rivals', of: 'company',
        component: () => import('../../../pages/strategy/rivals/CompetitorPage.vue'),
    },
    {
        id: 'strategy.rivalsCompare', to: '/strategy/comparisons', key: 'comparisons', group: 'market', of: 'company',
        component: () => import('../../../pages/strategy/rivals/ComparisonsPage.vue'),
    },
    {
        id: 'strategy.rivalsChanges', to: '/strategy/changes', key: 'changes', group: 'market', of: 'company',
        component: () => import('../../../pages/strategy/rivals/ChangesPage.vue'),
    },
];
