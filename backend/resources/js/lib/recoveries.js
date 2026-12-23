/*
 * What the pages of account recovery share: how each state looks, and how long something takes in
 * words. The words of a state, of a step and of a reason come from the server, in both languages.
 */
import { inLanguage } from './legalWords.js';

const TONES = {
    waiting: 'warning',
    ready: 'info',
    issued: 'info',
    begun: 'info',
    finished: 'positive',
    withdrawn: 'neutral',
    contested: 'danger',
    refused: 'neutral',
    expired: 'neutral',
};

export const toneOf = (state) => TONES[state?.code] ?? 'neutral';

/** One of the server's words, `{ code, en, ar }`, in the reader's language. */
export const word = (one, locale) => inLanguage(locale, one?.en, one?.ar) ?? '';

/** A number of minutes as somebody would say it: in hours where it comes to whole ones. */
export const lengthOf = (minutes, tn) => (minutes % 60 === 0 ? tn('recovery.hours', minutes / 60) : tn('recovery.minutes', minutes));
