/* What a company would use capital for, and several companies beside one another. */
export default [
    {
        id: 'strategy.capitalOptions', to: '/strategy/capital-options', key: 'capitalOptions', group: 'opportunities', of: 'company', takes: [],
        component: () => import('../../../pages/strategy/group/OptionsPage.vue'),
    },
    {
        id: 'strategy.capitalOption', to: '/strategy/capital-options/:option(\\d+)', key: 'capitalOption', within: 'strategy.capitalOptions', of: 'company', takes: [],
        component: () => import('../../../pages/strategy/group/OptionPage.vue'),
    },
    {
        id: 'strategy.portfolio', to: '/strategy/portfolio', key: 'portfolio', group: 'overview', of: 'group', takes: [],
        component: () => import('../../../pages/strategy/group/PortfolioPage.vue'),
    },
    {
        id: 'strategy.portfolioCompare', to: '/strategy/portfolio/compare', key: 'portfolioCompare', within: 'strategy.portfolio', of: 'group', takes: [],
        component: () => import('../../../pages/strategy/group/ComparePage.vue'),
    },
    {
        id: 'strategy.portfolioCapital', to: '/strategy/portfolio/capital', key: 'portfolioCapital', within: 'strategy.portfolio', of: 'group', takes: [],
        component: () => import('../../../pages/strategy/group/CapitalPage.vue'),
    },
    {
        id: 'strategy.portfolioRecords', to: '/strategy/portfolio/records', key: 'portfolioRecords', within: 'strategy.portfolio', of: 'group', takes: [],
        component: () => import('../../../pages/strategy/group/RecordsPage.vue'),
    },
    {
        id: 'strategy.portfolioRecord', to: '/strategy/portfolio/records/:record(\\d+)', key: 'portfolioRecord', within: 'strategy.portfolioRecords', of: 'group', takes: [],
        component: () => import('../../../pages/strategy/group/RecordPage.vue'),
    },
];
