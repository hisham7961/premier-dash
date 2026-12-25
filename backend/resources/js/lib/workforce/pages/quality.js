const quality = 'workforce.quality';
const performance = 'workforce.performance';

export default [
    { id: quality, to: '/workforce/quality', key: 'quality', group: 'governance', component: () => import('../../../pages/workforce/quality/QualityPage.vue') },
    { id: 'workforce.quality.reviews', to: '/workforce/quality/reviews', key: 'reviews', within: quality, component: () => import('../../../pages/workforce/quality/ReviewsPage.vue') },
    { id: 'workforce.quality.item', to: '/workforce/quality/reviews/:review(\\d+)', key: 'review', within: quality, component: () => import('../../../pages/workforce/quality/ReviewPage.vue') },
    { id: 'workforce.quality.rules', to: '/workforce/quality/rules', key: 'rules', within: quality, component: () => import('../../../pages/workforce/quality/RulesPage.vue') },
    { id: performance, to: '/workforce/performance', key: 'performance', group: 'learning', takes: ['department'], component: () => import('../../../pages/workforce/quality/PerformancePage.vue') },
    { id: 'workforce.performance.item', to: '/workforce/performance/:deployment(\\d+)', key: 'employee', within: performance, component: () => import('../../../pages/workforce/quality/EmployeePage.vue') },
    { id: 'workforce.performance.advice', to: '/workforce/performance/advice', key: 'advice', within: performance, component: () => import('../../../pages/workforce/quality/AdvicePage.vue') },
    { id: 'workforce.models', to: '/workforce/models', key: 'models', group: 'learning', component: () => import('../../../pages/workforce/quality/ModelsPage.vue') },
];
