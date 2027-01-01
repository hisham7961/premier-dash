/*
 * The public presence in the words of its reader. What the server names itself arrives as `{ value, label }`;
 * here is what stands around those names. A figure that was not shown is told as unknown and never as nought.
 */
import { decimalsOf, formatPercent } from '../money.js';
import { formatDate, formatNumber, quantityDecimals } from '../format.js';
import { inLocale } from '../bilingual.js';
import { sentenceOf } from './words.js';

export const NATURE_TONES = { fact: 'neutral', possible_issue: 'warning', question: 'info' };
export const STRENGTH_TONES = { strong: 'positive', moderate: 'info', weak: 'neutral' };
export const RECORD_TONES = { open: 'info', cleared: 'positive', set_aside: 'neutral', looked_at: 'positive', proposed: 'info', taken: 'info', done: 'positive', dropped: 'neutral', past: 'neutral' };
export const SEVERITIES = ['critical', 'high', 'medium', 'low'];
/** The mark of how severe something is: coral stops people, amber costs, the others can wait. */
export const SEVERITY_HUES = { critical: 'coral', high: 'amber', medium: 'sky', low: 'graphite' };
export const FORMATS = ['video', 'short_video', 'picture', 'article', 'text', 'unknown'];
export const TOPICS = ['how_to', 'offer', 'launch', 'answer', 'behind', 'customers', 'other'];
export const PAGE_KINDS = ['home', 'product', 'catalogue', 'offers', 'policy', 'help', 'other'];
export const MENTION_KINDS = ['article', 'review', 'video', 'shop', 'directory', 'other'];
export const ISSUES = ['looks_like_our_site', 'uses_our_name', 'price_far_below', 'unknown_seller', 'concern'];

const OPENED = ['read', 'unchanged'];

/** How the last look at a place went: a tone and the key of its word. Before the first look there is neither good nor bad. */
export function lookOf({ state }) {
    if (state === null || state === undefined) return { key: 'never', tone: 'neutral' };
    if (OPENED.includes(state)) return { key: 'opened', tone: 'positive' };
    if (['gone', 'failed'].includes(state)) return { key: state, tone: 'danger' };

    return { key: 'closed', tone: 'warning' };
}

export const labelOf = (one, locale) => sentenceOf(one?.label ?? null, locale);

/** How much a piece of advice weighs, in a word: it names those that weigh as much, and a name carries no figure. */
export const priorityWord = (n, t, locale) => ([1, 2, 3].includes(Number(n)) ? t(`strategy.know.priorities.${n}`) : t('strategy.presence.advice.priority', { n: formatNumber(n, { locale }) }));

/** What something of the profile is called. One that is not named for this reader is not told by its key either. */
export const calledOf = (keys, called, locale) => (keys ?? []).map((key) => inLocale(called?.[key], 'name', locale)).filter(Boolean);

/** The list of the server as `TablePager` reads it. */
export const pagerOf = (meta) => (meta && meta.pages > 1 ? { page: meta.page, last_page: meta.pages, total: meta.total, per_page: 50 } : null);

/** A figure that was shown or brought. An amount arrives with the places of its currency and keeps them. */
export function figureOf({ value, currency }, locale) {
    if (value === null || value === undefined) return null;

    return currency
        ? `${formatNumber(value, { locale, decimals: decimalsOf(value, 0) })} ${currency}`
        : formatNumber(value, { locale, decimals: Math.min(quantityDecimals(value), 2) });
}

export const percentOf = (value, locale) => (value === null || value === undefined ? null : formatPercent(String(value), { locale, decimals: 0 }));

/** Seconds as a person waits them; under a tenth of one the thousandths are told. */
export const waitOf = (ms, t, locale) => (ms === null || ms === undefined ? null : ms < 100
    ? t('strategy.presence.wait.ms', { n: formatNumber(ms, { locale }) })
    : t('strategy.presence.wait.s', { n: formatNumber(ms / 1000, { locale, decimals: ms < 10_000 ? 2 : 1 }) }));

export const weightOf = (bytes, t, locale) => (bytes === null || bytes === undefined ? null : bytes < 1_000_000
    ? t('strategy.presence.weight.kb', { n: formatNumber(bytes / 1000, { locale, decimals: bytes < 10_000 ? 1 : 0 }) })
    : t('strategy.presence.weight.mb', { n: formatNumber(bytes / 1_000_000, { locale, decimals: 1 }) }));

/** What a page does not say of itself, as keys with a count where there is one. Nothing is claimed of a page that was not read. */
export function lacksOf(build) {
    if (!build) return [];

    return [
        build.may_be_listed === false && { key: 'hidden' },
        !build.description && { key: 'description' },
        !build.heading && { key: 'heading' },
        build.names_its_language === false && { key: 'language' },
        build.fits_small_screens === false && { key: 'phones' },
        build.images_without_words > 0 && { key: 'images', n: build.images_without_words },
        build.fields_without_label > 0 && { key: 'fields', n: build.fields_without_label },
        build.links_without_words > 0 && { key: 'links', n: build.links_without_words },
    ].filter(Boolean);
}

/** `{ how_to: 6, offer: 1 }` as the names with their counts, the most first. */
export const countsOf = (counts, name, locale) => Object.entries(counts ?? {}).sort(([, one], [, other]) => other - one).map(([key, n]) => `${name(key)} ${formatNumber(n, { locale })}`);

/** Which parts were known. Two of one weight can stand in for one another at the same coverage. */
const partsOf = (point) => [...(point.known ?? [])].sort().join();

/**
 * The points of a score that may stand on one line: those since the method or what was known last changed.
 * Beside one another the others are listed, each with a mark where it began to be worked out otherwise.
 */
export function stretchesOf(points) {
    const listed = points.map((one, at) => {
        const before = points[at - 1];

        return { ...one, breaks: before === undefined ? null : before.model_version !== one.model_version ? 'method' : before.coverage !== one.coverage || partsOf(before) !== partsOf(one) ? 'coverage' : null };
    });
    const from = listed.findLastIndex((one) => one.breaks !== null);

    return { listed, line: listed.slice(Math.max(from, 0)).filter(({ value }) => value !== null) };
}

export const dayOf = (value, locale) => (value ? formatDate(value, locale) : null);

/** A rating with its scale and with how many gave it. How many is part of it: without that, it says so. */
export function ratingOf(rating, { t, tn, locale }) {
    if (!rating) return null;
    const words = { value: formatNumber(rating.value, { locale, decimals: Math.min(quantityDecimals(rating.value), 2) }), of: formatNumber(rating.of ?? 5, { locale }) };

    return rating.count === null || rating.of === null
        ? t('strategy.presence.mentions.ratedOpen', words)
        : tn('strategy.presence.mentions.rated', rating.count, { ...words, n: formatNumber(rating.count, { locale }) });
}
