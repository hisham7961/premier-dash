/* The nine areas of the center and its settings. An area is one page whose parts the server names, and each part asks for its own days. */
import { AREAS } from '../sitemap.js';

const area = () => import('../../../pages/enterprise/AreaPage.vue');

/** The first is the center itself, and every other stands beneath it: in its address, and in the name the server has for it. */
const beneath = (key, between) => (key === AREAS[0] ? ['enterprise'] : ['enterprise', key]).join(between);

export default [
    ...AREAS.map((key) => ({ id: beneath(key, '.'), to: `/${beneath(key, '/')}`, key, group: 'areas', of: 'either', takes: [], component: area })),
    { id: 'enterprise.settings', to: '/enterprise/settings', key: 'settings', group: 'inside', of: 'center', component: () => import('../../../pages/enterprise/SettingsPage.vue') },
];
