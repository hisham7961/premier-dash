export default [
    {
        id: 'workforce.studio', to: '/workforce/studio', key: 'studio', group: 'workforce',
        component: () => import('../../../pages/workforce/studio/StudioPage.vue'),
    },
    {
        id: 'workforce.studio.new', to: '/workforce/studio/new', key: 'new', within: 'workforce.studio',
        component: () => import('../../../pages/workforce/studio/NewEmployeePage.vue'),
    },
    {
        id: 'workforce.studio.templates', to: '/workforce/studio/templates', key: 'templates', group: 'workforce',
        component: () => import('../../../pages/workforce/studio/TemplatesPage.vue'),
    },
    {
        id: 'workforce.studio.template', to: '/workforce/studio/templates/:template(\\d+)', key: 'template', within: 'workforce.studio.templates',
        component: () => import('../../../pages/workforce/studio/TemplatePage.vue'),
    },
    {
        id: 'workforce.studio.version', to: '/workforce/studio/versions/:version(\\d+)', key: 'version', within: 'workforce.studio',
        component: () => import('../../../pages/workforce/studio/VersionPage.vue'),
    },
    {
        id: 'workforce.studio.preview', to: '/workforce/studio/versions/:version(\\d+)/preview', key: 'preview', within: 'workforce.studio',
        component: () => import('../../../pages/workforce/studio/PreviewPage.vue'),
    },
    {
        id: 'workforce.studio.compare', to: '/workforce/studio/versions/:version(\\d+)/compare', key: 'compare', within: 'workforce.studio',
        component: () => import('../../../pages/workforce/studio/ComparePage.vue'),
    },
];
