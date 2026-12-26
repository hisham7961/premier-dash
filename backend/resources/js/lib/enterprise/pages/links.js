/* Which things are one: the questions that wait for a person, one of them, and what one thing is made of. */
const matches = 'enterprise.matches';

export default [
    { id: matches, to: '/enterprise/matches', key: 'matches', within: 'enterprise.data', of: 'company', component: () => import('../../../pages/enterprise/links/MatchesPage.vue') },
    { id: 'enterprise.match', to: '/enterprise/matches/:match(\\d+)', key: 'match', within: matches, of: 'company', component: () => import('../../../pages/enterprise/links/MatchPage.vue') },
    { id: 'enterprise.thing', to: '/enterprise/things/:thing(\\d+)', key: 'thing', within: matches, of: 'company', component: () => import('../../../pages/enterprise/links/ThingPage.vue') },
];
