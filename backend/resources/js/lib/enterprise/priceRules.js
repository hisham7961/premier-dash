/* What a company says of its prices, set out by the store it holds in. Every figure is one of a rule; the counts are of the rules on the page. */

/** @returns {'proposed'|'holds'|'over'} the three states a reader tells apart */
export const standingOf = (one) => (['proposed', 'holds'].includes(one.state.value) ? one.state.value : 'over');

/**
 * A lane for every store something holds or waits in, those for every store first: how many least prices, and each difference that is meant at its share.
 * @returns {Array<{key: string, name: string|null, floors: number, asked: number, differs: Array<{id: number, percent: number, isAsked: boolean}>}>}
 */
export function byStore(rules) {
    const lanes = new Map();

    for (const one of rules) {
        const standing = standingOf(one);
        if (standing === 'over') continue;
        const key = one.store ? String(one.store.id) : '';
        if (!lanes.has(key)) lanes.set(key, { key, name: one.store?.name ?? null, floors: 0, asked: 0, differs: [] });
        const lane = lanes.get(key);
        if (one.percent !== null) lane.differs.push({ id: one.id, percent: Number(one.percent), isAsked: standing === 'proposed' });
        else lane[standing === 'proposed' ? 'asked' : 'floors'] += 1;
    }

    return [...lanes.values()].map((lane) => ({ ...lane, differs: [...lane.differs].sort((a, b) => a.percent - b.percent) })).sort((a, b) => Number(a.key !== '') - Number(b.key !== ''));
}

/** The end of the scale of what may differ: the next round five over the largest. */
export const reachOf = (lanes) => Math.max(5, Math.ceil(Math.max(0, ...lanes.flatMap(({ differs }) => differs.map(({ percent }) => percent))) / 5) * 5);

/** The one that holds and ends first from a day on, or null where none says a day. */
export const endsNext = (rules, today) => rules.filter((one) => standingOf(one) === 'holds' && one.until && one.until >= today).sort((a, b) => a.until.localeCompare(b.until))[0] ?? null;
