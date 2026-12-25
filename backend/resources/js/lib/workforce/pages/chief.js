/* The Chief of Staff: asking for something in one's own words, the projects that come of it, and one of them. */
export default [
    {
        id: 'workforce.ask', to: '/workforce/ask', key: 'ask', group: 'operations',
        component: () => import('../../../pages/workforce/chief/AskPage.vue'),
    },
    {
        id: 'workforce.projects', to: '/workforce/projects', key: 'projects', group: 'operations',
        component: () => import('../../../pages/workforce/chief/ProjectsPage.vue'),
    },
    {
        id: 'workforce.projects.item', to: '/workforce/projects/:project(\\d+)', key: 'project', within: 'workforce.projects',
        component: () => import('../../../pages/workforce/chief/ProjectPage.vue'),
    },
];
