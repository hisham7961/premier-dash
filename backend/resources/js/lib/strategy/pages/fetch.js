export default [
    {
        id: 'strategy.sources', to: '/strategy/sources', key: 'sources', group: 'administration', of: 'center',
        component: () => import('../../../pages/strategy/fetch/SourcesPage.vue'),
    },
    {
        id: 'strategy.site', to: '/strategy/sources/sites/:host(\\d+)', key: 'site', within: 'strategy.sources', of: 'center',
        component: () => import('../../../pages/strategy/fetch/SitePage.vue'),
    },
    {
        id: 'strategy.readPage', to: '/strategy/sources/pages/:page(\\d+)', key: 'readPage', within: 'strategy.sources', of: 'center',
        component: () => import('../../../pages/strategy/fetch/ReadPage.vue'),
    },
];
