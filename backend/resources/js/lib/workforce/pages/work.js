/* Work: all of it, one piece, the results and one of them. */
export default [
    {
        id: 'workforce.work', to: '/workforce/work', key: 'work', group: 'operations', takes: ['entity', 'department', 'role'],
        component: () => import('../../../pages/workforce/work/WorkPage.vue'),
    },
    {
        id: 'workforce.work.item', to: '/workforce/work/:order(\\d+)', key: 'order', within: 'workforce.work',
        component: () => import('../../../pages/workforce/work/OrderPage.vue'),
    },
    {
        id: 'workforce.results', to: '/workforce/results', key: 'results', group: 'operations',
        component: () => import('../../../pages/workforce/work/ResultsPage.vue'),
    },
    {
        id: 'workforce.results.item', to: '/workforce/results/:result(\\d+)', key: 'result', within: 'workforce.results',
        component: () => import('../../../pages/workforce/work/ResultPage.vue'),
    },
];
