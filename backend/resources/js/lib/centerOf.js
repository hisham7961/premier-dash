/*
 * Which center a page is of, by its address. The two hues and the pattern of light of a page follow from it
 * (`data-center`, `design/tokens.json`), and nothing else does: what a reader may open is the business of the menu.
 */
const PLACES = [
    ['legal', ['/legal']],
    ['strategy', ['/strategy']],
    ['workforce', ['/workforce']],
    ['enterprise', ['/enterprise']],
    ['finance', ['/finance', '/invoices', '/payments']],
    ['stock', ['/inventory', '/stock', '/products', '/purchase-orders', '/suppliers', '/deliveries', '/reorder', '/abc']],
    ['customers', ['/customers']],
    ['sales', ['/sales', '/orders', '/subscriptions']],
    ['plans', ['/cash-flow', '/budgets', '/what-if', '/outlook', '/targets']],
    ['tools', ['/explorer', '/dashboards', '/assistant', '/reports', '/exports', '/notifications', '/definitions', '/admin', '/settings']],
];

/** @returns {string} the key of the center in `design/tokens.json`; what belongs to none is of the overview */
export function centerOf(path) {
    return PLACES.find(([, homes]) => homes.some((home) => path === home || path.startsWith(`${home}/`)))?.[0] ?? 'overview';
}

/** The center a group of the menu wears in the rail and on the map. */
const OF_THE_MENU = {
    groupAnalytics: 'overview', groupCompliance: 'legal', groupStrategy: 'strategy', groupWorkforce: 'workforce', groupEnterprise: 'enterprise',
    groupPlanning: 'plans', groupRecords: 'sales', groupTools: 'tools', admin: 'tools',
};
export const centerOfMenu = (key) => OF_THE_MENU[key] ?? 'overview';

/** The one colour a place has on the map, out of the hues of its center: beside each other no two of them are alike. */
const HUE_ON_THE_MAP = {
    groupAnalytics: 'violet', groupCompliance: 'chalk', groupStrategy: 'teal', groupWorkforce: 'sky', groupEnterprise: 'azure',
    groupPlanning: 'amber', groupRecords: 'orchid', groupTools: 'petrol', admin: 'graphite',
};
export const hueOnTheMap = (key) => HUE_ON_THE_MAP[key] ?? 'graphite';
