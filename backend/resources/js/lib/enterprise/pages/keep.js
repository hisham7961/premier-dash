/* What a company hangs on, its plans for the day something is gone, and how things are done there. */
const plans = 'enterprise.plans';

export default [
    { id: 'enterprise.things_we_need', to: '/enterprise/excellence/hangs-on', key: 'hangsOn', within: 'enterprise.excellence', of: 'company', component: () => import('../../../pages/enterprise/keep/HangsOnPage.vue') },
    { id: plans, to: '/enterprise/excellence/plans', key: 'plans', within: 'enterprise.excellence', of: 'company', component: () => import('../../../pages/enterprise/keep/PlansPage.vue') },
    { id: 'enterprise.plan', to: '/enterprise/excellence/plans/:plan(\\d+)', key: 'plan', within: plans, of: 'company', component: () => import('../../../pages/enterprise/keep/PlanPage.vue') },
    { id: 'enterprise.procedure.new', to: '/enterprise/excellence/procedures/new', key: 'write', passing: true, within: 'enterprise.excellence', of: 'company', component: () => import('../../../pages/enterprise/keep/WriteProcedurePage.vue') },
    { id: 'enterprise.procedure', to: '/enterprise/excellence/procedures/:procedure(\\d+)', key: 'procedure', within: 'enterprise.excellence', of: 'company', component: () => import('../../../pages/enterprise/keep/ProcedurePage.vue') },
    { id: 'enterprise.procedure.writing', to: '/enterprise/excellence/procedures/:procedure(\\d+)/writing', key: 'writing', passing: true, within: 'enterprise.procedure', of: 'company', component: () => import('../../../pages/enterprise/keep/WriteProcedurePage.vue') },
];
