export default [
    {
        id: 'strategy.opportunities', to: '/strategy/pipeline', key: 'pipeline', group: 'opportunities', of: 'company', takes: ['country'],
        component: () => import('../../../pages/strategy/chances/PipelinePage.vue'),
    },
    {
        id: 'strategy.opportunity', to: '/strategy/pipeline/:opportunity(\\d+)', key: 'opportunity', within: 'strategy.opportunities', of: 'company',
        component: () => import('../../../pages/strategy/chances/OpportunityPage.vue'),
    },
    {
        id: 'strategy.papers', to: '/strategy/papers', key: 'papers', group: 'opportunities', of: 'company',
        component: () => import('../../../pages/strategy/chances/PapersPage.vue'),
    },
    {
        id: 'strategy.paper', to: '/strategy/papers/:paper(\\d+)', key: 'paper', within: 'strategy.papers', of: 'company',
        component: () => import('../../../pages/strategy/chances/PaperPage.vue'),
    },
];
