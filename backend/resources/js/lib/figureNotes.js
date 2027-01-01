/*
 * What belongs beneath a group of figures: why some of them are missing, and what the estimated
 * ones rest on.
 *
 * Each sentence once, with the names of the figures it is about. The server sends its reason with
 * every figure, so a period with no exchange rate arrives as the same sentence four times over,
 * and printed four times it reads as four problems.
 */
import { basisText, isAvailable, isEstimate, isRange, unavailableText } from './metric.js';
import { formatList } from './format.js';

function sentenceFor(metric, { t, locale, basis }) {
    if (isEstimate(metric)) return basis && metric.basis ? basisText(metric, t, locale) : null;
    if (isRange(metric)) return t('metric.rangeNote');

    if (metric?.state === 'ok') return null;

    const why = unavailableText(metric, t, locale);

    // "Not available" already stands where the figure would be. Said again beneath it, it reads as a
    // reason that was meant to be here and is not.
    return why === t('metric.unavailable') ? null : why;
}

/**
 * @param {Array<{label: string, metric: object|null}>} figures
 * @param {{t: Function, locale: string, basis?: boolean}} reader `basis` asks for what each estimate rests on as well
 * @returns {Array<{text: string, labels: string[], all: boolean}>} `all` where it holds for every figure in the group
 */
export function figureNotes(figures, reader) {
    const said = new Map();

    for (const { label, metric } of figures) {
        const text = sentenceFor(metric, reader);

        if (text) said.set(text, [...(said.get(text) ?? []), label]);
    }

    return [...said].map(([text, labels]) => ({ text, labels, all: labels.length === figures.length }));
}

/**
 * Why figures are not known, as lines to read: each reason once, after the names it holds for. A page that already gives the
 * reason of one of its figures names that figure in `said`, and the same sentence is not repeated.
 *
 * @param {Array<{label: string, metric: object|null}>} figures
 * @param {{t: Function, locale: string}} reader
 * @param {Array<object|null>} said
 */
export function whyMissing(figures, { t, locale }, said = []) {
    const isMissing = (metric) => Boolean(metric) && !isAvailable(metric) && !isRange(metric);
    const told = new Set(said.filter(isMissing).map((metric) => unavailableText(metric, t, locale)));

    return figureNotes(figures.filter(({ metric }) => isMissing(metric)), { t, locale })
        .filter(({ text }) => !told.has(text))
        .map(({ text, labels }) => `${formatList([...new Set(labels)], locale)}: ${text}`);
}

/** How many reasons are written out for one figure, and how many rows are named beside each. */
const WRITTEN = 3;

/** The rows of a table that a sentence is true of, each distinct sentence once. */
function rowsBySentence(rows, { of, nameOf, sentence }) {
    const said = new Map();

    for (const row of rows) {
        const metric = of(row) ?? null;
        const text = metric && sentence(metric);
        if (!text) continue;

        const group = said.get(text) ?? { text, metric, rows: [] };
        group.rows.push(nameOf(row));
        said.set(text, group);
    }

    return [...said.values()];
}

/**
 * The same for figures that stand in the rows of a table, a ranking or a chart.
 *
 * A figure whose total is an estimate has one sentence, the total's, because it covers every row. Where
 * the total says nothing the rows are named, each beside its own reason: "2 of the 7 invoice lines" is
 * true of one row and of no other. Beyond the first few the rest are counted.
 *
 * @param {Array<{label: string, total?: object|null, of: (row: object) => object|null}>} figures
 * @param {Array<object>} rows
 * @param {{t: Function, locale: string, nameOf: (row: object) => string, missing?: boolean}} reader
 *   `missing` asks for the figures that are not there as well, for a place that leaves a gap and says no more
 * @returns {Array<{figures: string[], rows: string[], more: number, metric: object, text: string|null}>}
 *   `rows` is empty where it holds for all of them; `text` is null for the rows that are only counted
 */
export function rowNotes(figures, rows, { t, locale, nameOf, missing = false }) {
    const notes = [];

    const add = (label, note) => {
        const twin = notes.find((one) => note.text !== null && one.text === note.text && one.rows.join() === note.rows.join());

        if (twin) twin.figures.push(label);
        else notes.push({ figures: [label], ...note });
    };

    for (const { label, total = null, of } of figures) {
        const estimates = isEstimate(total)
            ? [{ text: basisText(total, t, locale), metric: total, rows: [] }]
            : rowsBySentence(rows, { of, nameOf, sentence: (metric) => (isEstimate(metric) ? basisText(metric, t, locale) : null) });
        const gaps = missing
            ? rowsBySentence(rows, { of, nameOf, sentence: (metric) => (metric.state === 'unavailable' ? unavailableText(metric, t, locale) : null) })
            : [];

        for (const groups of [estimates, gaps]) {
            for (const { text, metric, rows: named } of groups.slice(0, WRITTEN)) {
                const all = named.length === rows.length;
                add(label, { text, metric, rows: all ? [] : named.slice(0, WRITTEN), more: all ? 0 : Math.max(0, named.length - WRITTEN) });
            }

            const rest = groups.slice(WRITTEN);
            if (rest.length) add(label, { text: null, metric: rest[0].metric, rows: [], more: rest.reduce((sum, group) => sum + group.rows.length, 0) });
        }
    }

    return notes;
}

/**
 * How many columns a group of figures is laid out in where there is room for all of them.
 *
 * Up to five on one line; more than that in rows as even as they can be, so that seven are four and
 * three rather than five and two.
 */
export function figureColumns(count) {
    return count <= 5 ? Math.max(count, 1) : Math.ceil(count / Math.ceil(count / 5));
}

/**
 * Whom a reason is about, in as few names as say it: those it holds for, the first of them with the rest counted, or, where it holds for
 * nearly all, the few it does not hold for.
 *
 * @param {string[]} labels those it holds for
 * @param {string[]} all every label of the group
 * @param {number} most how many are named
 * @returns {{ but: boolean, names: string[], rest: number }}
 */
export function aboutWhom(labels, all, most = 3) {
    const names = [...new Set(labels)];
    const others = [...new Set(all)].filter((label) => !names.includes(label));

    if (names.length > most && others.length > 0 && others.length < most) return { but: true, names: others, rest: 0 };

    return { but: false, names: names.slice(0, most), rest: Math.max(0, names.length - most) };
}
