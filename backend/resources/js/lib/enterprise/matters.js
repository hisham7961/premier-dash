/*
 * What a figure of the centre is about, as the colour it is told in, and what leads where the server's first figure is not
 * what a reader came for.
 *
 * Violet is what was sold and what it left, azure is money in hand or on its way in, coral what is spent, owed, late or lost,
 * orchid people, teal what runs and is in order, amber goods, sky what is outside. A figure is known by its key; one that
 * nobody named takes teal, the colour of the centre.
 */
const MATTERS = [
    ['sky', /way$|^way|transit|customs|_days$|^median|^usual|^mostly|until_|days$|first_try/],
    ['coral', /late|spend|cost|fee|lost|expired|wrong|critical|tied|refund|given|risk|^down|failed|dearer|paid_from|errors|cancel|return|under|missing|unused|taken|billed|churn|removals|crashes|could_save|outside|restricted|damaged|a_month|dispute|^below|^added|^back$|charged|^to_do$|^bad$|^high$|waiting/],
    ['orchid', /customer|people|seats|subscriber|employee|again|^cases|nobody|requests|trials/],
    ['azure', /received|settled|collected|handed|^free|opening|cash|bank|recovered|payout|cod_|captured|closing/],
    ['violet', /sales|claimed|sold|^left|leaves|leaving|profit|monthly|yearly|price|margin|kept|worth|commerce|finance|needed|there_is|unclaimed/],
    ['amber', /piece|stock|goods|article|lot|stores|listed|on_hand|left_over|runs_out|soon|landed|live|no_day|value|open|installs/],
];
const OTHERS = ['teal', 'azure', 'violet', 'amber'];

/** The colour a figure is told in; `taken` are those its neighbours have already, for no two pieces beside each other share one. */
export function hueOfFigure(key, taken = []) {
    const own = MATTERS.find(([, pattern]) => pattern.test(key))?.[0] ?? 'teal';

    return taken.includes(own) ? OTHERS.find((hue) => !taken.includes(hue)) ?? own : own;
}

/**
 * How a view opens where the order of its figures does not say it by itself. `lead` is the figure that leads, `signal` the one that
 * waits for somebody, `drawn` the part it is drawn from: the key of a part, `figures` for the figures beside each other, `percent`
 * for itself, `none`. `register` is a table that opens a page,
 * drawn by one of its columns, and `asks` one whose first rows wait for somebody; `isCounted`
 * where nothing of its rows can be drawn but how many they are. `row` is a table of which a single row is told by its figures, and
 * `currencies` one with a currency to a row, of which the figures `of` stand beside each other.
 */
export const OPENINGS = {
    'tower.alerts': { lead: 'open', signal: 'critical', drawn: 'figures' },
    'tower.targets': { lead: 'good', signal: 'bad', drawn: 'figures' },
    'tower.health': { drawn: 'dimensions' },
    'tower.risks': { asks: 'grave' },
    'integrations.connected': { lead: 'well', signal: 'to_do', drawn: 'figures' },
    'integrations.sources_today': { lead: 'old', signal: 'never', drawn: 'figures' },
    'marketing.claims': { drawn: 'figures' },
    'marketing.funnel': { register: 'site' },
    'marketing.seasons': { register: 'coming', days: 'from' },
    'marketing.customers': { drawn: 'countries' },
    'commerce.catalogue': { lead: 'whole', drawn: 'gaps' },
    'commerce.customers': { drawn: 'groups' },
    'commerce.prices': { drawn: 'figures' },
    'commerce.products': { drawn: 'articles' },
    'treasury.committed': { register: 'commitments', asks: 'commitments', isCounted: true },
    'treasury.currencies': { currencies: 'by_currency', of: ['owned', 'owed'] },
    'treasury.plan': { row: 'plans', lead: 'actual', beside: ['planned', 'committed', 'free'], drawn: 'figures' },
    'treasury.fees': { drawn: 'costs' },
    'treasury.leaks': { lead: 'settled', drawn: 'by_age' },
    'treasury.working_capital': { drawn: 'rests' },
    'supply.overview': { lead: 'late', drawn: 'figures' },
    'supply.buying': { lead: 'dearer', drawn: 'figures' },
    'supply.consignments': { lead: 'added', drawn: 'costs' },
    'supply.delivery': { drawn: 'carriers' },
    'supply.lots': { drawn: 'days' },
    'supply.returns': { drawn: 'reasons' },
    'supply.stores': { lead: 'on_hand', drawn: 'stores' },
    'supply.suppliers': { lead: 'in_time', drawn: 'percent' },
    'technology.clouds': { lead: 'cost' },
    'technology.interfaces': { drawn: 'interfaces' },
    'technology.licences': { lead: 'seats', drawn: 'figures' },
    'technology.services': { lead: 'uptime', signal: 'down', drawn: 'percent' },
    'excellence.process': { drawn: 'map' },
    'excellence.plans': { row: 'plans', lead: 'actual', beside: ['planned', 'committed', 'free'], drawn: 'figures' },
    'excellence.improvements': { register: 'ideas', asks: 'ideas', isCounted: true },
    'excellence.capacity': { row: 'seats', lead: 'seats', beside: ['unused', 'used'], drawn: 'figures' },
    'excellence.twice': { row: 'steps_twice', lead: 'times', drawn: 'figures' },
    'excellence.today': { register: 'processes' },
    'excellence.holdups': { register: 'holdups', by: 'share', isCounted: false },
};

/** Tables whose rows are worked through one by one: words to read, and not figures to hold against each other. */
export const READ_ONE_BY_ONE = ['tower.alerts/alerts', 'commerce.audit/findings', 'data.trust/matrix', 'data.figures/figures'];
