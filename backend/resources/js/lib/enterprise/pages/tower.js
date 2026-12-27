/* One matter with all who saw it, and the weights behind the scores. What the areas show stands on the first page. */
export default [
    { id: 'enterprise.alert', to: '/enterprise/tower/alerts/:alert([a-z][a-z._]*-\\d+)', key: 'alert', within: 'enterprise', of: 'company', component: () => import('../../../pages/enterprise/tower/AlertPage.vue') },
    { id: 'enterprise.weights', to: '/enterprise/tower/weights', key: 'weights', within: 'enterprise', of: 'company', component: () => import('../../../pages/enterprise/tower/WeightsPage.vue') },
];
