/*
 * Several companies beside one another, and what each would use capital for, as `reports5/group-server.md`
 * describes the answers. A row about one company always leads into that company and names it in its address.
 */
import { formatBucket } from '../format.js';
import { inLocale } from '../bilingual.js';
import { isAvailable } from '../metric.js';

export const ACTS = ['start', 'grow', 'go_on', 'adjust', 'stop'];
export const SUBJECTS = ['company', 'market', 'product', 'brand', 'place', 'equipment', 'people', 'other'];
export const OPTION_STATES = ['open', 'draft', 'asked', 'withdrawn', 'went_ahead', 'turned_down'];
export const TIES = ['depends_on', 'conflicts', 'same_investment', 'instead_of', 'helps'];
export const KINDS = ['selection', 'comparison', 'scenario', 'collaboration'];
export const ABOUT = ['supply', 'market', 'distribution', 'service', 'stock', 'people', 'brand', 'funding', 'other'];
export const EVERY = ['once', 'month', 'year'];
export const CRITERIA = ['worth', 'worst_case', 'payback', 'certainty', 'law'];
/** What the figures of a case are called with the feasibility engine, and what each is measured in. */
export const CASE_FIGURES = [['net_cash', 'net_cash', 'money'], ['npv', 'npv', 'money'], ['payback', 'payback_months', 'decimal'], ['return_on_investment', 'roi', 'percent']];

const STATE_TONES = {
    asked: 'warning', went_ahead: 'positive', turned_down: 'neutral', withdrawn: 'neutral', draft: 'neutral',
    proposed: 'warning', under_review: 'warning', agreed: 'info', running: 'positive',
};
const PLACE_TONES = { fits: 'positive', too_much: 'danger', blocked: 'danger', not_beside: 'danger', waits_for: 'warning', waits_in_a_circle: 'warning', need_not_known: 'warning' };
export const toneOf = (state) => STATE_TONES[state] ?? 'neutral';
export const placeTone = (state) => PLACE_TONES[state] ?? 'neutral';
/** The word for how an option stands. Without a sum there is nothing it could fit into. */
export const placeWord = (state, available) => `strategy.group.laid.states.${state === 'fits' && !available ? 'free' : state}`;

/** What a company is called in an answer about several: `scope.companies` of it. */
export const callsBy = (scope, locale) => (id) => inLocale((scope?.companies ?? []).find((one) => one.id === Number(id)), 'name', locale);

/** A page of one company out of a view of several: the address names the company, or it would open on another. */
export function pageOf(path, company) {
    const [address, asked = ''] = path.split('?');

    return { path: address, query: { ...Object.fromEntries(new URLSearchParams(asked)), entity: String(company) } };
}

export const optionAt = ({ id, company_id: company }) => pageOf(`/strategy/capital-options/${id}`, company);

/** Whether a line over several companies has anything about this one: a value, a figure, or one for each of its books. */
export const isTold = ({ fact }) => fact !== null && ((fact.value ?? null) !== null || isAvailable(fact.figure?.metric) || (fact.figure?.parts ?? []).length > 0);

/** What an owner asks for first. The other lines follow in the order the server sends them. */
const FIRST = ['plans.health', 'guard.incidents', 'board.decisions', 'group.capital', 'chances.open', 'plans.late', 'presence.score'];
export const inOrder = (lines) => {
    const place = ({ key }) => (FIRST.findIndex((one) => key.startsWith(one)) + 1) || FIRST.length + 1;

    return [...lines].sort((one, other) => place(one) - place(other));
};

/** `2026-09` or a first day as a month in words. */
export const monthOf = (month, locale) => (month ? formatBucket(month.length === 7 ? `${month}-01` : month, 'month', locale, { long: true }) : null);

/* The days several companies are compared over. They have to be over for each of them, so none of these holds today. */
export const SPANS = ['year', 'quarter', 'month', 'own'];
const isDay = (one) => /^\d{4}-\d{2}-\d{2}$/.test(one ?? '');
const dayOf = (date) => date.toISOString().slice(0, 10);

/** Whole months before this one. Twelve of them is what the server takes by itself. */
export function wholeMonths(count, now = new Date()) {
    const [year, month] = [now.getUTCFullYear(), now.getUTCMonth()];

    return { from: dayOf(new Date(Date.UTC(year, month - count, 1))), to: dayOf(new Date(Date.UTC(year, month, 0))) };
}

export function daysIn(query, now = new Date()) {
    if (query.span === 'quarter') return wholeMonths(3, now);
    if (query.span === 'month') return wholeMonths(1, now);

    return query.span === 'own' && isDay(query.from) && isDay(query.to) ? { from: query.from, to: query.to } : {};
}

/* An order of options stands in the address, so that it can be sent to whoever decides. It writes nothing down. */
export function laidIn(query) {
    if (!/^[A-Z]{3}$/.test(query.laid ?? '')) return null;
    const weighed = String(query.weights ?? '').split(',');
    const isWeighed = weighed.length === CRITERIA.length && weighed.every((one) => /^\d{1,3}(\.\d{1,2})?$/.test(one));

    return {
        currency: query.laid,
        ...(/^\d{1,15}(\.\d{1,6})?$/.test(query.available ?? '') ? { available: query.available } : {}),
        ...(isWeighed ? { weights: Object.fromEntries(CRITERIA.map((key, index) => [key, weighed[index]])) } : {}),
    };
}

export const laidOut = ({ currency, available, weights }) => ({
    laid: currency, available: available ?? undefined,
    weights: weights && Object.keys(weights).length > 0 ? CRITERIA.map((key) => weights[key] ?? '0').join(',') : undefined,
});

/** What a form about weights sends: the five of them, or none where nobody touched them. */
export const weightsOf = (body) => {
    const said = Object.fromEntries(CRITERIA.map((key) => [key, body[`weight_${key}`]]).filter(([, value]) => value !== undefined && value !== null));

    return Object.keys(said).length === 0 ? null : Object.fromEntries(CRITERIA.map((key) => [key, said[key] ?? '0']));
};

/** One name for one thing somebody writes, so that sending it a second time after a lost answer writes it once. */
export function newKey() {
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;

    return [...bytes].map((one) => one.toString(16).padStart(2, '0')).join('').replace(/^(.{8})(.{4})(.{4})(.{4})(.{12})$/, '$1-$2-$3-$4-$5');
}
