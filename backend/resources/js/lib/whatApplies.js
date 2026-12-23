/*
 * What a page says about the answers the rules gave, from the counts the server sends.
 */
import { formatDateTime } from './format.js';

/** Every answer but the one a page leads with, in the order that asks for attention first. */
export const OTHER_ANSWERS = ['unknown', 'exempt', 'no'];

export const ANSWER_TONES = { yes: 'info', exempt: 'positive', no: 'neutral', unknown: 'warning' };

/**
 * When a company was last gone through. One nobody has gone through says that, and one whose last
 * time broke off says so beside the last that did not: the counts are from that one.
 */
export function goneThrough(pass, { t, locale }) {
    if (!pass) return t('legal.applies.notYet');

    const last = pass.finished_at ? formatDateTime(pass.finished_at, locale) : null;
    if (['failed', 'refused'].includes(pass.state.code)) {
        return last ? t('legal.applies.brokeOffAfter', { when: last }) : t('legal.applies.brokeOff');
    }

    return last ?? t('legal.applies.goingThrough');
}

/** Nothing is known of a company nobody has gone through to the end, so its noughts are not counts. */
export const isGoneThrough = (pass) => Boolean(pass?.finished_at);
