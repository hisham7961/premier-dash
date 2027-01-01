/*
 * What a statement about the company says, in the words of its reader. What stands in the `value` of each
 * section is written at the head of `Domain/Strategy/Profile/Section.php`.
 */
import { asWritten, inLocale } from '../bilingual.js';
import { countryName, languageName } from '../countries.js';
import { formatDate, formatFacts, formatList, formatNumber, quantityDecimals } from '../format.js';
import { decimalsOf, formatDecimal, formatPercent } from '../money.js';

/** The sections somebody writes in on these pages. Brands, offers and addresses have registers of their own. */
export const WRITTEN = ['identity', 'activities', 'markets', 'segments', 'channels', 'positioning', 'goals', 'limits', 'exclusions', 'operations'];

/** What no search may ever name, whoever says so. The server refuses it as well. */
export const NEVER_OUTSIDE = ['goals', 'limits', 'exclusions', 'operations'];

/** The register behind a section: where its rows are decided and entered. */
export const REGISTERS = {
    brands: { path: '/brands', page: '/strategy/brands' },
    offers: { path: '/offers', page: '/strategy/brands?tab=offers' },
    assets: { path: '/assets', page: '/strategy/assets' },
    aliases: { path: '/assets', page: '/strategy/assets' },
};

const LISTS = { segments: 'segments', channels: 'channels', exclusions: 'exclusions', positioning: 'positions', limits: 'limits', operations: 'operations' };

/** An amount at the places its currency has, however many the server wrote. */
export function amountOf(amount, currency, locale, { isWorkedOut = false } = {}) {
    const places = placesOf(currency), isSeen = Math.abs(Number(amount)) * 10 ** places >= 1;

    return `\u2066${formatDecimal(amount, { decimals: isWorkedOut && isSeen ? places : Math.max(places, decimalsOf(amount, 0)), locale })} ${currency}\u2069`;
}

/** How finely an amount in this currency is written. */
export function placesOf(currency) {
    try { return new Intl.NumberFormat('en', { style: 'currency', currency }).resolvedOptions().maximumFractionDigits; } catch { /* Not a code the browser knows. */ return 2; }
}

/** `limit:budget` or `position:price_level-12`: what kind of thing the statement is, where nothing is said in it. */
const kindIn = (key) => key?.split(':')[1]?.split('-')[0] ?? null;
const nameIn = (value, locale) => inLocale(value, 'name', locale) ?? value?.name_ar ?? null;
const shareIn = (share, locale) => formatPercent(share, { locale, decimals: Math.min(quantityDecimals(share), 1) });

function figureOf({ metric, value, currency, is_estimated: isEstimated }, { t, locale }) {
    const unit = { receipt_on_time_rate: 'percent', stock_cover_days: 'days', average_receipt_delay: 'days' }[metric];
    const number = formatNumber(value, { locale, decimals: Math.min(quantityDecimals(value), 1) });
    const written = currency ? amountOf(value, currency, locale) : unit === 'percent' ? shareIn(value, locale) : unit === 'days' ? t('strategy.know.says.days', { n: number }) : number;
    const said = t('strategy.know.says.figure', { name: t(`strategy.know.figures.${metric}`), value: written });

    return isEstimated ? t('strategy.know.says.estimated', { said }) : said;
}

function ofTheBooks(value, words) {
    const { t, locale } = words;
    if (value.kind === 'price_band' && value.figures) {
        const { low, middle, high, currency, products, of } = value.figures;

        return t(`strategy.know.says.${of ? 'bandInPart' : 'band'}`, { products: formatNumber(products, { locale }), of: of ? formatNumber(of, { locale }) : null, low: amountOf(low, currency, locale), middle: amountOf(middle, currency, locale), high: amountOf(high, currency, locale) });
    }
    if (value.items) return formatList(value.items.map(({ name, share }) => asWritten(share ? `${name} (${shareIn(share, locale)})` : name)), locale);

    return value.figures ? formatList(value.figures.map((one) => figureOf(one, words)), locale) : value.text;
}

function ofIdentity(key, value, { locale, nameOf }) {
    if (key === 'country') return countryName(value, locale);
    if (key === 'model') return formatList([...(value.codes ?? []).map((code) => nameOf('models', code)), value.text], locale);

    return typeof value === 'object' ? nameIn(value, locale) : value;
}

/** A price as the company itself publishes it. */
export const priceText = (value, market, { t, locale }) => (value?.price
    ? formatFacts([value.per ? t('strategy.know.says.per', { price: amountOf(value.price, value.currency, locale), per: asWritten(value.per) }) : amountOf(value.price, value.currency, locale), market ? countryName(market, locale) : null], locale)
    : null);

/** An address without what every address begins with, for a heading or a list. The link itself has the whole. */
export const shortAddress = (address) => address.replace(/^https?:\/\/(www\.)?/, '').replace(/\/$/, '');

export function periodText(period, { t, locale, nameOf }) {
    if (!period) return null;
    const unit = nameOf('periods', period.unit)?.toLocaleLowerCase(locale);

    return period.every === 1 ? t('strategy.know.says.everyOne', { unit }) : t('strategy.know.says.every', { n: formatNumber(period.every, { locale }), unit });
}

