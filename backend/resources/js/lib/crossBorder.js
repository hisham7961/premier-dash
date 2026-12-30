/*
 * What was recorded about business across borders and what the rules made of it, in words.
 *
 * `say` is `{ t, tn, locale }` with the locale as a string.
 */
import { inLocale } from './bilingual.js';
import { countryName } from './countries.js';
import { formatNumber } from './format.js';
import { plainDecimal } from './legalProducts.js';

export const DIRECTIONS = ['export', 'import', 'domestic', 'between_other_countries', 'undetermined'];
export const SUPPLY_KINDS = ['goods', 'service', 'electronically_supplied'];
export const DATA_CATEGORIES = ['personal', 'sensitive_personal', 'not_personal'];
export const PRESENCE_KINDS = ['office', 'warehouse', 'factory', 'retail_outlet', 'project_site', 'personnel', 'agent', 'server'];
export const PARTY_BASES = ['common_ownership', 'control', 'common_key_management', 'group_membership'];
export const PARTY_FACTS = ['tax_residency', 'beneficial_owner'];
export const FLOWS = ['sold', 'bought', 'received', 'paid'];
export const PAYMENT_KINDS = ['dividend', 'interest', 'royalty', 'service_fee'];
export const RELIEF_METHODS = ['credit', 'exemption'];
export const PRICING_METHODS = ['comparable_uncontrolled_price', 'resale_price', 'cost_plus', 'transactional_net_margin', 'profit_split', 'other'];
export const PRICING_TONES = { draft: 'warning', approved: 'positive', superseded: 'neutral' };
export const COVERAGE_TONES = { none_on_record: 'neutral', recorded_and_not_in_force: 'warning', in_force: 'positive' };
export const VERSION_TONES = { draft: 'neutral', verified: 'warning', active: 'positive', superseded: 'neutral', withdrawn: 'neutral' };
export const LINK_TONES = { requested: 'warning', in_force: 'positive', revoked: 'neutral' };

/** Where it goes says nothing about whether anything is wrong: only an open question has a tone. */
export const directionTone = (direction) => (direction === 'undetermined' ? 'warning' : 'neutral');

const YES_NO = ['customer_is_a_business', 'has_premises', 'agent_concludes_contracts', 'recipient_is_beneficial_owner'];
const WORDED = { supply_kind: 'moves', data_category: 'data', presence_kind: 'presence.kind', payment_kind: 'payment' };

/** One recorded value, or null where nobody recorded one. */
export function valueText(field, value, { t, locale }) {
    if (value === null || value === undefined || value === '') return null;
    if (YES_NO.includes(field)) return t(value ? 'legal.crossBorder.yes' : 'legal.crossBorder.no');
    if (field in WORDED) return t(`legal.crossBorder.${WORDED[field]}.${value}`);
    if (field.endsWith('_country')) return countryName(value, locale);
    if (field.endsWith('_percent')) return `${plainDecimal(String(value))}%`;

    return formatNumber(value, { locale });
}

const WANTS_CARE = ['prohibited', 'restricted'];

/** What an answer came to. Where a supply is taxed is a country, and the rest are words. */
export function outcomeText({ question, outcome, jurisdiction }, { t, locale }) {
    if (outcome === null || outcome === undefined) return null;
    if (question === 'place_of_supply') return jurisdiction && jurisdiction.code === outcome && locale === 'ar' ? jurisdiction.name_ar ?? jurisdiction.name : countryName(outcome, locale);

    return t(`legal.crossBorder.answer.outcome.${outcome}`);
}

/** What an adviser concluded, in the words of the question it answers. */
export function conclusionText(question, says, { t }) {
    return t(question === 'permanent_establishment'
        ? `legal.crossBorder.presence.conclusion.${says}`
        : `legal.crossBorder.answer.conclusion.${question}.${says}`);
}

/** An answer is never green: a rule that applies is information, and one that does not is not a clearance. */
export function answerTone({ status, outcome }) {
    if (status === 'determined') return WANTS_CARE.includes(outcome) ? 'danger' : 'info';

    return 'warning';
}

/** "From Kuwait to Oman", as much of it as is known. */
export function routeText({ dispatch_country: from, destination_country: to, supplier_country: supplier, customer_country: customer }, { t, locale }) {
    const name = (code) => countryName(code, locale);

    if (from && to) return t('legal.crossBorder.supply.fromTo', { from: name(from), to: name(to) });
    if (from) return t('legal.crossBorder.supply.fromOnly', { from: name(from) });
    if (supplier && customer) return t('legal.crossBorder.supply.parties', { from: name(supplier), to: name(customer) });

    return null;
}

/** The same way as `WayMark` draws it: which end is named, and whether its direction is settled. */
export const wayOf = ({ direction, countries: { dispatch_country: from, destination_country: to, supplier_country: supplier, customer_country: customer } }) => ({
    from: Boolean(from ?? supplier), to: Boolean(to ?? customer), sure: direction !== 'undetermined',
});

/** What has not been recorded, by its name on this page. */
export const missingText = (fields, { t, locale }) => (fields.length === 0
    ? null
    : t('legal.crossBorder.supply.missing', { names: fields.map((field) => t(`legal.crossBorder.field.${field}`)).join(locale === 'ar' ? '، ' : ', ') }));

/** Why a list out of an entity's books is not all there is, as the server says it, or null where it is. */
export const ofItsBooks = (meta, { t, locale }) => (meta?.books_are_whole === false
    ? inLocale(meta.books, 'said', locale) ?? t('legal.crossBorder.supply.booksPartial')
    : null);

/**
 * What stands for a count where an entity has no books to count in: the reason, as a figure that is not
 * there. Null where it has some. Nothing found in books that do not exist is not nought.
 */
export const withoutBooks = (meta) => (meta?.books?.are_there === false
    ? { state: 'unavailable', value: null, detail: meta.books.said, detail_ar: meta.books.said_ar }
    : null);

/** `{ amount, currency, decimals }` as `MoneyText` and `FigureValue` take it. */
export const asFigure = (money) => (money ? { state: 'ok', value: money.amount, currency: money.currency, decimals: money.decimals } : null);

/** A figure of a pricing file in the unit it was measured in: `22%`, `1.5 KWD`. */
export function measured(value, unit) {
    if (value === null || value === undefined) return null;
    const plain = plainDecimal(value);

    return ['%', 'percent'].includes(String(unit ?? '').trim().toLowerCase()) ? `${plain}%` : [plain, unit].filter(Boolean).join(' ');
}

/** What is known about a related party, in one line. */
export const partyFactText = (fact, { t, locale }) => (fact.kind === 'tax_residency'
    ? t('legal.crossBorder.party.fact.tax_residency', { place: countryName(fact.country_code, locale) })
    : t(`legal.crossBorder.party.fact.${fact.holds ? 'beneficial_owner' : 'not_beneficial_owner'}`));
