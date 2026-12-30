/*
 * A text as its sentences, each whole, so that what is too long for its place can end at a full stop and never in the
 * middle of a thought. Nothing is taken away or put in another order: joined with a space they are the text again.
 */

/** Short of this a note is read at a glance and stays as it came. */
export const LONG = 240;

/** A stop, room after it, and then a beginning: a capital, an Arabic letter, a digit or what opens a quotation. */
const AFTER_A_STOP = /(?<=[.!?؟…])\s+(?=[\p{Lu}\p{Lo}\d"“«(])/u;
/** "Co.", "Ltd." and "No." end with a stop and end no sentence. */
const SHORTENED = /(?:^|\s)\p{Lu}\p{Ll}{1,2}\.$/u;

function split(whole) {
    const sentences = [];
    for (const piece of whole.split(AFTER_A_STOP)) {
        if (sentences.length > 0 && SHORTENED.test(sentences.at(-1))) sentences[sentences.length - 1] += ` ${piece}`;
        else sentences.push(piece);
    }

    return sentences;
}

/**
 * @param {string} text
 * @returns {string[]} one entry for a text that is short or one sentence
 */
export function sentencesIn(text) {
    const whole = String(text ?? '').trim();
    if (whole.length <= LONG) return whole === '' ? [] : [whole];

    return split(whole);
}

/**
 * What leads where a text stands in large letters, and what is said under it: the first sentence without its full stop, and the rest.
 *
 * @param {string} text
 * @returns {[string, string | null]}
 */
export function firstSentence(text) {
    const [first = '', ...rest] = split(String(text ?? '').trim());

    return [first.replace(/(?<!\.)\.$/, ''), rest.length > 0 ? rest.join(' ') : null];
}
