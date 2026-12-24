/* The company as a stranger finds it: its sites and channels, what others write, the score of it all, and what could be done. */
export default [
    {
        id: 'strategy.presence', to: '/strategy/presence', key: 'presence', group: 'market', of: 'company', takes: [],
        component: () => import('../../../pages/strategy/presence/PresencePage.vue'),
    },
    {
        id: 'strategy.presenceSite', to: '/strategy/presence/:site(\\d+)', key: 'presenceSite', within: 'strategy.presence', of: 'company', takes: [],
        component: () => import('../../../pages/strategy/presence/SitePage.vue'),
    },
    {
        id: 'strategy.channels', to: '/strategy/channels', key: 'channels', group: 'market', of: 'company', takes: [],
        component: () => import('../../../pages/strategy/presence/ChannelsPage.vue'),
    },
    {
        id: 'strategy.reputation', to: '/strategy/reputation', key: 'reputation', group: 'market', of: 'company', takes: [],
        component: () => import('../../../pages/strategy/presence/ReputationPage.vue'),
    },
    {
        id: 'strategy.brandScore', to: '/strategy/brand-score', key: 'brandScore', group: 'market', of: 'company', takes: ['brand'],
        component: () => import('../../../pages/strategy/presence/BrandScorePage.vue'),
    },
    {
        id: 'strategy.presenceAdvice', to: '/strategy/presence-advice', key: 'presenceAdvice', within: 'strategy.presence', of: 'company', takes: [],
        component: () => import('../../../pages/strategy/presence/PresenceAdvicePage.vue'),
    },
];
