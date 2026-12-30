/*
 * What can be asked of the Chief of Staff, by the matter it is about, and the few that can be asked with one press. The server names every
 * way by its key and says whether it fits what the companies do; a way it names that is not known here stands under `other`, never nowhere.
 */
export const MATTERS = [
    { key: 'day', hue: 'petrol', ways: ['morning', 'end_of_the_day', 'plan_of_a_quarter'] },
    { key: 'money', hue: 'azure', ways: ['month_of_finance', 'pressure_on_cash', 'collecting', 'dear_month', 'missing_payout', 'investment'] },
    { key: 'trade', hue: 'violet', ways: ['falling_margin', 'keeping_subscribers', 'campaign_in_question', 'reorder', 'late_consignment'] },
    { key: 'law', hue: 'graphite', ways: ['compliance_health', 'contract', 'rules_of_a_product'] },
    { key: 'market', hue: 'sky', ways: ['launch', 'enter_a_market', 'move_of_a_rival'] },
    { key: 'systems', hue: 'teal', ways: ['quality_of_data', 'source_ended', 'dearer_cloud'] },
];
/** The examples in whole sentences, and the way each of them is about. */
export const EXAMPLES = { launch: 'launch', cash: 'pressure_on_cash', order: 'reorder' };

const lastIfNot = (one, other) => (one.fits === false) - (other.fits === false);

/** The matters that hold a way, with their ways in the order above. What does not fit the companies stands last in its matter. */
export function byMatter(ways) {
    const known = new Set(MATTERS.flatMap((one) => one.ways));
    const groups = MATTERS.map(({ key, hue, ways: keys }) => ({ key, hue, ways: keys.map((name) => ways.find((way) => way.key === name)).filter(Boolean) }));

    return [...groups, { key: 'other', hue: 'graphite', ways: ways.filter(({ key }) => !known.has(key)) }]
        .filter((group) => group.ways.length > 0).map((group) => ({ ...group, ways: [...group.ways].sort(lastIfNot) }));
}

/** One of each matter that fits and needs nothing said besides, those made for what the companies do before the rest; none that an example asks for. */
export function atOnce(ways, most = 4) {
    const taken = new Set(Object.values(EXAMPLES));
    const can = (way) => way.fits !== false && !taken.has(way.key) && !way.takes.some(({ needed, required }) => needed ?? required);

    return byMatter(ways).flatMap((group) => {
        const those = group.ways.filter(can);
        const first = those.find(({ fits }) => fits === true) ?? those[0];

        return first ? [{ ...first, hue: group.hue }] : [];
    }).sort((one, other) => (other.fits === true) - (one.fits === true)).slice(0, most);
}
