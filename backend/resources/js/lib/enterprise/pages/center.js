/* What can be connected, the way through it, everything about one account, and what is set for the whole of it. */
const area = 'enterprise.integrations';
const settings = 'enterprise.settings';

export default [
    { id: 'enterprise.catalogue', to: '/enterprise/integrations/catalogue', key: 'catalogue', within: area, of: 'company', component: () => import('../../../pages/enterprise/connect/CataloguePage.vue') },
    { id: 'enterprise.provider', to: '/enterprise/integrations/catalogue/:provider([a-z][a-z0-9_]*)', key: 'provider', within: 'enterprise.catalogue', of: 'company', component: () => import('../../../pages/enterprise/connect/ProviderPage.vue') },
    { id: 'enterprise.account', to: '/enterprise/integrations/accounts/:account(\\d+)', key: 'account', within: area, of: 'company', component: () => import('../../../pages/enterprise/connect/AccountPage.vue') },
    { id: 'enterprise.connect', to: '/enterprise/integrations/accounts/:account(\\d+)/connect', key: 'connect', within: 'enterprise.account', of: 'company', component: () => import('../../../pages/enterprise/connect/ConnectPage.vue') },
    { id: 'enterprise.consent', to: '/enterprise/connect/back', key: 'back', within: 'enterprise.catalogue', of: 'company', component: () => import('../../../pages/enterprise/connect/BackPage.vue') },
    { id: 'enterprise.source', to: '/enterprise/integrations/sources/:source(\\d+)', key: 'source', within: area, of: 'company', component: () => import('../../../pages/enterprise/connect/SourcePage.vue') },
    { id: 'enterprise.hosts', to: '/enterprise/integrations/hosts', key: 'hosts', within: area, of: 'company', component: () => import('../../../pages/enterprise/connect/HostsPage.vue') },
    { id: 'enterprise.stops', to: '/enterprise/settings/stops', key: 'stops', within: settings, of: 'company', component: () => import('../../../pages/enterprise/connect/StopsPage.vue') },
    { id: 'enterprise.keeping', to: '/enterprise/settings/keeping', key: 'keeping', within: settings, of: 'company', component: () => import('../../../pages/enterprise/connect/KeepingPage.vue') },
    { id: 'enterprise.holders', to: '/enterprise/settings/holders', key: 'holders', within: settings, of: 'company', component: () => import('../../../pages/enterprise/connect/HoldersPage.vue') },
];
