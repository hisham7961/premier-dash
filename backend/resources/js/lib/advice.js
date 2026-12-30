/*
 * How what passes between the business and an adviser is put into words and colours. A colour only
 * ever repeats the word beside it.
 */
import { formatDate, formatDateRange, formatDateTime } from './format.js';
import { inLocale } from './bilingual.js';
import { inOneLine, periodName } from './legalDuty.js';

export const ENGAGEMENT_TONES = { standing: 'positive', not_begun: 'info', ended: 'neutral', revoked: 'neutral' };
export const INVITATION_TONES = { open: 'info', accepted: 'neutral', expired: 'warning', withdrawn: 'neutral', ended: 'warning' };
export const REQUEST_TONES = { open: 'warning', answered: 'info', closed: 'neutral', withdrawn: 'neutral' };

/** A licence is something we were shown. Nobody confirmed it, so its row is never the colour of an all-clear. */
export const LICENCE_TONES = { current: 'neutral', not_begun: 'info', ended: 'warning', withdrawn: 'neutral' };

const VERDICT_TONES = { reviewed: 'neutral', queried: 'warning', accepted: 'positive' };

/**
 * Where a question to an adviser stands: what they said of it, or that it waits. `yours` is how the
 * adviser is told that it waits for them, where the business reads that it waits for the adviser.
 */
export const reviewStanding = (review, locale, yours = null) => ({
    state: review.may_answer && yours !== null ? yours : inLocale(review.verdict_label ?? review.state_label, 'name', locale),
    tone: review.verdict ? VERDICT_TONES[review.verdict] : { open: yours === null ? 'info' : 'warning' }[review.state] ?? 'neutral',
});

/** Pages the records an adviser can be asked about are read on. A report is a file and has none. */
const PAGES = { obligation: '/legal/status/', filing: '/legal/filings/', rule_version: '/legal/rules/versions/' };

export const recordPath = ({ kind, id, gone }, entity) => (gone || !PAGES[kind] ? null : `${PAGES[kind]}${id}?entity=${entity}`);

/** What a record is, besides its name: the kind of thing, the period and the version, or for a file the moment it was made and its format. */
export function recordLine(subject, { t, locale }) {
    const period = subject.period ? periodName(subject.period, { t, locale }) : formatDateRange(subject.from, subject.until, locale);

    return inOneLine([
        inLocale(subject.kind_label, 'name', locale),
        subject.version && t('legal.adviser.version', { version: subject.version }),
        subject.kind !== 'rule_version' && (subject.from || subject.period) && period,
        subject.due_on && t('legal.adviser.due', { date: formatDate(subject.due_on, locale) }),
        subject.made_at && formatDateTime(subject.made_at, locale),
        // Last, because a line that begins with Latin letters is laid out from the left.
        subject.format?.toUpperCase(),
    ], locale);
}

/** The name of what a question is about. A record that is gone keeps no name of its own. */
export const recordName = (subject, { t, locale }) => inLocale(subject, 'title', locale)
    ?? (subject.gone ? t('legal.adviser.gone', { kind: inLocale(subject.kind_label, 'name', locale) }) : inLocale(subject.kind_label, 'name', locale));

/** What a line of the log is about: a page that was opened by the part of the center it is in and the record, a refusal by its reason. */
export function logAbout({ area_label: area, about, why }, { t, locale }) {
    const line = [area && inLocale(area, 'name', locale), about && inLocale(about, 'name', locale), why && t(`legal.adviser.log.why.${why}`, {}, '')].filter(Boolean).join(': ');

    return line.charAt(0).toUpperCase() + line.slice(1);
}

export const logSays = ({ action }, t) => t(`admin.audit.actions.${action}`, {}, t('legal.adviser.log.other'));
