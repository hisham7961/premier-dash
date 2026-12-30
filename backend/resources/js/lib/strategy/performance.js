/*
 * What each of several companies earned over the same days, and what it holds and owes at their end, each in the currency of its own books. A
 * company whose books stand in two accounts is told book by book. Nothing is added over companies, and no length on one scale holds two currencies.
 */
import { figureNotes } from '../figureNotes.js';
import { isAvailable } from '../metric.js';

export const FIGURES = ['ledger_revenue', 'net_profit', 'cash', 'receivables', 'payables'];
const numberOf = (metric) => (isAvailable(metric) ? Number(metric.value) : null);

/** A figure with what it was before, or nothing where the server has none of it. */
const told = (one, key) => {
    const of = one.figures?.[key];

    return of ? { metric: of.figure.metric, before: isAvailable(of.before) ? of.before : null, change: of.change ?? null } : null;
};

/** The books of a company: one, or each of those that are told apart. */
export function booksOf(one) {
    if (one.state !== 'told') return [];
    const names = [...new Set(FIGURES.flatMap((key) => one.figures[key].figure.parts.map(({ name }) => name)))];
    if (names.length === 0) return FIGURES.some((key) => isAvailable(one.figures[key].figure.metric)) ? [{ key: 'all', name: null, margin: one.net_margin, ...Object.fromEntries(FIGURES.map((key) => [key, told(one, key)])) }] : [];
    const part = (name, key) => one.figures[key].figure.parts.find((of) => of.name === name)?.metric ?? null;

    return names.map((name) => ({ key: name, name, margin: null, ...Object.fromEntries(FIGURES.map((key) => [key, { metric: part(name, key), before: null, change: null }])) }));
}

/** How much of what came in was left, as the part of a bar: a loss is as long as it eats of it. */
export function leftOf(book) {
    const [revenue, profit] = [numberOf(book.ledger_revenue?.metric), numberOf(book.net_profit?.metric)];
    if (revenue === null || profit === null || revenue <= 0) return null;

    return { isLoss: profit < 0, share: Math.min(100, (Math.abs(profit) / revenue) * 100) };
}

/** What is its own over what it owes, on one scale: the longer of the two is the whole. */
export function heldAndOwed(book) {
    const [cash, receivables, payables] = ['cash', 'receivables', 'payables'].map((key) => Math.max(0, numberOf(book[key]?.metric) ?? 0));
    const most = Math.max(cash + receivables, payables);

    return most > 0 ? Object.fromEntries(Object.entries({ cash, receivables, payables }).map(([key, value]) => [key, (value / most) * 100])) : null;
}

/** Why a figure of a company is missing, once, with the names of those it holds for. */
export function lacksOf(one, { label, t, locale }) {
    const all = [...FIGURES.map((key) => ({ label: label(key), metric: one.figures[key].figure.metric })), { label: label('net_margin'), metric: one.net_margin }];

    return figureNotes(all, { t, locale });
}
