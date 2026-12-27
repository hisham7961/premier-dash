/* What people write about advertising: what was tried, and what its creatives are about. The figures are views of the area. */
const tried = 'enterprise.experiments';

export default [
    { id: tried, to: '/enterprise/marketing/experiments', key: 'experiments', within: 'enterprise.marketing', of: 'company', component: () => import('../../../pages/enterprise/marketing/ExperimentsPage.vue') },
    { id: 'enterprise.experiment', to: '/enterprise/marketing/experiments/:experiment(\\d+)', key: 'experiment', within: tried, of: 'company', component: () => import('../../../pages/enterprise/marketing/ExperimentPage.vue') },
    { id: 'enterprise.creative_themes', to: '/enterprise/marketing/themes', key: 'themes', within: 'enterprise.marketing', of: 'company', component: () => import('../../../pages/enterprise/marketing/ThemesPage.vue') },
];
