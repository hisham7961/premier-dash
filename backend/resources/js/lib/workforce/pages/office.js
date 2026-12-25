/* The Virtual Headquarters: the office as a house one walks through, and the same as a list. */
export default [
    { id: 'workforce.office', to: '/workforce/office', key: 'office', group: 'headquarters', takes: ['department', 'role'], drawn: true,
        component: () => import('../../../pages/workforce/office/OfficePage.vue'),
    },
];
