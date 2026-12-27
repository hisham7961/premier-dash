/* What a company says of its supply: what stores hold, how bills are shared out, what suppliers are measured by, and what a difference of the stock was. */
export default [
    { id: 'enterprise.supply_rules', to: '/enterprise/supply/rules', key: 'rules', within: 'enterprise.supply', of: 'company', component: () => import('../../../pages/enterprise/supply/SupplyRulesPage.vue') },
];
