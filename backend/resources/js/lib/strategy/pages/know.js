export default [
    {
        id: 'strategy.onboarding', to: '/strategy/onboarding', key: 'onboarding', group: 'business', of: 'company',
        component: () => import('../../../pages/strategy/know/OnboardingPage.vue'),
    },
    {
        id: 'strategy.knowledge', to: '/strategy/knowledge', key: 'knowledge', group: 'business', of: 'company',
        component: () => import('../../../pages/strategy/know/KnowledgePage.vue'),
    },
    {
        id: 'strategy.assets', to: '/strategy/assets', key: 'assets', group: 'business', of: 'company', takes: ['activity', 'brand', 'country'],
        component: () => import('../../../pages/strategy/know/AssetsPage.vue'),
    },
    {
        id: 'strategy.brands', to: '/strategy/brands', key: 'brands', group: 'business', of: 'company', takes: ['brand'],
        component: () => import('../../../pages/strategy/know/BrandsPage.vue'),
    },
    {
        id: 'strategy.brand', to: '/strategy/brands/:brand(\\d+)', key: 'brand', within: 'strategy.brands', of: 'company',
        component: () => import('../../../pages/strategy/know/BrandPage.vue'),
    },
];
