/*
 * Where the passages chosen for removal stand in the words of a paper, so that whoever chooses them
 * sees what the copy will and will not hold before it is made.
 *
 * A passage is found however the paper writes it, by the rules of the server (`Reading/HoweverWritten.php`),
 * which is the one that takes it out and reads the finished copy back. Both are held to one list of cases
 * (`tests/Fixtures/passages.json`).
 */

/** What stands in the copy where a passage was. One length for all, because a length is a hint. */
export const MARK = '\u2588\u2588\u2588\u2588\u2588';

/** Fewer characters than this are not looked for: they would stand everywhere. */
export const SHORTEST = 2;

/** From so many letters and digits on they are looked for by themselves, without the signs between them. */
const ENOUGH = 4;

/** And from so many on with anything between them, where they are no part of a longer word. */
const PLENTY = 6;

/** What Unicode does not count as another form of the plain letter or sign. */
const PLAIN = {
    'ٱ': 'ا', 'ى': 'ي', 'ی': 'ي', 'ة': 'ه', 'ە': 'ه', 'ہ': 'ه', 'ھ': 'ه', 'ک': 'ك', 'ڪ': 'ك',
    'ß': 'ss', 'æ': 'ae', 'œ': 'oe', 'ø': 'o', 'đ': 'd', 'ł': 'l', 'ı': 'i', 'ς': 'σ',
    '٫': '.', '٬': ',', '،': ',', '؛': ';', '؟': '?', '٪': '%', '\u2044': '/', '\u2212': '-',
    ...Object.fromEntries([...'‘’‚‛′ʹʻʼʽʾʿ`'].map((quote) => [quote, "'"])),
    ...Object.fromEntries([...'“”„‟«»'].map((quote) => [quote, '"'])),
    ...Object.fromEntries([...'٠١٢٣٤٥٦٧٨٩', ...'۰۱۲۳۴۵۶۷۸۹'].map((digit, index) => [digit, String(index % 10)])),
};

const SPACE = /[\p{Z}\t-\r\u0085]/u;
const LINE_END = /[\n\v\r\u0085\u2028\u2029]/u;

/** Marks over and under a letter, those nobody sees, and the stretching character. */
const DROPPED = /[\p{M}\p{Cf}\p{Cc}\u0640]/gu;

/** At the end of a name they are no part of it: the number of a note, the sign of a trade mark. */
const RAISED = /[\u00b2\u00b3\u00b9\u2070\u2074-\u2079\u2120\u2122]/u;

const SOFT_HYPHEN = '\u00ad';

/** A place where something was taken out joins nothing, so its mark is among them. */
const LETTER = /[\p{L}\p{N}\u2588]/u;

const FROM_THE_RIGHT = '\\p{Script=Arabic}\\p{Script=Hebrew}';

/** The plain characters behind one of the words, or none. */
function plain(character) {
    if (SPACE.test(character)) return character === '\f' ? '\f' : LINE_END.test(character) ? '\n' : ' ';
    if (RAISED.test(character)) return '';

    const apart = character.normalize('NFKD').replace(DROPPED, '').replace(/\p{Pd}/gu, '-');

    // An accent by itself is a space with the accent over it.
    return apart === ' ' ? '' : [...apart].map((one) => PLAIN[one.toLowerCase()] ?? one.toLowerCase()).join('');
}

/** Only the characters of one kind, and for each unit of them which character it is of. */
function only(characters, isOne) {
    const of = [];
    let text = '';

    characters.forEach((character, index) => {
        if (!isOne(character)) return;
        text += character;
        for (let unit = 0; unit < character.length; unit += 1) of.push(index);
    });

    return { text, of };
}

/** Plain characters in order, with all that are no space and the letters and digits alone. */
const inOrder = (characters, begins = [], end = 0) => ({
    characters,
    begins,
    end,
    signs: only(characters, (one) => !' \n\f'.includes(one)),
    letters: only(characters, (one) => LETTER.test(one)),
});

/** A text as it is looked through, and where in it each of its plain characters begins. */
function read(text) {
    const [characters, begins, known] = [[], [], new Map()];
    let at = 0;

    for (const character of text) {
        if (!known.has(character)) known.set(character, [...plain(character)]);
        // A soft hyphen is drawn only where a line ends.
        const isDrawn = character === SOFT_HYPHEN && SPACE.test(text[at + 1] ?? '');

        for (const one of isDrawn ? ['-'] : known.get(character)) {
            characters.push(one);
            begins.push(at);
        }
        at += character.length;
    }

    return inOrder(characters, begins, text.length);
}

const isShort = ({ characters }) => [...characters.join('').trim()].length < SHORTEST;

export const isTooShort = (passage) => isShort(read(passage));

function kindOf({ characters }, index) {
    const character = characters[index] ?? '';

    return /^[0-9]$/.test(character) ? 'digit' : /[\p{L}\p{N}]/u.test(character) ? 'letter' : null;
}

/** Whether everything written between two of these characters, where the passage has nothing, may stand there. */
const holdsTogether = (here, there, mayStand) => here.every((index, at) => at === 0
    || index - here[at - 1] <= 1 || there[at] - there[at - 1] > 1 || mayStand(here[at - 1], index));

