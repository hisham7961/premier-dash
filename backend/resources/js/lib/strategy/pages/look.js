/* What a company looks for outside, what was found, and what is followed from then on. */
export default [
    {
        id: 'strategy.coverage', to: '/strategy/coverage', key: 'coverage', group: 'overview', of: 'company', takes: [],
        component: () => import('../../../pages/strategy/look/CoveragePage.vue'),
    },
    {
        id: 'strategy.research', to: '/strategy/research', key: 'research', group: 'market', of: 'company', takes: [],
        component: () => import('../../../pages/strategy/look/ResearchPage.vue'),
    },
    {
        id: 'strategy.run', to: '/strategy/research/runs/:run(\\d+)', key: 'run', within: 'strategy.research', of: 'company', takes: [],
        component: () => import('../../../pages/strategy/look/ResearchRunPage.vue'),
    },
    {
        id: 'strategy.finds', to: '/strategy/finds', key: 'finds', group: 'market', of: 'company', takes: [],
        component: () => import('../../../pages/strategy/look/FindsPage.vue'),
    },
    {
        id: 'strategy.find', to: '/strategy/finds/:find(\\d+)', key: 'find', within: 'strategy.finds', of: 'company', takes: [],
        component: () => import('../../../pages/strategy/look/FindPage.vue'),
    },
    {
        id: 'strategy.exclusions', to: '/strategy/exclusions', key: 'exclusions', within: 'strategy.finds', of: 'company', takes: [],
        component: () => import('../../../pages/strategy/look/ExclusionsPage.vue'),
    },
    {
        id: 'strategy.watchlists', to: '/strategy/watchlists', key: 'watchlists', group: 'market', of: 'company', takes: [],
        component: () => import('../../../pages/strategy/look/WatchlistsPage.vue'),
    },
    {
        id: 'strategy.watchlist', to: '/strategy/watchlists/:watchlist(\\d+)', key: 'watchlist', within: 'strategy.watchlists', of: 'company', takes: [],
        component: () => import('../../../pages/strategy/look/WatchlistPage.vue'),
    },
    {
        id: 'strategy.watched', to: '/strategy/watched/:item(\\d+)', key: 'watched', within: 'strategy.watchlists', of: 'company', takes: [],
        component: () => import('../../../pages/strategy/look/WatchedPage.vue'),
    },
];
