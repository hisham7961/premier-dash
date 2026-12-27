/* Connectors written here: those being written, one of them with its steps, and one version beside the one before it. */
const connectors = 'enterprise.connectors';

export default [
    { id: connectors, to: '/enterprise/connectors/written', key: 'connectors', within: 'enterprise.integrations', of: 'company', component: () => import('../../../pages/enterprise/builder/ConnectorsPage.vue') },
    { id: 'enterprise.connector.writing', to: '/enterprise/connectors/writing/:proposal(\\d+)', key: 'writing', within: connectors, of: 'company', component: () => import('../../../pages/enterprise/builder/WritingPage.vue') },
    { id: 'enterprise.connector.version', to: '/enterprise/connectors/written/:version(\\d+)', key: 'version', within: connectors, of: 'company', component: () => import('../../../pages/enterprise/builder/VersionPage.vue') },
];
