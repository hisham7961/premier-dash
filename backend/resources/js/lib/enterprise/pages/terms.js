/* What contracts promise in numbers: every term of the company, and one beside the passage it rests on. */
export default [
    { id: 'enterprise.agreements', to: '/enterprise/agreements', key: 'agreements', within: 'enterprise.supply', of: 'company', component: () => import('../../../pages/enterprise/terms/AgreementsPage.vue') },
    { id: 'enterprise.agreement', to: '/enterprise/agreements/:term', key: 'agreement', within: 'enterprise.agreements', of: 'company', component: () => import('../../../pages/enterprise/terms/AgreementPage.vue') },
];
