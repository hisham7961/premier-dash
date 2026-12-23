/*
 * Where the passages chosen for removal stand in the words of a paper, so that whoever chooses them
 * sees what the copy will and will not hold before it is made.
 *
 * The letters are matched as the server matches them (`Reading/Folded.php`): whatever the case, the
 * spelling of a letter, the set of digits or the space between two words, and inside a longer word
 * too. The server is the one that takes them out, and reads the finished copy back.
 */

const LETTERS = {
    'أ': 'ا', 'إ': 'ا', 'آ': 'ا', 'ٱ': 'ا', 'ى': 'ي', 'ئ': 'ي', 'ؤ': 'و', 'ة': 'ه',
    '\u00a0': ' ', '\u202f': ' ', '\u2019': "'", '\u2013': '-', '\u2014': '-', '\u2011': '-',
};

/** Vowel marks, the stretching character, and the marks that steer direction. */
const DROPPED = /[\u064b-\u0652\u0670\u0640\u200b-\u200f\u202a-\u202e\u2066-\u2069]/;
const DIGIT = /[\u0660-\u0669\u06f0-\u06f9]/;

/** What stands in the copy where a passage was. One length for all, because a length is a hint. */
export const MARK = '\u2588\u2588\u2588\u2588\u2588';

export const SHORTEST = 2;

const letter = (character) => LETTERS[character] ?? (DIGIT.test(character) ? String(character.charCodeAt(0) & 0xf) : character);

/** The text as it is matched, and where in the original each of its characters stood. */
function folded(original) {
    let text = '';
    const at = [];

    for (let index = 0; index < original.length; index += 1) {
        if (DROPPED.test(original[index])) continue;
        text += letter(original[index]);
        at.push(index);
    }

    return { text, at };
}

/** A passage as it is looked for. Null for one too short to look for at all. */
function patternOf(passage) {
    const text = folded(passage).text.trim();
    if (text.length < SHORTEST) return null;

    return new RegExp(text.split(/\s+/).map((word) => word.replace(/[.*+?^${}()|[\]\\/-]/g, '\\$&')).join('\\s*'), 'giu');
}

/**
 * @param {string} words
 * @param {string[]} passages
 * @returns {{found: number[], parts: Array<[number, number]>}} how often each passage stands in the
 *     words, and the stretches of the original they cover together
 */
export function standing(words, passages) {
    const { text, at } = folded(words);
    const places = [];
    const found = passages.map((passage) => {
        const pattern = patternOf(passage);
        const matches = pattern === null ? [] : [...text.matchAll(pattern)];
        // A mark belongs to the letter before it, so a stretch runs up to the next letter that was kept.
        places.push(...matches.map((match) => [at[match.index], at[match.index + match[0].length] ?? words.length]));

        return matches.length;
    });

    const parts = [];
    for (const [from, to] of places.sort((a, b) => a[0] - b[0])) {
        const last = parts.at(-1);
        if (last && from <= last[1]) last[1] = Math.max(last[1], to);
        else parts.push([from, to]);
    }

    return { found, parts };
}

/** The words in pieces, in order: what stays, and what is taken out. */
export function pieces(words, parts) {
    const all = [];
    let at = 0;

    for (const [from, to] of parts) {
        if (from > at) all.push({ text: words.slice(at, from), out: false });
        all.push({ text: words.slice(from, to), out: true });
        at = to;
    }
    if (at < words.length) all.push({ text: words.slice(at), out: false });

    return all;
}

/** Whether a line that goes out with the copy still says one of the passages. */
export const says = (line, passages) => standing(line ?? '', passages).found.some((times) => times > 0);
