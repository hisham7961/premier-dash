/*
 * The Legal & Compliance Center's modules — V4 §3's "multiple internal modules".
 *
 * One list, read by the strip that draws the tabs and by the test that holds those tabs to the
 * router's own permission table. Two copies of this would drift, and the way it would show is a
 * reader following a tab the center drew for them into `/forbidden`.
 *
 * `permission` is the FULL requirement the router guard enforces for that path, not a plausible
 * subset — the same rule `router.js` records for `/admin/*`. `/legal/tax` therefore carries the
 * administration pair: §3 migrates where the tax screen is reached from and does not change who
 * may read it, so the migrated route keeps the gate it had at `/admin/tax`.
 *
 * Modules are added here as they are built. §3 proposes thirteen groupings and §35 asks at
 * release that every module have an entry; a tab drawn over a screen that does not exist yet
 * answers "where is my data" worse than no tab does, and makes the center look finished when it
 * is not. `docs/v4/IMPLEMENTATION_TRACKER.md` records which remain.
 */
export const LEGAL_MODULES = [
    { to: '/legal', key: 'overview', permission: ['legal.view'], exact: true },
    { to: '/legal/entities', key: 'entities', permission: ['legal.view'], exact: false },
    { to: '/legal/approvals', key: 'approvals', permission: ['legal.view'], exact: false },
    { to: '/legal/tax-position', key: 'taxPosition', permission: ['legal.view'], exact: false },
    { to: '/legal/other-taxes', key: 'otherTaxes', permission: ['legal.view'], exact: false },
    { to: '/legal/thresholds', key: 'thresholds', permission: ['legal.view'], exact: false },
    { to: '/legal/governance', key: 'governance', permission: ['legal.view'], exact: false },
    { to: '/legal/tax', key: 'tax', permission: ['admin.view', 'admin.manage_settings'], exact: false },
];
