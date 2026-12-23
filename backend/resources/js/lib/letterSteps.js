/*
 * What can be done about a letter now, and which of it comes first.
 *
 * The server refuses what is out of turn. This decides what is offered, so that nobody is shown a
 * button that only ever answers with a refusal.
 */

/** The answer to a letter that is still in use, from the letters of its exchange. */
export const replyTo = (letter) => letter.letters
    .filter((other) => other.replies_to_id === letter.id && other.direction === 'outgoing' && other.state !== 'withdrawn')
    .at(-1) ?? null;

/** A letter nothing more is expected of keeps its record as it is. */
export const isOver = (letter) => ['closed', 'withdrawn'].includes(letter.state);

/** Whether its details, its words and its checklist may still be changed. */
export const mayChange = (letter) => (letter.direction === 'outgoing' ? letter.state === 'internal_draft' : !isOver(letter));

/** Whether there is something to put before whoever approves: words with nothing left to write, or a paper. */
export const isWritten = (letter) => (letter.draft
    ? letter.draft.gaps === 0 && letter.draft.paragraphs.length > 0
    : letter.legal_document_id !== null);

const awaits = (letter) => letter.approval?.status === 'pending' && letter.approval.covers_this_letter;
const stands = (letter) => letter.approval?.status === 'approved' && letter.approval.covers_this_letter
    && !letter.approval.has_lapsed && !letter.approval.consumed_at;

/**
 * The one thing to do next, or null where the letter waits for somebody else or for nothing.
 *
 * Whoever works on letters writes most of them. One about a report of harm is written by whoever may
 * read about the person, and what became of it is recorded by anybody who works on letters.
 *
 * @returns {'open'|'prepare'|'write'|'ask'|'decide'|'send'|'revise'|null}
 */
export function nextStep(letter, { mayFile }) {
    const mayWrite = mayFile && letter.may_be_written !== false;

    if (letter.direction === 'incoming') {
        if (replyTo(letter)) return 'open';

        return mayWrite && !letter.answered && !letter.masked && letter.state === 'received' ? 'prepare' : null;
    }

    if (letter.state === 'internal_draft') {
        if (awaits(letter)) return letter.approval.may_decide ? 'decide' : null;
        if (!mayWrite || letter.masked) return null;

        return isWritten(letter) ? 'ask' : 'write';
    }

    if (letter.state !== 'approved' || !mayFile) return null;
    if (stands(letter)) return 'send';
    if (!mayWrite) return null;

    // Approved, and either time has run out on it or what it covered has changed since.
    return letter.approval?.has_lapsed && letter.approval.covers_this_letter ? 'ask' : 'revise';
}

/**
 * What a person may record as having happened to it.
 *
 * Approving is done where the request is read, and sending has a step of its own. A letter that
 * came to us is not accepted or refused by anybody: it is answered, or it is closed.
 */
export const eventsOf = (letter) => letter.available_transitions.filter((to) => (letter.direction === 'incoming'
    ? to === 'closed'
    : !['approved', 'sent'].includes(to)));
