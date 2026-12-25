export default [
    {
        id: 'workforce.memory', to: '/workforce/memory', key: 'memory', group: 'learning',
        component: () => import('../../../pages/workforce/memory/MemoryPage.vue'),
    },
    {
        id: 'workforce.memoryItem', to: '/workforce/memory/:knowledge(\\d+)', key: 'memoryItem', within: 'workforce.memory',
        component: () => import('../../../pages/workforce/memory/MemoryItemPage.vue'),
    },
    {
        id: 'workforce.preferences', to: '/workforce/preferences', key: 'preferences', within: 'workforce.memory', of: 'mine',
        component: () => import('../../../pages/workforce/memory/PreferencesPage.vue'),
    },
    {
        id: 'workforce.publicKnowledge', to: '/workforce/public-knowledge', key: 'publicKnowledge', within: 'workforce.memory', of: 'center',
        component: () => import('../../../pages/workforce/memory/PublicKnowledgePage.vue'),
    },
];
