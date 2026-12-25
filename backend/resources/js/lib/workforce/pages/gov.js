export default [
    { id: 'workforce.approvals', to: '/workforce/approvals', key: 'approvals', group: 'governance', component: () => import('../../../pages/workforce/gov/ApprovalsPage.vue') },
    { id: 'workforce.approvals.one', to: '/workforce/approvals/:approval(\\d+)', key: 'approval', within: 'workforce.approvals', component: () => import('../../../pages/workforce/gov/ApprovalPage.vue') },
    { id: 'workforce.governance', to: '/workforce/governance', key: 'governance', group: 'governance', component: () => import('../../../pages/workforce/gov/GovernancePage.vue') },
    { id: 'workforce.emergency', to: '/workforce/emergency', key: 'emergency', group: 'governance', component: () => import('../../../pages/workforce/gov/EmergencyPage.vue') },
    { id: 'workforce.trail', to: '/workforce/trail', key: 'trail', group: 'governance', component: () => import('../../../pages/workforce/gov/TrailPage.vue') },
];
