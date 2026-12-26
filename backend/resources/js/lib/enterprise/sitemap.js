/* The two groups the navigation of the center has: its nine areas, and what is led to from inside. */
export const ENTERPRISE_GROUPS = ['areas', 'inside'];

/** In the order the server has them; the first opens first. */
export const AREAS = ['tower', 'integrations', 'data', 'marketing', 'commerce', 'treasury', 'supply', 'technology', 'excellence'];

/** Pages of the platform that stand where they always stood, by the key of the name they have in the main menu. */
export const LEADS_TO = [
    { to: '/workforce', name: 'nav.workforce' },
    { to: '/admin/odoo', name: 'nav.adminOdoo' },
    { to: '/admin/sync', name: 'nav.adminSync' },
    { to: '/admin/data-quality', name: 'nav.adminQuality' },
    { to: '/admin/permissions', name: 'nav.adminPermissions' },
    { to: '/admin/audit', name: 'nav.adminAudit' },
    { to: '/reports', name: 'nav.reports' },
    { to: '/strategy/decisions', name: 'strategy.board.pages.decisions' },
];
