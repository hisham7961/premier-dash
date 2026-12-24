/*
 * Questions somebody left before the answer came.
 *
 * The first answer is what brings the number of a conversation. Whoever leaves the page before it has none to
 * go on with, and would begin a second one. So the question is kept here, by what it is about and for which
 * companies, until its answer has been seen: coming back shows it where it was left, and goes on from there.
 * It is kept in memory alone. After the page itself was closed the server puts what is asked next into the
 * conversation that still waits.
 */
import { registerReaderScopedReset } from '../stores/readerScoped.js';

const left = new Map();
const apart = new Set();

/** The server waits for the question before this one for a while, and then says so without having asked. */
const MOST_TRIES = 6;

async function sentInTurn(send) {
    for (let tries = 1; ; tries += 1) {
        try {
            return await send();
        } catch (error) {
            if (tries >= MOST_TRIES || !error?.payload?.problems?.includes('still_answering')) throw error;
        }
    }
}

/**
 * Where a question is asked from.
 *
 * @param {{kind: string, id: string|number, range?: {start: string, end: string}}|null} subject null in the assistant itself
 * @param {number[]} companies the companies chosen
 */
export const placeOf = (subject, companies) => JSON.stringify([subject?.kind, subject?.id && String(subject.id), subject?.range?.start, subject?.range?.end, [...(companies ?? [])].sort()]);

/**
 * Ask, and keep the question until `seen` is called for its place.
 *
 * @param {string} place
 * @param {{words: string, conversation: number|null}} asked what stands on the page meanwhile, and the conversation it was put into
 * @param {{send: (body: object) => Promise<object>, body: object}} how
 */
export function put(place, asked, { send, body }) {
    const isAnother = asked.conversation === null && apart.has(place);
    const answer = sentInTurn(() => send(isAnother ? { ...body, apart: true } : body));
    left.set(place, { ...asked, answer });
    if (isAnother) answer.then(() => apart.delete(place), () => {});

    return answer;
}

/** The question whose answer was not seen, put into this conversation or, with null, into none yet. */
export function leftAt(place, conversation = null) {
    const one = left.get(place);

    return one && one.conversation === conversation ? one : null;
}

/** Its answer stands on the page, or somebody was told why there is none. */
export function seen(place, answer) {
    if (left.get(place)?.answer === answer) left.delete(place);
}

/** Somebody began another on purpose while the first was being answered. */
export function begunAnother(place) {
    const one = left.get(place);
    left.delete(place);
    if (one && one.conversation === null) apart.add(place);
}

/** They belong to whoever asked them. */
registerReaderScopedReset(() => {
    left.clear();
    apart.clear();
});
