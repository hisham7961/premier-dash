export default [
    {
        id: 'workforce.skills', to: '/workforce/skills', key: 'skills', group: 'workforce',
        component: () => import('../../../pages/workforce/skills/SkillsPage.vue'),
    },
    {
        id: 'workforce.skillReviews', to: '/workforce/skills/review', key: 'reviews', within: 'workforce.skills', of: 'center',
        component: () => import('../../../pages/workforce/skills/SkillReviewsPage.vue'),
    },
    {
        id: 'workforce.skill', to: '/workforce/skills/:skill([a-z_]+)', key: 'skill', within: 'workforce.skills',
        component: () => import('../../../pages/workforce/skills/SkillPage.vue'),
    },
];
