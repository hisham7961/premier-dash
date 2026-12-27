/* The accounts of a company at its banks: what a person restricts there, which journal each is, and what a movement was. */
export default [
    { id: 'enterprise.accounts', to: '/enterprise/treasury/accounts', key: 'accounts', within: 'enterprise.treasury', of: 'company', component: () => import('../../../pages/enterprise/treasury/AccountsPage.vue') },
];
