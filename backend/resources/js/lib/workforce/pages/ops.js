/* The rhythm of an office and how it goes: what is so now, what a day came to, what comes again, and how the running of it stands. */
export default [
    { id: 'workforce.tower', to: '/workforce/tower', key: 'tower', group: 'operations', component: () => import('../../../pages/workforce/ops/TowerPage.vue') },
    { id: 'workforce.tower.count', to: '/workforce/tower/:count([a-z]+\\.[a-z_]+)', key: 'count', within: 'workforce.tower', component: () => import('../../../pages/workforce/ops/CountPage.vue') },
    { id: 'workforce.day', to: '/workforce/day', key: 'day', within: 'workforce.tower', component: () => import('../../../pages/workforce/ops/DayPage.vue') },
    { id: 'workforce.schedules', to: '/workforce/schedules', key: 'schedules', group: 'operations', component: () => import('../../../pages/workforce/ops/SchedulesPage.vue') },
    { id: 'workforce.schedules.item', to: '/workforce/schedules/:schedule(\\d+)', key: 'schedule', within: 'workforce.schedules', component: () => import('../../../pages/workforce/ops/SchedulePage.vue') },
    { id: 'workforce.health', to: '/workforce/health', key: 'health', group: 'governance', component: () => import('../../../pages/workforce/ops/HealthPage.vue') },
];
