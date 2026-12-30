/*
 * What an answer of an adviser says besides its words: the hue of it, and the lines that hold for it. The register of their questions and the
 * page of one tell it alike.
 */
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';

/** What has to be answered first is to be watched. The two others are in order. */
export const hueOfVerdict = (verdict) => (verdict === 'queried' ? 'amber' : 'teal');

/** By whom it was signed, on whose word, and where it was given though nothing opened the record. */
export const standsBehind = (review, { t, locale }) => [
    review.signed_as && t('legal.adviser.signedAs', { as: asWritten(review.signed_as) }),
    review.vouched && t('legal.adviser.vouchedBy', { who: asWritten(review.vouched.by), date: formatDate(review.vouched.at, locale) }),
    inLocale(review.signed_before_vouching, 'text', locale),
    inLocale(review.given_outside, 'text', locale),
].filter(Boolean);
