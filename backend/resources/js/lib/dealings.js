/*
 * Whom an entity dealt with, as its page shows it: which parts of the books the reader may open, the
 * figures beside the first, and where the records behind a line are.
 *
 * `say` is `{ t, tn, locale }` with the locale as a string.
 */
import { countryName } from './countries.js';
import { formatList } from './format.js';
import { inLocale } from './bilingual.js';
import { unavailableText } from './metric.js';

/** The parts that are cut by country, in the order a reader is shown them. */
export const MOVEMENTS = ['sales', 'received', 'paid'];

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

/** The records behind one line, out of the same books. */
export function linkBehind(part, row, company) {
    const about = MOVEMENTS.includes(part)
        ? { of: part === 'sales' ? 'sales' : 'payments', side: part === 'sales' ? undefined : part, country: row.country?.code ?? 'none' }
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
export function titleOf({ of, side, country }, entity, { t, locale }) {
    if (of === 'own_entities') {
        return t(`legal.crossBorder.dealing.behind.${side === 'bought' ? 'bought' : 'sold'}`, { who: inLocale(entity, 'name', locale) ?? t('legal.shared.entity') });
    }

    const what = of === 'payments' && side === 'paid' ? 'paid' : of === 'payments' ? 'received' : 'sales';
    if (country === 'none') return t(`legal.crossBorder.dealing.behindNowhere.${what}`);

    return country
        ? t(`legal.crossBorder.dealing.behind.${what}`, { country: countryName(country, locale) })
        : t(`legal.crossBorder.dealing.behindAll.${what}`);
}
