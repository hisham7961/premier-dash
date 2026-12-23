/*
 * One request for approval in a list: what it is about, what is asked, and the facts a decision turns
 * on, from what the server sends of each (`about`, `whose`, `turns_on`).
 */
import { asWritten } from './bilingual.js';
import { figure } from '../components/figureText.js';
import { formatDate, formatDateRange } from './format.js';
import { formatDecimal } from './money.js';
import { inOneLine, said } from './legalDuty.js';

export const REQUEST_TONES = { pending: 'info', approved: 'positive', rejected: 'danger', withdrawn: 'neutral', superseded: 'neutral', taken_back: 'neutral' };

/** How a request stands. An approval somebody took back was given and no longer counts. */
export const standingOf = (row) => (row.taken_back ? 'taken_back' : row.status);

/** Facts that can stand at the head of a row where no record names it. The others only qualify something. */
const CAN_LEAD = ['what', 'who', 'amount'];

/** A value the server sent as `{ kind, … }`: an amount, a day, days, or words in both languages. */
export function written(fact, locale) {
    if (fact.kind === 'money') return figure(formatDecimal(fact.amount, { decimals: fact.decimals, locale }), fact.currency);
    // A day reads in the direction of its month's name, never in that of a figure.
    if (fact.kind === 'day') return asWritten(formatDate(fact.on, locale));
    if (fact.kind === 'days') return asWritten(formatDateRange(fact.from, fact.to, locale));

    return asWritten(said(fact.text, locale));
}

/**
 * What leads a row is what tells it from the next one: the record, or the first fact where there is no
 * record to name. The act is the same in many rows, so it stands under that.
 *
 * @returns {{ lead: string, act: ?string, facts: ?string }}
 */
export function wordsOf(row, { t, locale }) {
    const turnsOn = [...(row.turns_on ?? [])];
    const about = said(row.about, locale);
    const first = about === null && CAN_LEAD.includes(turnsOn[0]?.what) ? written(turnsOn.shift(), locale) : null;
    const lead = about === null ? first : asWritten(about);

    return {
        lead: lead ?? row.operation_label,
        act: lead === null ? null : row.operation_label,
        facts: inOneLine(turnsOn.map((fact) => t(`legal.approval.fact.${fact.what}`, { what: written(fact, locale) })), locale)
            // A line of its own, so it begins as one.
            .replace(/^[a-z]/, (letter) => letter.toUpperCase()) || null,
    };
}

/** Who asked and when, or who decided it and what became of the approval since. */
export function historyOf(row, { t, locale }, now = Date.now()) {
    const day = (at) => formatDate(at, locale);
    const by = (key, who, at) => t(`legal.approval.${key}${who ? '' : 'Plain'}`, { who: asWritten(who), when: day(at) });

    if (row.status === 'pending') {
        return [row.is_mine ? t('legal.approval.askedByYou', { when: day(row.requested_at) }) : by('askedBy', row.requested_by, row.requested_at)];
    }

    return [
        by(`closed.${row.status}`, row.decided_by, row.decided_at ?? row.requested_at),
        ...(row.taken_back ? [by('closed.taken_back', row.taken_back.by, row.taken_back.at)] : []),
        ...(row.status !== 'approved' ? [] : [
            row.consumed_at && t('legal.approval.used', { when: day(row.consumed_at) }),
            !row.consumed_at && row.expires_at && t(Date.parse(row.expires_at) > now ? 'legal.approval.holdsUntil' : 'legal.approval.ranOut', { when: day(row.expires_at) }),
        ].filter(Boolean)),
    ];
}
