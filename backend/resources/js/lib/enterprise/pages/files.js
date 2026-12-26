/* Statements and tables brought by hand, and one of them. */
export default [
    { id: 'enterprise.files', to: '/enterprise/integrations/files', key: 'files', within: 'enterprise.integrations', of: 'company', component: () => import('../../../pages/enterprise/files/FilesPage.vue') },
    { id: 'enterprise.file', to: '/enterprise/integrations/files/:id', key: 'file', within: 'enterprise.files', of: 'company', component: () => import('../../../pages/enterprise/files/FilePage.vue') },
];
