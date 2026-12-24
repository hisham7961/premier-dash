/* What a company wants, what it does for it, what it studied before, and how it stands as a whole. */
export default [
    {
        id: 'strategy.health', to: '/strategy/health', key: 'health', group: 'overview', of: 'company', takes: [],
        component: () => import('../../../pages/strategy/plans/HealthPage.vue'),
    },
    {
        id: 'strategy.plans', to: '/strategy/plans', key: 'plans', group: 'opportunities', of: 'company', takes: [],
        component: () => import('../../../pages/strategy/plans/PlansPage.vue'),
    },
    {
        id: 'strategy.plan', to: '/strategy/plans/:plan(\\d+)', key: 'plan', within: 'strategy.plans', of: 'company', takes: [],
        component: () => import('../../../pages/strategy/plans/PlanPage.vue'),
    },
    {
        id: 'strategy.objectives', to: '/strategy/objectives', key: 'objectives', group: 'opportunities', of: 'company', takes: [],
        component: () => import('../../../pages/strategy/plans/ObjectivesPage.vue'),
    },
    {
        id: 'strategy.initiatives', to: '/strategy/initiatives', key: 'initiatives', group: 'opportunities', of: 'company', takes: [],
        component: () => import('../../../pages/strategy/plans/InitiativesPage.vue'),
    },
    {
        id: 'strategy.analyses', to: '/strategy/analyses', key: 'analyses', group: 'opportunities', of: 'company', takes: [],
        component: () => import('../../../pages/strategy/plans/AnalysesPage.vue'),
    },
    {
        id: 'strategy.analysis', to: '/strategy/analyses/:analysis(\\d+)', key: 'analysis', within: 'strategy.analyses', of: 'company', takes: [],
        component: () => import('../../../pages/strategy/plans/AnalysisPage.vue'),
    },
];
