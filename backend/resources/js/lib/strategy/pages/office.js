export default [
    {
        id: 'strategy.tower', to: '/strategy', key: 'tower', group: 'overview', of: 'either',
        component: () => import('../../../pages/strategy/office/TowerPage.vue'),
    },
    {
        id: 'strategy.briefing', to: '/strategy/briefing', key: 'briefing', group: 'overview', of: 'company',
        component: () => import('../../../pages/strategy/office/BriefingPage.vue'),
    },
    {
        id: 'strategy.office', to: '/strategy/office', key: 'office', group: 'executive', of: 'company',
        component: () => import('../../../pages/strategy/office/OfficePage.vue'),
    },
    {
        id: 'strategy.briefings', to: '/strategy/briefings', key: 'briefings', group: 'executive', of: 'company',
        component: () => import('../../../pages/strategy/office/BriefingsPage.vue'),
    },
    {
        id: 'strategy.brief', to: '/strategy/briefings/:brief(\\d+)', key: 'brief', within: 'strategy.briefings', of: 'company',
        component: () => import('../../../pages/strategy/office/BriefPage.vue'),
    },
];
