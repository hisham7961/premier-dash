/* The frame of the center: its areas, its companies, its switch, and what stands there while a page cannot. */
export default {
    title: 'Enterprise Connectivity & Operational Intelligence',
    groups: { areas: 'Areas', inside: 'Settings and links' },
    pages: {
        tower: 'Enterprise Control Tower', integrations: 'Enterprise Integration Center', data: 'Data Intelligence and Trust', marketing: 'Marketing Intelligence', commerce: 'Commerce Intelligence',
        treasury: 'Payment and Treasury Intelligence', supply: 'Supply Chain and Logistics Intelligence', technology: 'SaaS and Technology Intelligence', excellence: 'Operational Excellence', settings: 'Center settings',
    },
    area: {
        closed: 'This area is not open to you',
        emptyTitle: 'Nothing is here yet',
        noSource: 'No system has been connected for {companies}. This area fills once somebody gives one to the company.',
        noView: 'Systems are connected for {companies}, and nothing in this area is worked out from them yet.',
        toIntegrations: 'Open the integrations',
        stopped: { one: 'Work for this company is stopped: {companies}. What was recorded can still be read, and nothing new is fetched.', other: 'Work for these companies is stopped: {companies}. What was recorded can still be read, and nothing new is fetched.' },
        missing: 'This version of the application does not know this area.',
    },
    tower: {
        areas: 'What the center covers',
        ready: 'Open', empty: 'Nothing yet', locked: 'Not open to you',
        companies: 'Companies in the center',
        noSource: 'No system connected',
        sources: { one: '1 system connected', other: '{n} systems connected' },
        off: 'Off', stopped: 'Work stopped', on: 'On',
    },
    closed: {
        offTitle: 'The connectivity center is off',
        offBody: 'No system outside is asked and nothing is worked out here until it is turned on. What was recorded before is kept.',
        notPermittedTitle: 'You may not view the center for {company}',
        notPermittedBody: 'Somebody who gives permissions can open it for you. You can choose another company above.',
    },
    settings: {
        subtitle: 'Where the center works, and who turned it on.',
        turnOnBody: 'Its pages open to whoever holds the permissions. Each company is then turned on by itself, and nothing outside is asked before that.',
        turnOffBody: 'Its pages close for everybody and no system outside is asked any more. Every record is kept.',
        turnOnForBody: 'Its pages open for this company. Systems are still connected one by one, each with a yes of its own.',
        turnOffForBody: 'Its pages close for this company and nothing is fetched for it any more. Every record is kept.',
        paused: 'On, its work stopped',
        companiesNote: 'The companies whose books you hold completely can be turned on or off by you if your role allows it.',
        noCompany: 'No company is open to you here.',
        elsewhere: 'Set elsewhere',
    },
};
