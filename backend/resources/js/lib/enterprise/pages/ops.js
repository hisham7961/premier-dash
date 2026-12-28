/* What is agreed on how work runs in a company, what somebody thinks is behind something, and how it is tried. */
export default [
    { id: 'enterprise.processes', to: '/enterprise/excellence/processes', key: 'processes', within: 'enterprise.excellence', of: 'company', component: () => import('../../../pages/enterprise/ops/ProcessesPage.vue') },
];
