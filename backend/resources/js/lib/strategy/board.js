/*
 * What the pages of the board share: the codes the server sends with the colour each is drawn in, where a thing
 * is read, and what of a decision goes back to the server when one part of it is written.
 */
import { asWritten, saidIn } from '../bilingual.js';
import { measuredOf } from './chances.js';

export const SEVERITIES = ['critical', 'high', 'medium', 'low'];
export const DECISION_STATES = ['open', 'draft', 'under_review', 'awaiting_approval', 'approved', 'rejected', 'deferred', 'in_progress', 'closed', 'reopened', 'outcome_measured'];
export const SESSION_STATES = ['asked', 'sitting', 'heard', 'failed'];
export const REQUEST_STATES = ['pending', 'approved', 'rejected', 'withdrawn', 'superseded'];

export const DECISION_TONES = {
    open: 'warning', draft: 'neutral', under_review: 'info', awaiting_approval: 'info', approved: 'positive', rejected: 'warning', deferred: 'neutral',
    in_progress: 'info', closed: 'neutral', reopened: 'warning', outcome_measured: 'neutral',
};
export const SESSION_TONES = { asked: 'info', sitting: 'info', heard: 'neutral', failed: 'danger' };
export const REQUEST_TONES = { pending: 'info', approved: 'positive', rejected: 'warning', withdrawn: 'neutral', superseded: 'neutral' };
export const VERSION_TONES = { draft: 'neutral', waiting: 'info', approved: 'positive', refused: 'warning', void: 'warning', replaced: 'neutral' };
export const OUTCOME_TONES = { as_expected: 'positive', better: 'positive', worse: 'warning' };
export const LESSON_TONES = { proposed: 'info', approved: 'positive', retired: 'neutral' };
export const CALIBRATION_TONES = { suggested: 'info', in_force: 'warning', dismissed: 'neutral', ended: 'neutral' };

/** Nothing waits any more on a question that was answered, whichever way. */
const SETTLED = ['approved', 'rejected', 'in_progress', 'closed', 'outcome_measured'];
export const isSettled = ({ state }) => SETTLED.includes(state);

export const decisionAt = (id) => `/strategy/decisions/${id}`;
export const requestAt = (id) => `/strategy/decisions/requests/${id}`;
export const sessionAt = (id) => `/strategy/war-room/${id}`;

/** The way of a decision. One that is open, put off or opened again stands at none of them. */
export const LIFE = ['draft', 'under_review', 'awaiting_approval', 'approved', 'in_progress', 'closed', 'outcome_measured'];

export function placeInLife({ state, began_on: began }) {
    if (state === 'rejected') return { at: 'awaiting_approval', stopped: true };
    if (state === 'closed' && !began) return null;

    return LIFE.includes(state) ? { at: state, stopped: false } : null;
}

export const isUnderWay = (session) => ['asked', 'sitting'].includes(session?.state);

/** While the board sits or somebody is asked, nothing is written on it. */
export const mayBeWritten = (one) => ['open', 'draft', 'under_review', 'reopened'].includes(one.state) && !one.sessions.some(isUnderWay);

/** What somebody wrote as one language of the record, in the direction it is written in. */
export const titleOf = (one, locale) => asWritten(saidIn(one.title, locale) ?? '');

/** Options as they go back: the one that changes nothing is added by the server every time. */
export const optionsToSend = (version) => (version?.options ?? []).filter((one) => !one.is_nothing).map(({ money_withheld: _held, ...one }) => one);

/** What the server calls the option nobody writes, in either language it writes a question in. */
const LEFT_AS_THEY_ARE = ['Leave things as they are', 'إبقاء الأمور كما هي'];

/** An answer of the board in which that option has its name in the words of the reader, unless somebody gave it another. */
export function saidToTheReader(answer, name) {
    if (Array.isArray(answer)) return answer.map((one) => saidToTheReader(one, name));
    if (answer === null || typeof answer !== 'object') return answer;
    const said = Object.fromEntries(Object.entries(answer).map(([key, value]) => [key, saidToTheReader(value, name)]));

    return answer.key === 'nothing' && LEFT_AS_THEY_ARE.includes(answer.name) ? { ...said, name } : said;
}

export const optionName = (version, key) => version?.options.find((one) => one.key === key)?.name ?? null;

/** A figure somebody is judged by: money with its currency, else a number with its unit. */
export function amountOf(value, { currency, unit } = {}, locale) {
    const said = measuredOf(value === '' ? null : value, currency, locale);

    // The sign the shares of a hundred beside it carry, and not a hyphen.
    const signed = said === null ? null : said.replace(/^([\u2066-\u2069\u200e]*)-/, '$1\u2212');

    return signed !== null && unit ? `${signed} ${asWritten(unit)}` : signed;
}

/** The weights a decision brings of its own, else those of the model, as shares of a hundred. */
export function sharesOf(weights) {
    const all = Object.values(weights).reduce((sum, one) => sum + Number(one), 0);

    return Object.fromEntries(Object.entries(weights).map(([key, one]) => [key, all === 0 ? null : (Number(one) / all) * 100]));
}

/** An address of the server as the requests of this page are written: behind the door of the company. */
export const behindTheDoor = (address) => address.replace(/^.*?\/strategy\/companies\/\d+/, '');

/** Acts that take no word and can be done from the list. Every other one is answered where the thing itself is read. */
export const AT_ONCE = ['take', 'start'];
