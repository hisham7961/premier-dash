/* What is said: messages about something, meetings with their minutes, and the assistant of whoever reads. The talk beside an employee is `shared/TalkWith.vue`. */
export default [
    { id: 'workforce.meetings', to: '/workforce/meetings', key: 'meetings', group: 'headquarters', component: () => import('../../../pages/workforce/talk/MeetingsPage.vue') },
    { id: 'workforce.meetings.one', to: '/workforce/meetings/:meeting(\\d+)', key: 'meeting', within: 'workforce.meetings', component: () => import('../../../pages/workforce/talk/MeetingPage.vue') },
    { id: 'workforce.assistant', to: '/workforce/assistant', key: 'assistant', group: 'workforce', component: () => import('../../../pages/workforce/talk/AssistantPage.vue') },
    { id: 'workforce.messages', to: '/workforce/messages', key: 'messages', group: 'operations', component: () => import('../../../pages/workforce/talk/MessagesPage.vue') },
    { id: 'workforce.messages.one', to: '/workforce/messages/:message(\\d+)', key: 'message', within: 'workforce.messages', component: () => import('../../../pages/workforce/talk/MessagesPage.vue') },
];
