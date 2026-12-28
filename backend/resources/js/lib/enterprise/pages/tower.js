/* One matter with all who saw it, one request that waits, and the weights behind the scores. What the areas show stands on the first page. */
export default [
    { id: 'enterprise.alert', to: '/enterprise/tower/alerts/:alert([a-z][a-z._]*-\\d+)', key: 'alert', within: 'enterprise', of: 'company', component: () => import('../../../pages/enterprise/tower/AlertPage.vue') },
    { id: 'enterprise.request', to: '/enterprise/tower/requests/:request(\\d+)', key: 'request', within: 'enterprise', of: 'company', component: () => import('../../../pages/enterprise/tower/RequestPage.vue') },
    { id: 'enterprise.weights', to: '/enterprise/tower/weights', key: 'weights', within: 'enterprise', of: 'company', component: () => import('../../../pages/enterprise/tower/WeightsPage.vue') },
];
