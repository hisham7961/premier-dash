/*
 * What a page will show once something is written on it, as the outline that lies under its first sentence (`components/ui/FirstShape.vue`).
 * Read from the address, because most pages say that nothing is there yet by one shared part that knows no more of them. A page that knows better
 * gives `shape` to `StateBlock`. What is not named here will show rows.
 */
const SHAPES = [
    ['rooms', /^\/workforce(\/(office|rooms.*|day|tower))?$/],
    ['reading', /skills\/review$/],
    ['days', /calendar|\/events$|deadlines|closing|monitoring|incidents|meetings|schedules|changes|\/history|\/log$|\/trail|audit|thresholds|watchlists|cases$|recalls/],
    ['columns', /budget|costs|money|forecast|treasury|load$|performance|quality$|health|brand-score|what-if|tax-ledger|other-taxes|reputation|capital|results$|targets|account-kinds/],
    ['matrix', /authority|tolerances|weights|comparisons|compare|coverage|rules|status|by-country|settings|presence|controls|guardrails|industries|accountability|skills|transfer-pricing/],
    ['cards', /portfolio|partners|brands|competitors|markets|initiatives|products|objectives|channels|expansion|projects|studio|advisors|marketing|academy|discovery|technology/],
    ['paper', /plans|papers|briefing|agreements|contracts|reports|documents|data-room|knowledge|lessons|memory|procedures|research|forms|governance|analyses|finds|portal/],
    ['links', /connect|integrations|matches|hangs-on|follows|organisation|consolidation|related-parties|entities|parties|messages|hosts|events|supply|pipeline|data$/],
    ['reading', /decisions|inbox|approvals|questions|correspondence|risks|matters|workspace|notifications|work$|ask$|assistant|officer/],
];

/** One record that is not here has no shape to promise. */
export const shapeOf = (path) => (/\/\d+$/.test(path) ? 'none' : SHAPES.find(([, of]) => of.test(path))?.[0] ?? 'rows');
