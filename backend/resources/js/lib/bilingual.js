/** A record's own words in the reader's language, or in the one it has: `inLocale(row, 'name', 'ar')`. */
export const inLocale = (row, key, locale) => (locale === 'ar' ? row?.[`${key}_ar`] : null) || row?.[key] || null;

/** A sentence the server sent in both languages, or null where it sent none: `saidIn(row.withheld_because, 'ar')`. */
export const saidIn = (words, locale) => words?.[locale] ?? words?.en ?? null;

/** A name inside a sentence of ours, which keeps the direction it is written in. */
export const asWritten = (name) => (name ? `\u2068${name}\u2069` : '');

/** The same in a list that turns over the line: a short last word (« FZ », « LLC ») stays with what it belongs to. */
export const amongOthers = (name) => asWritten(name?.replace(/ (\S{1,4})$/u, '\u00a0$1'));

/**
 * Which way a line of ours runs that a name of the other script may stand in: with its reader's language where it begins
 * in it or is mostly written in it. Null for anything else, such as a name alone, so that its own letters decide.
 */
export function directionOf(line, locale) {
    const ours = locale === 'ar' ? 'Arabic' : 'Latin';
    const letters = (line ?? '').match(/\p{Script=Arabic}|\p{Script=Latin}/gu) ?? [];
    const isOurs = (letter) => new RegExp(`\\p{Script=${ours}}`, 'u').test(letter);

    return letters.length > 0 && (isOurs(letters[0]) || letters.filter(isOurs).length * 2 > letters.length) ? (locale === 'ar' ? 'rtl' : 'ltr') : null;
}

/** A name runs as its own letters do; a sentence of ours that begins with a name of the other script (“Shop example: …”) runs with its reader. */
export const runs = (text, locale) => directionOf(text, locale) ?? ((locale === 'ar' ? /: \P{L}*\p{Script=Arabic}/u : /: \P{L}*\p{Script=Latin}/u).test(text ?? '') ? (locale === 'ar' ? 'rtl' : 'ltr') : 'auto');

/** Words to be kept as if they had been typed: without the marks that hold a name together in a sentence. */
export const asTyped = (words) => words.replace(/[\u2066-\u2069]/g, '');

/** Somebody in a list of people. Where two have one name, the server sends what each signs in with. */
export const calledApart = ({ name, sign_in: signIn }) => (signIn ? `${name} (${signIn})` : name);

/** Words of a chip or a heading taken into a line of ours: "2 in force". An abbreviation keeps its capitals, and Arabic has none. */
export const amidLine = (words) => (words && !/^\p{Lu}{2}/u.test(words) ? words.charAt(0).toLowerCase() + words.slice(1) : words ?? '');

/** Several reasons one under another, each sentence once: a reason that begins as the one before it goes on from there. */
export function eachSentenceOnce(reasons) {
    const said = new Set();

    return reasons
        .map((reason) => (reason ?? '').split(/(?<=[.!?؟])\s+/).filter((sentence) => sentence !== '' && !said.has(sentence) && said.add(sentence)).join(' '))
        .filter((reason) => reason !== '');
}

/**
 * What a button is called where several on a page say the same word: the whole phrase where the written word stands in it, and otherwise the
 * word with the name after it. Arabic bends the word in the phrase ("وقّع", "التوقيع على الكويت"), and whoever says the word they read has
 * to reach the button. Without a phrase of its own the name is given alone.
 */
export const calledBy = (written, whole, name = whole) => (whole.includes(written) ? whole : `${written}: ${name}`);

/** Between two things said one after the other. */
export const comma = (locale) => (locale === 'ar' ? '، ' : ', ');

/**
 * Whether a figure that comes next would be drawn into these words: they end in the other script, and digits behind a comma go on in the
 * direction of the letters before them, so that « كتبها Owner، 10 ديسمبر » would be read as « كتبها Owner، » ديسمبر 10.
 */
export const drawsIn = (words, next, locale) => {
    const last = String(words ?? '').match(/[\p{L}\p{N}\u200e\u200f\u2069](?=[^\p{L}\p{N}\u200e\u200f\u2069]*$)/u)?.[0];

    return last !== undefined && (locale === 'ar' ? /\p{Script=Latin}/u : /\p{Script=Arabic}/u).test(last) && /^[\u2066-\u2069\u200e\u200f]*\d/.test(String(next ?? ''));
};

/** Several things about one record on one line, without those that are missing. They are not a list, so no "and". */
export const inOneLine = (parts, locale) => parts.filter(Boolean)
    .map((part, at, all) => (drawsIn(part, all[at + 1], locale) ? `${part}${locale === 'ar' ? '\u200f' : '\u200e'}` : part)).join(comma(locale));

/** A title that names somebody and goes on in the other script ("Name: a question?"): what follows the colon is held together, so that its last mark stands at its own end. */
export function eachItsWay(title) {
    const [, head, rest] = /^([^:]+: )(.+)$/su.exec(title ?? '') ?? [];
    const first = (words) => /\p{Script=Arabic}|\p{Script=Latin}/u.exec(words)?.[0];
    const isArabic = (words) => /\p{Script=Arabic}/u.test(first(words) ?? '');

    return rest && first(head) && first(rest) && isArabic(head) !== isArabic(rest) ? `${head}\u2068${rest}\u2069` : title;
}

/** A Latin name that ends with a full stop ("Example W.L.L."), where only its text can be given, as in the list of a browser: the mark after it keeps the stop at its own end in a line that is read from the right. */
export const endsItsWay = (name) => (/^\P{Script=Arabic}*\p{Script=Latin}\P{Script=Arabic}*[^\p{L}\p{N}\s]$/u.test(name ?? '') ? `${name}\u200e` : name);
