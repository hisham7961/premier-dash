/* What belongs together and where it does not agree: the cases, one of them, the way of the money, and what may pass. */
const cases = 'enterprise.cases';
const money = 'enterprise.money';

export default [
    { id: cases, to: '/enterprise/cases', key: 'cases', within: 'enterprise.treasury', of: 'company', component: () => import('../../../pages/enterprise/ties/CasesPage.vue') },
    { id: 'enterprise.case', to: '/enterprise/cases/:case(\\d+)', key: 'case', within: cases, of: 'company', component: () => import('../../../pages/enterprise/ties/CasePage.vue') },
    { id: 'enterprise.tolerances', to: '/enterprise/cases/tolerances', key: 'tolerances', within: cases, of: 'company', component: () => import('../../../pages/enterprise/ties/TolerancesPage.vue') },
    { id: money, to: '/enterprise/money', key: 'money', within: 'enterprise.treasury', of: 'company', component: () => import('../../../pages/enterprise/ties/MoneyPage.vue') },
    { id: 'enterprise.money.way', to: '/enterprise/money/:kind([a-z]+)/:origin/:key', key: 'way', within: money, of: 'company', component: () => import('../../../pages/enterprise/ties/WayPage.vue') },
];
