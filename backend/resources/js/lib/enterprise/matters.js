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
 * where nothing of its rows can be drawn but how many they are. `waits` is a table whose rows, or those of one state or tone, stand on
 * the block of lime by name, with `signal` as their figure; `needs` a part of sentences that waits although its name says it is read. `row` is a table of which a single row is told by its figures, and
 * `last` names parts that say only that nothing was found, or a single row whose figures the opening told: they follow what is read.
 * `within` says which figure lies in which, `{ part: whole }`; `begins` names the figure of today a line of the days to come starts from; `hues` gives a figure a colour of its own where a neighbour has taken the one of its matter; `quiet` names figures that are told in small and never as a block, for the drawing shows them already;
 * `currencies` one with a currency to a row, of which the figures `of` stand beside each other; `isApart` where the second figure of a currency is in no sum of the first and is never drawn inside it.
 */
export const OPENINGS = {
    'tower.alerts': { lead: 'open', signal: 'critical', waits: { of: 'alerts', said: 'critical', says: ['why'] }, drawn: { kind: 'of', tiles: ['high', 'nobody', 'put_off'] } },
    'tower.targets': { lead: 'good', signal: 'bad', waits: { of: 'results', said: 'behind', says: ['due', 'who'] }, drawn: { kind: 'targets', of: 'results', now: 'actual', goal: 'wanted', from: 'baseline', soon: 'forecast', other: 'figures' } },
    'tower.health': { needs: 'to_know', drawn: { kind: 'rose', of: 'dimensions', other: 'dimensions' } },
    'tower.risks': { asks: 'grave', bands: { of: 'by_area', parts: ['critical', 'high', 'medium'], whole: 'all' } },
    'tower.chances': { isFirst: true },
    'tower.report': { register: 'now', days: 'since', isFirst: true, says: ['why'] },
    'integrations.connected': { lead: 'well', signal: 'to_do', waits: { of: 'to_do' }, drawn: { kind: 'weave', of: 'connected', by: 'area', state: 'state', tiles: ['gaps', 'unknown', 'silent'], other: 'figures' } },
    'integrations.sources_today': { lead: 'old', signal: 'never', waits: { of: 'sources', said: 'never', says: [] }, drawn: { kind: 'parts', tiles: ['answering', 'old', 'never'] } },
    'data.figure_origin': { isChosenFrom: true },
    'data.trust': { lead: 'below', drawn: { kind: 'among', of: 'matrix' } },
    'marketing.budget': { needs: 'says', signal: 'left', within: { by_now: 'planned' } },
    'marketing.campaigns': { waits: { of: 'changed' }, points: { across: 'ad_spend', up: 'platform_roas' } },
    'marketing.claims': { drawn: 'figures' },
    'marketing.creatives': { waits: { of: 'tired', tone: 'watch', says: ['often', 'clicks', 'cost'] } },
    'marketing.funnel': { lead: 'store_order_count', drawn: { kind: 'way', of: ['ads', 'site'] }, isFigures: true },
    // Where it cannot be said yet the sentence that says so is the answer, and what may be asked instead stands beside it.
    'marketing.scaling': { isSaidFirst: 'advice' },
    'marketing.seasons': { register: 'coming', days: 'from' },
    'marketing.customers': { lead: 'new', drawn: { kind: 'parts', tiles: ['new', 'again'] } },
    'commerce.audit': { lead: 'open', signal: 'wrong', waits: { of: 'findings', tone: 'act', name: 'about', says: ['stores', 'why', 'worth'] }, beside: ['to_finance', 'to_commerce'], drawn: { table: 'findings', by: 'worth', most: 6 } },
    'commerce.catalogue': { lead: 'whole', quiet: ['listed'], waits: { of: 'gap_articles' }, drawn: 'gaps' },
    'commerce.channels': { bands: { of: 'taken_by_costs', parts: ['goods', 'marketplace_fee', 'payment_fee', 'delivery', 'way_back', 'dispute'], whole: 'kept', share: 'share', note: 'unknown' } },
    'commerce.customers': { drawn: { kind: 'among', tile: 'store_new_customers' } },
    'commerce.customer_360': { isChosenFrom: true },
    'commerce.marketplaces': { lead: 'settled', drawn: { kind: 'steps', of: 'fee_kinds', by: 'amount', to: 'settled', other: 'figures' } },
    'commerce.order_360': { isChosenFrom: true },
    'commerce.prices': { drawn: { kind: 'among', tile: 'apart' } },
    'commerce.product_360': { isChosenFrom: true },
    'commerce.products': { drawn: 'articles' },
    'treasury.payment_360': { isChosenFrom: true },
    'treasury.ahead': { begins: 'opening' },
    'treasury.committed': { register: 'by_kind', asks: 'commitments', says: ['who', 'amount', 'day'], bands: { of: 'by_kind', parts: ['late', 'this_month', 'next_month', 'later', 'no_day'], also: ['currency'], isOwn: true } },
    'treasury.outlook': { drawn: { kind: 'targets', of: 'outlooks', now: 'seen', goal: 'planned_whole', isPast: true }, waits: { of: 'outlooks', tone: 'watch', says: ['against_plan'] } },
    'treasury.position': { isApart: true, waits: { of: 'companies', tone: 'act', name: 'enough' } },
    'treasury.payouts': { lead: 'payouts_coming', drawn: { kind: 'cut', of: 'ageing', other: 'figures' }, beside: ['settled'] },
    'treasury.movements': { lead: 'bank_net', drawn: { kind: 'sum', plus: ['received'], less: ['paid_from_bank'], other: 'figures' } },
    'treasury.refunds': { needs: 'look_at', signal: 'disputes_waiting', drawn: { kind: 'count', tile: 'payment_refunds' } },
    'treasury.currencies': { currencies: 'by_currency', of: ['owned', 'owed'] },
    'treasury.plan': { row: 'plans', lead: 'actual', beside: ['planned', 'committed', 'free'], waits: { of: 'plans', tone: 'watch', says: ['standing', 'difference'] }, drawn: { kind: 'targets', of: 'plans', now: 'actual', goal: 'planned', isPast: true, other: 'figures' } },
    'treasury.fees': { drawn: { kind: 'sum', of: 'costs', by: 'amount', counted: 'counted', other: 'costs' } },
    'treasury.leaks': { lead: 'settled', waits: { of: 'one_by_one', said: 'nobody', says: ['exposure'] }, drawn: { kind: 'cut', of: 'by_age', other: 'by_age' } },
    'treasury.working_capital': { drawn: { kind: 'sum', of: 'rests', by: 'amount', plus: ['stock', 'customers'], less: ['suppliers'], other: 'rests' }, turn: { lead: 'cycle', plus: ['stock_days', 'customer_days'], less: ['supplier_days'] } },
    'supply.overview': { lead: 'late', drawn: { kind: 'among', within: 'ordered', other: 'figures' } },
    'supply.buying': { lead: 'dearer', drawn: 'figures' },
    'supply.consignments': { lead: 'on_the_way', beside: ['added'], drawn: { kind: 'along', of: 'consignments', day: 'expected_in', unless: 'arrived_on', stands: 'stages.on_the_way', other: 'costs' } },
    'supply.delivery': { drawn: { kind: 'cut', of: 'carriers', by: 'parcels', other: 'carriers' } },
    'supply.lots': { drawn: { kind: 'cut', of: 'days', whole: 'all', other: 'days' } },
    'supply.returns': { drawn: 'reasons' },
    'supply.stores': { lead: 'on_hand', quiet: ['stores'], beside: ['free', 'value'], drawn: { kind: 'bands', of: 'stores', parts: ['free', 'reserved', 'damaged'], whole: 'on_hand', other: 'stores' } },
    'supply.suppliers': { lead: 'in_time', quiet: ['n'], beside: ['late'], drawn: { table: 'suppliers', by: 'missing', most: 6 } },
    'supply.agreements': { drawn: { kind: 'along', of: 'due', day: 'day', name: 'kind', other: 'figures' } },
    'technology.projects': { lead: 'uptime', drawn: { kind: 'stands', of: 'projects' } },
    'technology.clouds': { lead: 'cost', waits: { of: 'idle', says: ['seems', 'a_month'] } },
    'technology.interfaces': { quiet: ['failed'], drawn: 'interfaces' },
    'technology.licences': { lead: 'seats_used', drawn: { kind: 'among', within: 'seats', other: 'figures' } },
    'technology.services': { lead: 'uptime', beside: ['down', 'watched'], hues: { errors: 'amber' }, quiet: ['services'], drawn: { kind: 'along', of: 'incidents', other: 'percent' } },
    'excellence.process': { drawn: 'map' },
    'excellence.plans': { row: 'plans', lead: 'actual', beside: ['planned', 'committed', 'free'], waits: { of: 'plans', tone: 'watch', says: ['standing', 'difference'] }, drawn: { kind: 'targets', of: 'plans', now: 'actual', goal: 'planned', isPast: true, other: 'figures' } },
    'excellence.value': { drawn: { kind: 'worth', of: 'costs' } },
    'excellence.improvements': { register: 'improvements', asks: 'ideas', says: ['cause'], isCounted: true, drawn: { kind: 'cut', of: 'stages', whole: 'improvements' } },
    'excellence.hangs_on': { lead: 'most_by_one', quiet: ['things'], waits: { of: 'weak', says: ['share'] }, drawn: { table: 'things', by: 'share', says: 'share_of', isOfHundred: true, most: 8 } },
    'excellence.continuity': { lead: 'never_tried', signal: 'without', waits: { of: 'without' }, drawn: { kind: 'among', of: 'plans' } },
    'excellence.procedures': { lead: 'in_force', signal: 'waiting', waits: { of: 'procedures', said: 'waiting', says: ['kind', 'owner'] }, drawn: { kind: 'parts', tiles: ['in_force', 'waiting', 'draft'] } },
    'excellence.capacity': { row: 'seats', lead: 'seats_used', quiet: ['used'], drawn: { kind: 'among', within: 'seats', other: 'figures' }, last: ['seats', 'could_be_moved'] },
    'excellence.unused': { waits: { of: 'unused', says: ['why', 'unused'] } },
    'excellence.recurring': { register: 'renewals', drawn: { kind: 'along', of: 'renewals', day: 'renews' }, last: ['by_service'] },
    'excellence.twice': { row: 'steps_twice', lead: 'times', drawn: 'figures', last: ['tools_twice', 'payments_twice'] },
    'excellence.today': { register: 'processes', drawn: { kind: 'targets', of: 'processes', now: 'open', goal: 'cases', most: 6 } },
    'excellence.holdups': { register: 'holdups', by: 'share', isCounted: false, waits: { of: 'waiting_now', says: ['after', 'open', 'usual_since'] } },
};

/** Tables whose rows are worked through one by one: words to read, and not figures to hold against each other. */
export const READ_ONE_BY_ONE = ['tower.alerts/alerts', 'commerce.audit/findings', 'data.trust/matrix', 'data.figures/figures'];
/** Of these a phone shows the names alone, and a name opens what is said of it in the place of the list: a hundred and forty-eight meanings under each other are read by nobody. */
export const NAMES_ON_A_PHONE = ['data.figures/figures'];
