export default [
    {
        id: 'strategy.settings', to: '/strategy/settings', key: 'settings', group: 'administration', of: 'center',
        component: () => import('../../../pages/strategy/SettingsPage.vue'),
    },
];
