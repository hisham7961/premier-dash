/*
 * What the drawings of a group's report are made of. Every amount is the server's own; what does not come to its totals is not drawn,
 * because a well or a band that does not add up would say something the report does not.
 */
import { inLocale } from './bilingual.js';
import { isAvailable } from './metric.js';

const amountOf = (metric) => (isAvailable(metric) ? Number(metric.value) : null);
const totalsOf = (report) => Object.fromEntries((report.totals ?? []).map((total) => [total.what.code, total]));
const linesOf = (report, section) => report.lines.filter((line) => line.section.code === section);
const sum = (list) => list.reduce((all, one) => all + Number(one.value), 0);

/** The largest few by their own names, and the rest of them as one. Null where one of them has no figure or runs the other way. */
function partsOf(lines, hue, { most, others, locale, key }) {
    const parts = lines.map((line) => ({ key: `${key}-${line.id}`, name: inLocale(line, 'label', locale), value: amountOf(line.amount), hue }));
    if (parts.some(({ value }) => value === null || value < 0)) return null;
    const drawn = parts.filter(({ value }) => value > 0).sort((a, b) => b.value - a.value);
    if (drawn.length <= most + 1) return drawn;

    return [...drawn.slice(0, most), { key: `${key}-rest`, name: others, value: sum(drawn.slice(most)), hue }];
}

/**
 * From what the companies sold to what is left for the owners of the group: what they sold each other leaves first, then the cost, the
 * expenses, and what belongs to other owners.
 *
 * @param {object} report as the server sends one
 * @param {{ say: Function, share: Function, words: object, locale: string }} how
 * @returns {object|null} what `Falls` takes
 */
export function fallsOfReport(report, { say, share, words, locale }) {
    const totals = totalsOf(report);
    const [income, result] = [amountOf(totals.income?.all), amountOf(totals.result?.all)];
    const inside = totals.income ? -(amountOf(totals.income.eliminations) ?? NaN) : NaN;
    const [ours, theirs] = report.owners ? [amountOf(report.owners.result.group), amountOf(report.owners.result.outside)] : [result, 0];
    if ([income, result, ours, theirs].includes(null) || !(inside >= 0) || !(income > 0) || !(ours > 0) || theirs < 0) return null;

    const [cost, spent] = [['cost_of_sales', 'amber', 2], ['expenses', 'coral', 4]].map(([section, hue, most]) => partsOf(linesOf(report, section), hue, { most, others: words.others, locale, key: section }));
    if (cost === null || spent === null) return null;

    const whole = income + inside;
    // What the two sides of matched dealings differ by is a line of the statement. Here it is drawn where it can be seen.
    const apart = linesOf(report, 'differences').reduce((all, line) => all + (amountOf(line.amount) ?? NaN), 0);
    const drops = [
        ...(inside > 0 ? [{ key: 'inside', name: words.inside, value: inside, hue: 'graphite' }] : []),
        ...cost, ...spent,
        ...(-apart > whole / 1000 ? [{ key: 'differences', name: words.differences, value: -apart, hue: 'graphite' }] : []),
        ...(theirs > 0 ? [{ key: 'theirs', name: words.theirs, value: theirs, hue: 'orchid' }] : []),
    ].map((one) => ({ ...one, say: say(one.value) }));
    if (drops.length === 0 || !(Math.abs(whole - sum(drops) - ours) <= whole / 500)) return null;

    const last = (keys) => drops.filter(({ key }) => keys.some((of) => key.startsWith(of))).at(-1)?.key ?? null;
    const gross = amountOf(totals.gross_profit?.all);

    return {
        total: whole,
        sources: [{ key: 'income', name: words.income, value: whole, say: say(whole), hue: 'violet' }],
        drops,
        marks: [
            { after: inside > 0 ? 'inside' : null, name: words.group, say: say(income) },
            ...(gross !== null && cost.length > 0 ? [{ after: last(['cost_of_sales']), name: words.gross, say: say(gross) }] : []),
            ...(theirs > 0 && spent.length > 0 ? [{ after: last(['expenses', 'differences']), name: words.result, say: say(result) }] : []),
        ],
        goal: { key: 'ours', name: report.owners ? words.ours : words.result, value: ours, say: say(ours), share: share((ours / whole) * 100), of: words.of, hue: 'violet' },
    };
}

/** What the group owns against what it owes and whose the rest is, as `Sides` takes them; null where the two do not agree. */
export function sidesOfReport(report, { words, locale }) {
    const { balance } = report.reconciliation ?? {};
    if (balance?.state.code !== 'agrees') return null;
    const worth = report.owners
        ? [['ours', words.ours, report.owners.net_worth.group, 'violet'], ['theirs', words.theirs, report.owners.net_worth.outside, 'orchid']]
        : [['worth', words.worth, balance.net_worth, 'violet']];
    const own = partsOf(linesOf(report, 'assets'), 'azure', { most: 4, others: words.others, locale, key: 'assets' });
    const owed = partsOf(linesOf(report, 'liabilities'), 'coral', { most: 2, others: words.others, locale, key: 'liabilities' });
    const rest = worth.map(([key, name, metric, hue]) => ({ key, name, value: amountOf(metric), hue }));
    if (own === null || owed === null || own.length === 0 || rest.some(({ value }) => value === null || value < 0)) return null;

    return [
        { key: 'owns', name: words.assets, total: balance.assets.value, items: own.map((one, n) => ({ ...one, hue: ['azure', 'sky', 'aqua', 'petrol', 'graphite'][n] })) },
        { key: 'owes', name: words.against, total: balance.assets.value, items: [...owed, ...rest.filter(({ value }) => value > 0)] },
    ];
}
