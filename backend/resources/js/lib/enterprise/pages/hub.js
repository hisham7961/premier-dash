/* What happened at the sources, what follows of it, and what providers tell by themselves. */
const events = 'enterprise.events';

export default [
    { id: events, to: '/enterprise/events', key: 'events', within: 'enterprise.integrations', of: 'company', component: () => import('../../../pages/enterprise/hub/EventsPage.vue') },
    { id: 'enterprise.event', to: '/enterprise/events/:event(\\d+)', key: 'event', within: events, of: 'company', component: () => import('../../../pages/enterprise/hub/EventPage.vue') },
    { id: 'enterprise.follows', to: '/enterprise/events/follows', key: 'follows', within: events, of: 'company', component: () => import('../../../pages/enterprise/hub/FollowsPage.vue') },
    { id: 'enterprise.messages', to: '/enterprise/messages', key: 'messages', within: 'enterprise.integrations', of: 'company', component: () => import('../../../pages/enterprise/hub/MessagesPage.vue') },
];