/** What the company is to a brand in one country, and whether a paper proves it. */
const roleText = (one, { t, locale, nameOf }) => formatFacts([
    nameOf('roles', one.role), one.country ? countryName(one.country, locale) : t('strategy.know.says.everywhere'), t(`strategy.know.says.${one.is_proven ? 'proven' : one.has_lapsed ? 'hasLapsed' : 'notProven'}`),
], locale);

function saidIn(section, key, value, market, words) {
    const { t, locale, nameOf } = words;
    const say = (one, more) => t(`strategy.know.says.${one}`, more);
    const rest = {
        markets: () => nameOf('market_states', value.state),
        positioning: () => (value.level ? nameOf('price_levels', value.level) : value.text),
        goals: () => nameIn(value, locale) ?? value.text,
        limits: () => (value.amount ? amountOf(value.amount, value.currency, locale) : value.level ? nameOf('risk_levels', value.level) : value.text),
        operations: () => ofTheBooks(value, words),
        offers: () => (key.startsWith('price:') ? priceText(value, market, words) : formatFacts([nameOf('offer_kinds', value.kind), value.pack, periodText(value.period, words), ...(value.published ?? []).map((one) => priceText(one, one.country, words))], locale)),
        brands: () => (value.roles?.length ? roleText(value.roles[0], words) : value.role ? nameOf('roles', value.role) : say('noRole')),
        assets: () => value.address ?? nameIn(value, locale),
        aliases: () => nameOf('asset_kinds', value.kind),
    }[section];

    return section === 'identity' ? ofIdentity(key, value, words) : rest ? rest() : nameIn(value, locale);
}

function notesOn(section, value, words) {
    const { t, locale, nameOf } = words;
    const say = (one, more) => t(`strategy.know.says.${one}`, more);

    return {
        goals: () => [nameIn(value, locale) ? value.text : null, value.by ? say('by', { day: formatDate(value.by, locale) }) : null, value.measure ? say('measure', { measure: asWritten(value.measure) }) : null, value.priority ? t(`strategy.know.priorities.${value.priority}`) : null],
        limits: () => [value.amount || value.level ? value.text : null],
        brands: () => (value.roles ?? []).slice(1).map((one) => roleText(one, words)),
        offers: () => [value.sku ? say('sku', { number: asWritten(value.sku) }) : null, value.gtin ? say('gtin', { number: asWritten(value.gtin) }) : null],
        assets: () => [nameIn(value, locale) ? nameOf('asset_kinds', value.kind) : null, nameOf('asset_roles', value.role), value.country ? countryName(value.country, locale) : null, value.language ? languageName(value.language, locale) : null, value.is_supported === false ? say('ownWord') : null],
    }[section]?.().filter(Boolean) ?? [];
}

function titleOf(section, key, value, { t, locale, nameOf }) {
    if (section === 'identity') return t(`strategy.know.identity.${key === 'identity:not-known' ? 'all' : key}`);
    if (key?.endsWith(':not-known')) return nameOf('sections', section);
    if (section === 'markets') return countryName(value?.country ?? kindIn(key), locale);
    if (section === 'offers' && key.startsWith('price:')) return t('strategy.know.says.price');
    if (['brands', 'offers', 'aliases'].includes(section)) return nameIn(value, locale);
    if (section === 'assets') return nameIn(value, locale) ?? nameOf('asset_kinds', value.kind);
    // What is sold to whom and through what is called by its kind, unless that is all there is to it.
    const kind = LISTS[section] ? nameOf(LISTS[section], value?.kind ?? kindIn(key)) : null;

    return kind !== null && kind !== nameIn(value, locale) ? kind : nameOf('sections', section);
}

/**
 * A statement in words: what it is about, what it says (null where nobody knows), and what else is in it.
 *
 * @param {{ section: string, key: string, value: unknown, market?: string|null }} statement
 * @param {{ t: Function, locale: string, nameOf: (list: string, code: string) => string|null }} words
 */
export function factWords({ section, key, value, market = null }, words) {
    const isKnown = value !== null && value !== undefined;

    return {
        title: titleOf(section, key, value, words) ?? words.nameOf('sections', section) ?? key,
        text: isKnown ? saidIn(section, key, value, market, words) || null : null,
        notes: isKnown ? notesOn(section, value, words) : [],
    };
}

/** Statements that contradict one another, each place once: `[{ place, facts }]`. */
export function sidesOf(facts) {
    const places = new Map();

    for (const fact of facts) {
        const place = [fact.section, fact.key, fact.market ?? ''].join('|');
        places.set(place, [...(places.get(place) ?? []), fact]);
    }

    return [...places].map(([place, held]) => ({ place, facts: held }));
}

/** The rows of one page beside what they have in common, in the order the server sent them. */
export function groupsOf(rows, by) {
    const groups = [];

    for (const row of rows) {
        const key = by === 'brand' ? row.brand?.id ?? null : row[by] ?? null;
        const last = groups.at(-1);
        if (last && last.key === key) last.rows.push(row);
        else groups.push({ key, rows: [row] });
    }

    return groups;
}
