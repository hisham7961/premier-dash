/*
 * What the page of a result makes of the answer of the server: which figure leads, which stand beside what they were before, what is not
 * known with its reason once, and which table can be drawn. Nothing is worked out: what is drawn are the values as they came.
 */
import { inOneLine, saidIn } from '../bilingual.js';
import { formatDate } from '../format.js';

const BEFORE = '.before';
const isKnown = (one) => one !== null && one !== undefined && one.value !== null && one.value !== undefined && !one.unknown;
const HUES = [[/receivable|expense|outflow|cost|overdue|unclassified/, 'coral'], [/cash|inflow|opening|closing/, 'azure'], [/revenue|sales|profit|margin|order_value|contribution/, 'violet'], [/stock|qty|quantity|product/, 'amber'], [/customer|people/, 'orchid']];
/** The hue of the matter a figure or a column is about. */
export const hueOf = (key) => HUES.find(([about]) => about.test(String(key)))?.[1] ?? 'sky';

/** The known figures in their order, each with what it was before; and those that are not known, by their reason. */
export function figuresOf(result) {
    const within = (one, key) => result.figures.find((other) => other.part === one.part && other.key === key) ?? null;
    const first = result.figures.filter(({ key }) => !key.endsWith(BEFORE));
    const alone = result.figures.filter((one) => one.key.endsWith(BEFORE) && !within(one, one.key.slice(0, -BEFORE.length)));
    const all = [...first, ...alone].map((one) => ({ ...one, id: `${one.part}-${one.key}`, hue: hueOf(one.key), was: one.key.endsWith(BEFORE) ? null : within(one, one.key + BEFORE) }));

    return { known: all.filter(isKnown), unknown: all.filter((one) => !isKnown(one)) };
}

/** What is urgent, or where two answers differ, is never said behind a count. */
export const wantsAWord = ({ key, severity }) => severity === 'urgent' || String(key).startsWith('disagree');

/** The lines of the answer that say more than one of the figures: the server makes the others of a figure, its day and what it was before. */
export function linesOf(result, known) {
    const told = known.map(({ label }) => `${label?.en}:`);

    return result.answer.filter(({ text }) => !told.some((name) => text?.startsWith(name)));
}

/** One column of one table, as rows of `{ key, name, value }`: of the figure that leads where a table holds it, else the first that can stand on one scale. */
export function drawnOf(result, leading = null) {
    const all = result.tables.flatMap((table) => table.columns.filter(({ kind }) => kind === 'figure').flatMap((column) => {
        const [names] = table.columns;
        const rows = table.rows.map((row, at) => ({ key: `${at}`, called: row[names.key], at: row[column.key] }));
        const known = rows.filter(({ at }) => isKnown(at));
        const scales = new Set(known.map(({ at }) => `${at.unit} ${at.currency}`));
        if (known.length < 2 || scales.size !== 1 || !['money', 'count'].includes(known[0].at.unit) || known.every(({ at }) => Number(at.value) === 0) || !['day', 'text'].includes(names.kind)) return [];
        if (names.kind === 'text' && known.some(({ at }) => Number(at.value) < 0)) return [];

        return [{ table, column, isTime: names.kind === 'day', unit: known[0].at.unit, currency: known[0].at.currency, isUnsure: known.every(({ at }) => at.estimated), hue: hueOf(column.key), rows: names.kind === 'day' ? rows : [...known].sort((one, other) => Number(other.at.value) - Number(one.at.value)) }];
    }));

    return all.find(({ column }) => column.key === leading?.key) ?? all[0] ?? null;
}

/** A column of nothing but the currency each amount of its row carries already. */
const isSaidByAmounts = (table, { key, kind }) => kind === 'text' && table.rows.some((row) => row[key]) && table.rows.every((row) => !row[key] || Object.values(row).some((one) => isKnown(one) && one.currency === row[key]));

/**
 * A table without the columns nobody knows a row of or that only repeat a currency, and those columns by their reason.
 * With the word for it, a column whose every known figure is `estimated` says so once in its head and no more in its rows.
 */
export function tableOf(table, locale, reasons = [], estimated = null) {
    const guessed = new Set(estimated === null || table.rows.length < 2 ? [] : table.columns.filter(({ key, kind }) => kind === 'figure' && table.rows.some((row) => isKnown(row[key])) && table.rows.every((row) => !isKnown(row[key]) || row[key].estimated)).map(({ key }) => key));
    const gone = table.rows.length < 2 ? [] : table.columns.filter(({ key, kind }) => kind === 'figure' && table.rows.every((row) => row[key] && typeof row[key] === 'object' && !isKnown(row[key])));
    const said = (code) => { const why = reasons.find(({ key }) => key === code)?.why; return why ? saidIn({ en: why.text, ar: why.text_ar }, locale) : ''; };
    const columns = table.columns.filter((one) => !gone.includes(one) && !isSaidByAmounts(table, one)).map(({ key, label, kind }, at) => ({
        key, kind, label: guessed.has(key) ? inOneLine([saidIn(label, locale), estimated], locale) : saidIn(label, locale), primary: at === 0, prose: kind === 'text', numeric: kind === 'figure', sentence: kind === 'figure', nothing: (row) => row[key] === null || row[key] === undefined || row[key] === '',
    }));

    return { id: table.id, title: saidIn(table.title, locale), columns, gone: [...Map.groupBy(gone, ({ key }) => table.rows[0][key].unknown)].map(([code, ones]) => ({ why: said(code), names: ones.map(({ label }) => saidIn(label, locale)) })), rows: table.rows.map((row, at) => ({ ...row, ...Object.fromEntries([...guessed].filter((key) => row[key]).map((key) => [key, { ...row[key], estimated: false }])), __row: at })) };
}

/**
 * Each reason once, with the names it holds for; a reason no figure has is said of the part it is about. The day a name would hold for stands
 * once behind all of them (`when`) where they agree on it, on several too (one figure asked for by two parts), else behind the name itself.
 * `asOf` is the word before a day.
 */
export function untoldIn(result, unknown, locale, asOf) {
    const by = new Map();
    const add = (why, name, on = null) => { if (!why) return; const names = by.get(why) ?? new Map(); if (name) names.set(name, new Set([...(names.get(name) ?? []), ...(on ? [on] : [])])); by.set(why, names); };
    const words = (why) => (why ? saidIn({ en: why.text, ar: why.text_ar }, locale) : null);
    const said = (days) => (days.size > 0 ? `${asOf} ${inOneLine([...days].sort().map((day) => formatDate(day, locale)), locale)}` : null);
    unknown.forEach(({ said: why, label, as_of: on }) => add(words(why), saidIn(label, locale), on));
    result.unknown.forEach(({ why, part }) => { if (!by.has(words(why))) add(words(why), saidIn(result.parts?.find(({ key }) => key === part)?.title, locale)); });

    return [...by].map(([why, names]) => {
        const whens = [...names.values()].map(said), isOne = new Set(whens).size === 1;

        return { why, names: isOne ? [...names.keys()] : [...names.keys()].map((name, at) => inOneLine([name, whens[at]], locale)), when: isOne ? whens[0] : null };
    });
}
