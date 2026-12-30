/*
 * What the leading piece of a scenario draws, from the figures and the duties of its answer. Nothing is worked out for the
 * reader here: every figure that is written is one that was sent, and only where a bar begins is found by which of them
 * follow each other.
 */
import { inLanguage } from './legalRisk.js';
import { isAvailable } from './metric.js';
import { scenarioTables } from './scenarioTables.js';

const near = (a, b) => Math.abs(a - b) < 0.005 * Math.max(1, Math.abs(b) / 1000);

/**
 * The amounts beside the headline as bars on one scale. What the headline is made of stands end to end; what is taken from
 * something begins where that ends; the rest begins at nought. Nothing where they are not all known, in one currency and
 * over nought.
 *
 * @returns {Array<{key: string|number, name: string, note: string|null, metric: object, from: number, size: number, isKnown: boolean, isLead?: boolean}>} `isLead` is the headline itself, whose figure stands over the bars
 */
export function barsOf(answer, reader) {
    const { headline } = answer;
    const border = scenarioTables(answer, reader).find(({ key }) => key === 'border');
    const told = border
        ? border.rows.map(({ what, place, rate, amount }) => ({ name: what, note: [rate, border.columns.some(({ key }) => key === 'place') && place].filter(Boolean).join(' '), metric: amount }))
        : headline.beside.map((one) => ({ name: inLanguage(reader.locale, one.label, one.label_ar), note: null, metric: one.figure }));
    const all = [...told.map(({ metric }) => metric), ...(headline.figure ? [headline.figure] : [])];
    if (told.length === 0 || !all.every((metric) => isAvailable(metric) && Number(metric.value) >= 0 && metric.currency === all[0].currency)) return [];

    const whole = headline.figure ? Number(headline.figure.value) : null;
    const values = told.map(({ metric }) => Number(metric.value));
    /** How many of them, from the first, come to the headline. */
    const parts = whole === null ? 0 : values.findIndex((_, at) => at > 0 && near(values.slice(0, at + 1).reduce((sum, one) => sum + one, 0), whole)) + 1;
    const starts = [];
    values.forEach((value, at) => {
        if (at < parts) return void starts.push(at === 0 ? 0 : starts[at - 1] + values[at - 1]);
        const others = [...(whole === null || parts > 0 ? [] : [whole]), ...values.slice(0, at)];
        const follows = others.find((one) => values.some((sum, n) => n !== at && near(one + value, sum)));
        starts.push(follows ?? (values.length === 1 && whole !== null ? whole : 0));
    });

    /* What reaches the end of the way where one thing alone is taken: the answer itself is then the other bar. */
    const rows = values.length === 1 && whole !== null
        ? [{ name: inLanguage(reader.locale, headline.label, headline.label_ar), note: null, metric: headline.figure, isLead: true, from: 0, of: whole }]
        : [];
    const bars = [...rows, ...told.map((one, at) => ({ ...one, from: starts[at], of: values[at] }))];
    const end = Math.max(...bars.map(({ from, of }) => from + of));
    if (end <= 0) return [];

    return bars.map(({ from, of, ...one }, at) => ({ ...one, key: at, from: from / end, size: of / end, isKnown: one.metric.state === 'ok' }));
}

const SIDES = { only_first: 0, only_second: 1 };

/**
 * The duties of an answer as rows of beads: by subject, by place where there are several, and where two situations are set
 * beside each other by the one each falls on.
 *
 * @returns {Array<{key: string, name: string, beads: Array<{key: string, name: string, look: 'yes'|'unknown'|'no', says: string}>}>}
 */
export function dutiesDrawn(answer, catalogue, reader) {
    const { t, locale, placeOf } = reader;
    const called = (row) => inLanguage(locale, row.title, row.title_ar) ?? row.rule_key;
    const says = (look) => t(`legal.scenario.applies.${look}`);
    const [compared] = answer.comparisons;

    if (compared) {
        const name = (effect) => (effect in SIDES ? inLanguage(locale, compared.sides[SIDES[effect]].en, compared.sides[SIDES[effect]].ar) : t(effect === 'both' ? 'legal.scenario.side.same' : 'legal.scenario.applies.unknown'));

        return ['only_first', 'only_second', 'not_settled', 'both'].map((effect) => ({
            key: effect,
            name: name(effect),
            beads: compared.rows.filter((row) => row.effect === effect && (effect !== 'both' || row.kind !== 'rate')).map((row) => {
                const look = effect === 'not_settled' ? 'unknown' : 'yes';

                return { key: `${row.jurisdiction_id}-${row.rule_version_id}`, name: called(row), look, says: says(look) };
            }),
        })).filter(({ beads }) => beads.length > 0);
    }

    const written = answer.legal_impact.filter((entry) => entry.rule_version_id !== null);
    const byPlace = new Set(written.map(({ jurisdiction_id: place }) => place)).size > 1;
    const rows = new Map();
    for (const entry of written) {
        const key = byPlace ? entry.jurisdiction_id : entry.category;
        const subject = catalogue.meta.categories[entry.category];
        if (!rows.has(key)) rows.set(key, { key: String(key), name: byPlace ? placeOf(key) : inLanguage(locale, subject?.en, subject?.ar), beads: [] });
        rows.get(key).beads.push({ key: `${entry.jurisdiction_id}-${entry.rule_version_id}`, name: called(entry), look: entry.applies, says: says(entry.applies) });
    }
    const ORDER = ['yes', 'unknown', 'no'];

    return [...rows.values()].map((row) => ({ ...row, beads: row.beads.sort((a, b) => ORDER.indexOf(a.look) - ORDER.indexOf(b.look)) })).sort((a, b) => b.beads.length - a.beads.length);
}
