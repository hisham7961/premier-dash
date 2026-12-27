/* What a company says of its own prices. Everything else of commerce is a view the server tells. */
export default [
    { id: 'enterprise.price_rules', to: '/enterprise/commerce/price-rules', key: 'priceRules', within: 'enterprise.commerce', of: 'company', component: () => import('../../../pages/enterprise/commerce/PriceRulesPage.vue') },
];
