export default [
    {
        id: 'strategy.guard', to: '/strategy/guardians', key: 'guardians', group: 'autopilot', of: 'company',
        component: () => import('../../../pages/strategy/guard/GuardiansPage.vue'),
    },
    {
        id: 'strategy.guardian', to: '/strategy/guardians/:guardian([a-z]+)', key: 'guardian', within: 'strategy.guard', of: 'company',
        component: () => import('../../../pages/strategy/guard/GuardianPage.vue'),
    },
    {
        id: 'strategy.incidents', to: '/strategy/incidents', key: 'incidents', group: 'autopilot', of: 'company',
        component: () => import('../../../pages/strategy/guard/IncidentsPage.vue'),
    },
    {
        id: 'strategy.incident', to: '/strategy/incidents/:incident(\\d+)', key: 'incident', within: 'strategy.incidents', of: 'company',
        component: () => import('../../../pages/strategy/guard/IncidentPage.vue'),
    },
    {
        id: 'strategy.forecasts', to: '/strategy/forecasts', key: 'forecasts', group: 'autopilot', of: 'company',
        component: () => import('../../../pages/strategy/guard/ForecastsPage.vue'),
    },
    {
        id: 'strategy.remedies', to: '/strategy/remediation', key: 'remediation', group: 'autopilot', of: 'company',
        component: () => import('../../../pages/strategy/guard/RemediesPage.vue'),
    },
];