const between = ({ characters }, one, other) => characters.slice(one + 1, other).join('');

/**
 * Sign by sign, with a space more or less between two words and beside what is no letter. A line can end within
 * a word: many files begin another where two letters were moved together.
 */
const isAsGiven = (words, here, there) => holdsTogether(here, there, (one, other) => kindOf(words, one) === null
    || kindOf(words, other) === null || /[\n\f]/.test(between(words, one, other)));

/**
 * Whether what stands between two letters leaves them one word: a hyphen, one other sign or the end of a line, and
 * between two digits a space too, because a number is written in groups.
 */
function isOneWord(words, one, other) {
    const isNumber = kindOf(words, one) === 'digit' || kindOf(words, other) === 'digit';

    return (isNumber ? /^\s*\S?\s*$/u : /^(?:[\n\f]*-\s*|\S|\s*[\n\f]\s*)$/u).test(between(words, one, other));
}

/**
 * The same letters and digits, whatever is written where one word of the passage ends and the next begins. They
 * are never a part of a longer number, and a few of them are no part of a longer word either.
 */
function saysTheSame(words, here, there, count) {
    const both = (one, other) => (kindOf(words, one) === kindOf(words, other) ? kindOf(words, one) : null);
    const goesOn = [both(here[0] - 1, here[0]), both(here.at(-1), here.at(-1) + 1)];
    const isAlone = goesOn[0] === null && goesOn[1] === null;

    if (goesOn.includes('digit') || (count < PLENTY && !isAlone)) return false;

    return (count >= PLENTY && isAlone) || holdsTogether(here, there, (one, other) => isOneWord(words, one, other));
}

function matches(words, kind, sought, isOne) {
    const [{ text, of }, { text: passage, of: there }] = [words[kind], sought[kind]];
    const found = [];
    let at = passage === '' ? -1 : text.indexOf(passage);

    while (at >= 0) {
        const here = of.slice(at, at + passage.length);

        if (isOne(here, there)) {
            let next = here.at(-1) + 1;
            // One character can stand for several letters, and is taken out whole.
            while (words.begins[next] === words.begins[here.at(-1)]) next += 1;
            found.push([words.begins[here[0]], words.begins[next] ?? words.end]);
            at = text.indexOf(passage, at + passage.length);
        } else {
            at = text.indexOf(passage, at + 1);
        }
    }

    return found;
}

/**
 * As many files hold Arabic: in the order it is drawn, seen from the left. Each number in it is written the way it
 * is read, and so are the words of another script. Lam and alef are one letter in most fonts and two in some.
 *
 * Fewer letters than are looked for by themselves are another word when they are turned round, and words of a
 * script that is written from the left keep their order.
 */
function asDrawn({ characters, letters }) {
    const canBe = [...letters.text].length >= ENOUGH && new RegExp(`[${FROM_THE_RIGHT}]|^\\P{L}*$`, 'u').test(letters.text);
    if (!canBe) return [];

    const drawn = ['\u0644\u0627|', ''].map((asOne) => characters.join('').match(new RegExp(
        `${asOne}(?![${FROM_THE_RIGHT}])\\p{L}(?:[^${FROM_THE_RIGHT}]*[^${FROM_THE_RIGHT}\\s])?|\\p{N}(?:[^${FROM_THE_RIGHT}\\s]*\\p{N})?|[^]`, 'gu',
    )).reverse().join(''));

    return [...new Set(drawn)].map((text) => inOrder([...text]));
}

/** Two that overlap or touch leave one gap. */
function together(places) {
    const parts = [];

    for (const [from, to] of [...places].sort((a, b) => a[0] - b[0])) {
        const last = parts.at(-1);
        if (last && from <= last[1]) last[1] = Math.max(last[1], to);
        else parts.push([from, to]);
    }

    return parts;
}

/** Every place a passage stands in, inside a longer word too. */
function placesOf(words, passage) {
    const given = read(passage);
    if (isShort(given)) return [];

    return together([given, ...asDrawn(given)].flatMap((sought) => {
        const count = [...sought.letters.text].length;

        return [
            ...matches(words, 'signs', sought, (here, there) => isAsGiven(words, here, there)),
            ...(count < ENOUGH ? [] : matches(words, 'letters', sought, (here, there) => saysTheSame(words, here, there, count))),
        ];
    }));
}

/** The paper on the page is asked again with every passage, so the last one stays as it was read. */
let paper = { text: '', words: read('') };

/**
 * @param {string} words
 * @param {string[]} passages
 * @returns {{found: number[], parts: Array<[number, number]>}} in how many places each passage stands in the
 *     words, and the stretches of the original they cover together
 */
export function standing(words, passages) {
    if (paper.text !== words) paper = { text: words, words: read(words) };

    const places = passages.map((passage) => placesOf(paper.words, passage));

    return { found: places.map(({ length }) => length), parts: together(places.flat()) };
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
export const says = (line, passages) => {
    const words = read(line ?? '');

    return passages.some((passage) => placesOf(words, passage).length > 0);
};
