export default [
    {
        id: 'workforce.settings', to: '/workforce/settings', key: 'settings', group: 'governance', of: 'center',
        component: () => import('../../../pages/workforce/shell/SettingsPage.vue'),
    },
];
