/*
 * Whom an entity dealt with and in what, as its page shows it: which parts of the books the reader may
 * open, the figures beside the first, where the records behind a line are, and what was sold and bought.
 *
 * `say` is `{ t, tn, locale }` with the locale as a string.
 */
import { countryName } from './countries.js';
import { figureNotes } from './figureNotes.js';
import { formatList } from './format.js';
import { inLocale, saidIn } from './bilingual.js';
import { unavailableText } from './metric.js';

/** The parts that are cut by country, in the order a reader is shown them. */
export const MOVEMENTS = ['sales', 'received', 'paid'];

/** Whom something was sold to. The last is everybody of whom Odoo does not say, on neither side. */
export const CUSTOMERS = ['business', 'individual', 'not_known'];

const PARTS = [...MOVEMENTS, 'own_entities'];

export const partsOpen = (parts) => PARTS.filter((part) => parts[part]?.is_open);

/** What this reader's role does not open, in one line, or null where it opens all of it. */
export function partsClosed(parts, { t, locale }) {
    const closed = PARTS.filter((part) => parts[part]?.is_open === false);

    return closed.length === 0 ? null : t('legal.crossBorder.dealing.withheld', {
        names: formatList(closed.map((part) => t(`legal.crossBorder.dealing.part.${part}`)), locale),
    });
}

/** Under a figure that is the least it can be. A span says as much by itself. */
const least = (known, { t }) => (known.at_least && known.amount.state === 'ok' ? t('legal.crossBorder.dealing.atLeast') : null);

/** The figures beside the first: what was paid each way across a border, and the largest single payments. */
export function stripOf(parts, lead, say) {
    const figure = (part, key, label) => ({
        key: `${part}-${key}`,
        label: say.t(`legal.crossBorder.dealing.strip.${label}`),
        metric: parts[part].why ?? parts[part][key].amount,
        note: parts[part].why ? null : least(parts[part][key], say),
    });
    // Where the first figure has already said why there is none, the same reason is not said again.
    const isOpen = (part) => parts[part]?.is_open && !(parts[part].why && parts[part].why.detail === parts[lead]?.why?.detail);

    return [
        ...(isOpen('received') && lead !== 'received' ? [figure('received', 'abroad', 'receivedAbroad')] : []),
        ...(isOpen('paid') && lead !== 'paid' ? [figure('paid', 'abroad', 'paidAbroad')] : []),
        // One reason holds for every figure of a part, so where there is one the first says it.
        ...(isOpen('received') && !parts.received.why ? [figure('received', 'largest', 'largestReceived'), figure('received', 'largest_in_cash', 'largestInCash')] : []),
        ...(isOpen('paid') && !parts.paid.why ? [figure('paid', 'largest', 'largestPaid')] : []),
    ];
}

/** What a line was added up from, counted. Of sales the invoices and the credit notes, which take money back and no sale. */
export function countedIn(part, cell, { tn, locale }) {
    const of = (what, count) => tn(`legal.crossBorder.dealing.${what}`, count);
    if (part !== 'sales') return of(['received', 'paid'].includes(part) ? 'payments' : 'documents', cell.documents);

    const credited = cell.documents - cell.invoices;

    return formatList([cell.invoices > 0 || credited === 0 ? of('invoices', cell.invoices) : null, credited > 0 ? of('creditNotes', credited) : null], locale);
}

/**
 * The records behind one line, out of the same books.
 *
 * @param {string} [customer] one of `CUSTOMERS`, where the line is of theirs alone
 */
export function linkBehind(part, row, company, customer) {
    const about = MOVEMENTS.includes(part)
        ? {
            of: part === 'sales' ? 'sales' : 'payments',
            side: part === 'sales' ? undefined : part,
            country: row.isEverywhere ? undefined : row.country?.code ?? 'none',
            state: row.state === undefined ? undefined : row.state ?? 'none',
            customer,
        }
        : { of: 'own_entities', side: part, other: row.entity.id };

    return { path: '/legal/cross-border/by-country/records', query: { ...about, ...(company ? { company } : {}) } };
}

/** Why an amount in one of these lines is missing, each reason once. */
export function missingAmounts(rows, { t, locale }) {
    const reasons = rows.flatMap((row) => [...MOVEMENTS, 'sold', 'bought'].map((part) => row[part]?.amount))
        .filter((amount) => amount?.state === 'unavailable')
        .map((amount) => unavailableText(amount, t, locale));

    return [...new Set(reasons)];
}

