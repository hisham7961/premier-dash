/* Words and tones of what happened: the server sends every code with its sentence, and what stands here is only how it looks. */
import { formatDate, formatDateTime, formatNumber, quantityDecimals } from '../format.js';
import { decimalsOf, formatDecimal } from '../money.js';
import { inLanguage } from '../legalWords.js';

export const say = (one, locale) => (one ? inLanguage(locale, one.en, one.ar) : null);

export const SEVERITY = { info: 'neutral', notice: 'info', warning: 'warning', critical: 'danger' };
/** Of a turn and of a message alike: only what waits for a person is loud. */
export const STATE = { waiting: 'neutral', working: 'info', done: 'positive', not_for_us: 'neutral', held_back: 'warning', set_aside: 'danger', dropped: 'neutral' };
/** How grave, as the hue of a dot. */
export const HUE = { info: 'graphite', notice: 'sky', warning: 'amber', critical: 'coral' };
/** How an address stands, and what became of a message, as the hue of its mark. */
export const DOOR_HUE = { waits: 'amber', open: 'teal', paused: 'graphite', closed: 'graphite', none: 'graphite' };
export const MESSAGE_HUE = { waiting: 'sky', working: 'sky', done: 'teal', not_for_us: 'graphite', held_back: 'amber', set_aside: 'coral', dropped: 'graphite' };
/** Nothing came of it yet, or a person has to help. */
export const isUnsettled = (state) => ['waiting', 'working', 'held_back', 'set_aside'].includes(state.code);

/** No address waits, turned something away or went quiet, none is missing that could be made, and no message is set aside. */
export const isNothingInTheWay = (doors, aside) => aside === 0 && doors.every(({ hook, may }) => (hook ? hook.state.code !== 'waits' && !hook.is_quiet && hook.refused.every(({ times }) => times === 0) : true) && !may.includes('make'));

/** A fact of an event as a person reads it. A code has its words from the server, and stands as it is where it has none. */
export function factOf(fact, locale) {
    if (fact.words) return say(fact.words, locale);
    if (fact.kind === 'amount' && fact.currency) return `${formatDecimal(fact.value, { decimals: Math.max(fact.decimals, decimalsOf(String(fact.value).replace(/(\.\d*?)0+$/, '$1'), 0)), locale })} ${fact.currency}`;
    if (fact.kind === 'amount') return formatDecimal(fact.value, { decimals: quantityDecimals(fact.value), locale });
    if (fact.kind === 'count') return formatNumber(fact.value, { locale });
    if (fact.kind === 'day') return formatDate(fact.value, locale);
    if (fact.kind === 'moment') return formatDateTime(fact.value, locale);

    return String(fact.value);
}

/** The gravest among those who heard: what a list says of an event in one chip. */
const ORDER = ['set_aside', 'held_back', 'working', 'waiting', 'dropped', 'done'];
export const worstOf = (turns) => [...turns].sort((one, other) => ORDER.indexOf(one.state.code) - ORDER.indexOf(other.state.code))[0] ?? null;

/** What an event is about, in one line: the thing with its number. */
export const aboutOf = (event, locale) => (event.about === null ? null : [say(event.about, locale), event.about_key === null ? null : `\u2068${event.about_key}\u2069`].filter(Boolean).join(' '));
