/* What projects are measured against, and whose costs are. Everything else of technology is a view the server tells. */
const plans = 'enterprise.project_plans';

export default [
    { id: plans, to: '/enterprise/technology/plans', key: 'plans', within: 'enterprise.technology', of: 'company', component: () => import('../../../pages/enterprise/tech/PlansPage.vue') },
    { id: 'enterprise.project_plan', to: '/enterprise/technology/plans/:plan(\\d+)', key: 'plan', within: plans, of: 'company', component: () => import('../../../pages/enterprise/tech/PlanPage.vue') },
    { id: 'enterprise.cost_rules', to: '/enterprise/technology/cost-rules', key: 'costRules', within: 'enterprise.technology', of: 'company', component: () => import('../../../pages/enterprise/tech/CostRulesPage.vue') },
];
