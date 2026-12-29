/*
 * How a room of papers is put into words and colours. A colour only ever repeats the word beside it.
 */
import { asWritten } from './bilingual.js';

export const ROOM_TONES = { preparing: 'neutral', not_begun: 'info', open: 'positive', over: 'neutral', ended: 'neutral' };
export const LINK_TONES = { standing: 'positive', expired: 'neutral', revoked: 'neutral' };

/** Papers can go in and links can be made while it is one of these. */
export const isLive = ({ state }) => ['preparing', 'not_begun', 'open'].includes(state);

/** Its last day is near or far only once somebody outside can open it, or is about to. */
export const hasDaysLeft = ({ state }) => ['not_begun', 'open'].includes(state);

/**
 * The SHA-256 of a file, worked out in this browser: the file is not sent anywhere.
 *
 * Null where the browser keeps its cryptography from the page, which it does on an address that is
 * not https. The digest can then still be typed.
 */
export async function digestOf(file) {
    if (!globalThis.crypto?.subtle) return null;
    const bytes = new Uint8Array(await crypto.subtle.digest('SHA-256', await file.arrayBuffer()));

    return [...bytes].map((byte) => byte.toString(16).padStart(2, '0')).join('');
}

/** Why a room stands where it does, in one sentence: until when it is open and for how many links, or who is waited for. */
export function standingOf({ state, from, until, waiting, documents, ended_by: by, ended_at: at }, links, { t, tn, day, when }) {
    if (state === 'ended') return t('legal.room.endedBy', { who: asWritten(by), at: when(at) });
    if (state === 'over') return t('legal.room.lead.over', { date: day(until) });
    if (state === 'not_begun') return t('legal.room.lead.notBegun', { date: day(from) });
    if (state === 'open' && links === 0) return t('legal.room.lead.noLink', { date: day(until) });
    if (state === 'open') return tn('legal.room.lead.open', links, { date: day(until) });
    if (waiting) return t('legal.room.lead.waiting', { who: asWritten(waiting.asked_by), at: when(waiting.asked_at) });

    return t(documents.length === 0 ? 'legal.room.lead.empty' : 'legal.room.lead.ready');
}

/** What was released stays open while more is asked for: more documents, a later day, or both. */
export function stillAskedOf({ waiting, until, released_at: released }, unreleased, { t, day, when }) {
    if (!waiting || released === null) return [];

    const asked = { who: asWritten(waiting.asked_by), at: when(waiting.asked_at) };
    const later = waiting.until !== null && waiting.until !== until;

    return [
        ...(unreleased > 0 || !later ? [t('legal.room.lead.waitingAgain', asked)] : []),
        ...(later ? [t('legal.room.lead.waitingLater', { ...asked, date: day(waiting.until) })] : []),
    ];
}
