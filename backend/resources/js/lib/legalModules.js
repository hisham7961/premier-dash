/*
 * The Legal & Compliance Center's pages and the groups they sit in — V4 §3 and the owner's §35.
 *
 * It says where each page stands and what it is called there. Whether it is one of the reader's is the
 * server's answer. A page is added here together with its route and its label, and not before it
 * exists: an entry that opens nothing is a worse answer than no entry.
 */

/** §3's groups, in the order the center draws them. A group with nothing to open is not drawn. */
export const LEGAL_GROUPS = [
    'overview',
    'companies',
    'rules',
    'tax',
    'audit',
    'industry',
    'crossBorder',
    'risks',
    'documents',
    'work',
    'advisors',
    'assistant',
    'settings',
];

export const LEGAL_MODULES = [
    { to: '/legal', key: 'overview', group: 'overview' },
    { to: '/legal/status', key: 'status', group: 'overview' },
    { to: '/legal/discovery', key: 'discovery', group: 'overview' },

    { to: '/legal/entities', key: 'entities', group: 'companies' },
    { to: '/legal/governance', key: 'governance', group: 'companies' },
    { to: '/legal/onboarding', key: 'onboarding', group: 'companies' },

    { to: '/legal/jurisdictions', key: 'jurisdictions', group: 'rules' },
    { to: '/legal/rules', key: 'rules', group: 'rules' },
    { to: '/legal/sources', key: 'sources', group: 'rules' },

    { to: '/legal/tax-position', key: 'taxPosition', group: 'tax' },
    { to: '/legal/other-taxes', key: 'otherTaxes', group: 'tax' },
    { to: '/legal/tax-ledger', key: 'taxLedger', group: 'tax' },
    { to: '/legal/tax-registrations', key: 'taxRegistrations', group: 'tax' },
    { to: '/legal/thresholds', key: 'thresholds', group: 'tax' },
    { to: '/legal/filings', key: 'filings', group: 'tax' },
    { to: '/legal/tax', key: 'tax', group: 'tax' },

    { to: '/legal/audit', key: 'audit', group: 'audit' },
    { to: '/legal/closing', key: 'closing', group: 'audit' },

    { to: '/legal/industries', key: 'industries', group: 'industry' },
    { to: '/legal/products', key: 'products', group: 'industry' },
    { to: '/legal/technology', key: 'technology', group: 'industry' },

    { to: '/legal/cross-border', key: 'crossBorder', group: 'crossBorder' },
    { to: '/legal/expansion', key: 'expansion', group: 'crossBorder' },
    { to: '/legal/simulator', key: 'simulator', group: 'crossBorder' },

    { to: '/legal/risks', key: 'risks', group: 'risks' },
    { to: '/legal/cases', key: 'cases', group: 'risks' },
    { to: '/legal/controls', key: 'controls', group: 'risks' },

    { to: '/legal/documents', key: 'documents', group: 'documents' },
    { to: '/legal/correspondence', key: 'correspondence', group: 'documents' },

    { to: '/legal/calendar', key: 'calendar', group: 'work' },
    { to: '/legal/inbox', key: 'inbox', group: 'work' },
    { to: '/legal/approvals', key: 'approvals', group: 'work' },
    { to: '/legal/monitoring', key: 'monitoring', group: 'work' },

    // `also` is the same part seen from outside: what an adviser opens of their own engagement.
    { to: '/legal/advisors', also: '/legal/portal', key: 'advisors', group: 'advisors' },
    { to: '/legal/data-room', key: 'dataRoom', group: 'advisors' },

    { to: '/legal/workspace', key: 'workspace', group: 'assistant' },
    { to: '/legal/officer', key: 'officer', group: 'assistant' },

    { to: '/legal/settings', key: 'settings', group: 'settings' },
    { to: '/legal/guardrails', key: 'guardrails', group: 'settings' },
];

/**
 * The pages behind the first one of a part, by what its tabs call them, and by a second name where
 * the tab says it in fewer words than anybody would look for. The search finds them by both. What
 * each asks for stands with its route.
 */