/** What a list of records is of, as its page is titled. */
export function titleOf({ of, side, country, state, customer }, entity, { t, locale }) {
    if (of === 'own_entities') {
        return t(`legal.crossBorder.dealing.behind.${side === 'bought' ? 'bought' : 'sold'}`, { who: inLocale(entity, 'name', locale) ?? t('legal.shared.entity') });
    }

    if (state || customer) {
        const what = t(customer ? `legal.crossBorder.dealing.soldTo.${customer}` : 'legal.crossBorder.dealing.sales');
        const where = country && country !== 'none' ? countryName(country, locale) : null;

        if (state === 'none') return t('legal.crossBorder.dealing.soldNoState', { what, where: where ?? t('legal.crossBorder.dealing.everywhere') });
        if (state) return t('legal.crossBorder.dealing.soldIn', { what, where: formatList([state, where], locale) });

        return where ? t('legal.crossBorder.dealing.soldIn', { what, where }) : country === 'none' ? t('legal.crossBorder.dealing.soldNowhere', { what }) : what;
    }

    const what = of === 'payments' && side === 'paid' ? 'paid' : of === 'payments' ? 'received' : 'sales';
    if (country === 'none') return t(`legal.crossBorder.dealing.behindNowhere.${what}`);

    return country
        ? t(`legal.crossBorder.dealing.behind.${what}`, { country: countryName(country, locale) })
        : t(`legal.crossBorder.dealing.behindAll.${what}`);
}

const lineNames = (lines, { locale }) => formatList(lines.map((line) => saidIn(line.called, locale)), locale);

/**
 * Why none of what was sold and bought can be told, or null where some of it can: one reason that holds
 * for all of it, or that this reader's role opens none of it.
 */
export function whyNothingIsTraded(lines, { t, locale }) {
    const open = lines.filter((line) => line.is_open);
    const reasons = new Set(open.map(({ amount }) => (amount.state === 'unavailable' ? unavailableText(amount, t, locale) : null)));

    return open.length === 0 ? t('legal.crossBorder.traded.closed') : reasons.size === 1 ? [...reasons][0] : null;
}

/** What stands beneath some lines of it: why a figure is missing, each reason once, and what is not open to this reader. */
export function tradedNotes(lines, say) {
    const missing = lines.filter(({ amount }) => amount?.state === 'unavailable')
        .map((line) => ({ label: saidIn(line.called, say.locale), metric: line.amount }));
    // A part is closed with the line it is a part of, which says so for both.
    const closed = lines.filter((line) => line.is_open === false && !line.is_part);

    return [
        ...figureNotes(missing, say).map(({ labels, text }) => say.t('legal.crossBorder.traded.about', { name: formatList(labels, say.locale), what: text })),
        ...(closed.length > 0 ? [say.t('legal.crossBorder.dealing.withheld', { names: lineNames(closed, say) })] : []),
    ];
}

/** The lines that have no figure, by the reason they have none: `[{ text, names, toDo, path }]`, each reason once with what would settle it. */
export function linesWithoutFigure(lines, { t, locale }) {
    const by = Map.groupBy(lines.filter(({ amount }) => amount?.state === 'unavailable'), ({ amount, to_do: toDo }) => JSON.stringify([unavailableText(amount, t, locale), saidIn(toDo, locale)]));

    return [...by].map(([key, some]) => {
        const [text, toDo] = JSON.parse(key);

        return { text, toDo, path: some[0].to_do?.path ?? null, names: lineNames(some, { locale }) };
    });
}

/** The least and the most an amount can be, as shares of `most`, for a bar. Null where it has no length: no figure, or one below nought. */
export function reachOf(metric, most) {
    if (!metric || !(most > 0)) return null;
    const [low, high] = metric.state === 'range' ? [Number(metric.low), Number(metric.high)] : [Number(metric.value), Number(metric.value)];
    if (metric.state === 'unavailable' || !Number.isFinite(high) || high <= 0) return null;

    return { low: Math.max(0, low) / most, high: high / most };
}

/** The longest of several amounts, to draw them against each other. Amounts in several currencies are not drawn. */
export function longestOf(metrics) {
    const known = metrics.filter((metric) => metric && metric.state !== 'unavailable');
    if (new Set(known.map(({ currency }) => currency)).size !== 1) return 0;

    return Math.max(0, ...known.map(({ state, value, high }) => Number(state === 'range' ? high : value)));
}

/** Sales by category as rows: each category, then the smaller ones together, then what is filed under none. */
export const categoryRows = ({ rows, others, none }, { t, tn }) => [
    ...rows.map(({ category, amount }) => ({ id: `in ${category}`, called: { en: category }, amount })),
    ...(others ? [{ id: 'others', called: { en: tn('legal.crossBorder.traded.otherCategories', others.count) }, amount: others.amount }] : []),
    ...(none ? [{ id: 'none', called: { en: t('legal.crossBorder.traded.noCategory') }, amount: none.amount, to_do: none.to_do }] : []),
];
