/* The war room, the decision center with what waits for a yes, and what came of what was decided. */
export default [
    {
        id: 'strategy.warRoom', to: '/strategy/war-room', key: 'warRoom', group: 'executive', of: 'company', takes: [],
        component: () => import('../../../pages/strategy/board/WarRoomPage.vue'),
    },
    {
        id: 'strategy.boardSession', to: '/strategy/war-room/:session(\\d+)', key: 'session', within: 'strategy.warRoom', of: 'company', takes: [],
        component: () => import('../../../pages/strategy/board/SessionPage.vue'),
    },
    {
        id: 'strategy.decisions', to: '/strategy/decisions', key: 'decisions', group: 'executive', of: 'company', takes: [],
        component: () => import('../../../pages/strategy/board/DecisionsPage.vue'),
    },
    {
        id: 'strategy.request', to: '/strategy/decisions/requests/:request(\\d+)', key: 'request', within: 'strategy.decisions', of: 'company', takes: [],
        component: () => import('../../../pages/strategy/board/RequestPage.vue'),
    },
    {
        id: 'strategy.decision', to: '/strategy/decisions/:decision(\\d+)', key: 'decision', within: 'strategy.decisions', of: 'company', takes: [],
        component: () => import('../../../pages/strategy/board/DecisionPage.vue'),
    },
    {
        id: 'strategy.accountability', to: '/strategy/accountability', key: 'accountability', group: 'executive', of: 'company', takes: [],
        component: () => import('../../../pages/strategy/board/AccountabilityPage.vue'),
    },
];
