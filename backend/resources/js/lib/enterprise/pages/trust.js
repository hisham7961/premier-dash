/* How far the data can be trusted: what contradicts or changed, one contradiction, and which source is believed. */
const questions = 'enterprise.questions';

export default [
    { id: questions, to: '/enterprise/questions', key: 'questions', within: 'enterprise.data', of: 'company', component: () => import('../../../pages/enterprise/trust/QuestionsPage.vue') },
    { id: 'enterprise.conflict', to: '/enterprise/questions/conflicts/:conflict(\\d+)', key: 'conflict', within: questions, of: 'company', component: () => import('../../../pages/enterprise/trust/ConflictPage.vue') },
    { id: 'enterprise.authority', to: '/enterprise/authority', key: 'authority', within: 'enterprise.data', of: 'company', component: () => import('../../../pages/enterprise/trust/AuthorityPage.vue') },
];
