/*
 * How a room of papers is put into words and colours. A colour only ever repeats the word beside it.
 */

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
