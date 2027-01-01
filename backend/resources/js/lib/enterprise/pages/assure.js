/* One improvement from what was seen to what was learned, and money that seems to be missing. */
const improvement = 'enterprise.improvement';

export default [
    { id: 'enterprise.improvement.new', to: '/enterprise/excellence/improvements/new', key: 'begin', passing: true, within: 'enterprise.excellence', of: 'company', component: () => import('../../../pages/enterprise/assure/BeginImprovementPage.vue') },
    { id: improvement, to: '/enterprise/excellence/improvements/:improvement(\\d+)', key: 'improvement', within: 'enterprise.excellence', of: 'company', component: () => import('../../../pages/enterprise/assure/ImprovementPage.vue') },
    { id: 'enterprise.leak', to: '/enterprise/leaks/:leak(\\d+)', key: 'leak', within: 'enterprise.treasury', of: 'company', component: () => import('../../../pages/enterprise/assure/LeakPage.vue') },
];