export const PAGES_WITHIN = {
    '/legal/discovery/duties': ['legal.applies.oneTitle'],
    '/legal/tax-position/reconciliation': ['legal.trail.reconciliation', 'legal.taxWork.tabs.compare'],
    '/legal/tax-position/workings': ['legal.trail.workings', 'legal.taxWork.tabs.working'],
    '/legal/tax-position/alternatives': ['legal.taxWork.tabs.alternatives'],
    '/legal/other-taxes/withholding': ['legal.taxWork.tabs.withholding'],
    '/legal/tax-ledger/credits': ['legal.taxLedger.tabs.credits'],
    '/legal/tax-ledger/provisions': ['legal.taxLedger.tabs.provisions'],
    '/legal/tax-ledger/results': ['legal.taxLedger.tabs.results'],
    '/legal/tax-registrations/standing': ['legal.trail.taxStanding', 'legal.taxRegister.tabs.standing'],
    '/legal/tax-registrations/matters': ['legal.taxRegister.tabs.matters'],
    '/legal/filings/reports': ['legal.filing.tabs.reports'],
    '/legal/filings/adjustments': ['legal.filing.tabs.adjustments'],
    '/legal/filings/forms': ['legal.filing.tabs.forms'],
    '/legal/filings/taxonomies': ['legal.filing.tabs.taxonomies'],
    '/legal/filings/connections': ['legal.filing.tabs.connections'],
    '/legal/closing/people': ['legal.closing.tabs.people'],
    '/legal/documents/contracts': ['legal.contractText.title'],
    '/legal/industries/coverage': ['legal.industries.tabs.coverage'],
    '/legal/products/recalls': ['legal.products.tabs.recalls'],
    '/legal/products/reports': ['legal.products.tabs.reports'],
    '/legal/products/parties': ['legal.products.tabs.parties'],
    '/legal/cross-border/classifications': ['legal.trail.supplyKinds', 'legal.crossBorder.tabs.kinds'],
    '/legal/cross-border/by-country': ['legal.crossBorder.tabs.dealings', 'legal.crossBorder.traded.title'],
    '/legal/cross-border/presence': ['legal.crossBorder.tabs.presence'],
    '/legal/cross-border/related-parties': ['legal.crossBorder.tabs.parties'],
    '/legal/cross-border/agreements': ['legal.crossBorder.tabs.agreements'],
    '/legal/cross-border/transfer-pricing': ['legal.crossBorder.tabs.pricing'],
    '/legal/cross-border/treaties': ['legal.crossBorder.tabs.treaties'],
    '/legal/cross-border/entities': ['legal.crossBorder.tabs.entities'],
    '/legal/inbox/everybody': ['legal.everybody.title'],
    '/legal/approvals/outside': ['legal.trail.outside', 'legal.outside.tabs.outside'],
    '/legal/advisors/engagements': ['legal.adviser.tabs.engagements'],
    '/legal/workspace/reviews': ['legal.workspace.reviews.title', 'legal.workspace.tabs.reviews'],
    '/legal/workspace/history': ['legal.workspace.tabs.history', 'legal.trail.legalHistory'],
};

/**
 * The parts that need nothing from outside. The others say at the foot of their page what they do.
 * `CapabilityRegisterTest` holds this to the server's list.
 */
export const NEEDS_NOTHING = ['overview', 'inbox', 'approvals', 'settings'];

/**
 * The page an address belongs to: its own, or the list a record was opened from.
 *
 * Matched on whole segments, because `/legal/tax` is not a parent of `/legal/tax-position`.
 */
export function legalModuleAt(path) {
    const at = String(path ?? '').replace(/\/+$/, '');
    const isIn = (address) => at === address || (address !== '/legal' && at.startsWith(`${address}/`));

    return LEGAL_MODULES
        .filter(({ to, also }) => isIn(to) || (also !== undefined && isIn(also)))
        .sort((a, b) => b.to.length - a.to.length)[0] ?? null;
}

/**
 * What this reader can open, group by group, with the page they are on marked.
 *
 * @param {(address: string) => unknown} opens whether a page is one of theirs: `useOpenable`
 * @param {string} path
 * @param {string[]} resting the registers that are turned off for everything they can open, and are still read
 * @returns {Array<{key: string, to: string, current: boolean, pages: Array<{to: string, key: string, current: boolean, rests: boolean}>}>}
 */
export function legalNavigation(opens, path, resting = []) {
    const here = legalModuleAt(path);

    return LEGAL_GROUPS
        .map((key) => {
            const pages = LEGAL_MODULES
                .filter((module) => module.group === key && opens(module.to))
                .map((module) => ({ to: module.to, key: module.key, current: module === here, rests: resting.includes(module.key) }));

            return { key, to: pages[0]?.to ?? null, current: pages.some((page) => page.current), pages };
        })
        .filter((group) => group.pages.length > 0);
}

/**
 * Where the one entry of the main menu leads: the overview, or for somebody who may not open that the
 * first page of the center they may, as the tax settings are for whoever keeps those and nothing else
 * of it. Null for whoever may open none.
 */
export const wayIntoTheCenter = (opens) => legalNavigation(opens, '/legal')[0]?.to ?? null;
