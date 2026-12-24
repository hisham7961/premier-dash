export default [
    {
        id: 'strategy.workspace', to: '/strategy/workspace', key: 'workspace', group: 'administration', of: 'company', takes: [],
        component: () => import('../../../pages/strategy/cso/WorkspacePage.vue'),
    },
    {
        id: 'strategy.officer', to: '/strategy/officer', key: 'officer', group: 'administration', of: 'company', takes: [],
        component: () => import('../../../pages/strategy/cso/OfficerPage.vue'),
    },
];
