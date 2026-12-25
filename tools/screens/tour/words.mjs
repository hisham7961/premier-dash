/*
 * Whose words they are.
 *
 * A name somebody typed in English stays English on an Arabic page, and nobody is at fault. The
 * platform's own sentence in the wrong language is a fault, and so is a name shown in English where
 * its Arabic is on record. A machine can tell the three apart, because it has both dictionaries, the
 * server's sentences and the answers the page was drawn from:
 *
 *   - the dictionary of the other language has the sentence: the page shows the wrong one, or its own lacks it;
 *   - the answer has the same field in the page's language: the page, or the answer, took the wrong one;
 *   - the server's code has the sentence: it is said in one language only;
 *   - the answer has it and nothing else does: somebody typed it, and it is no fault;
 *   - nothing has it: it is written into the page itself.
 */
import { execFile } from 'node:child_process';
import { join } from 'node:path';
import { pathToFileURL } from 'node:url';
import { promisify } from 'node:util';
import { BACKEND } from './pages.mjs';

const run = promisify(execFile);
const clean = (text) => String(text).replace(/[\u200e\u200f\u202a-\u202e\u2066-\u2069]/g, '').replace(/\s+/g, ' ').trim();
const wordsIn = (text) => clean(text).toLowerCase().match(/\p{L}[\p{L}\p{M}'’-]*/gu) ?? [];

function flat(node, path = '', out = new Map()) {
    for (const [key, value] of Object.entries(node)) {
        const at = path === '' ? key : `${path}.${key}`;
        if (typeof value === 'string') out.set(at, value);
        else if (value && typeof value === 'object') flat(value, at, out);
    }
    return out;
}

const PLACE = '\ue000';
/** The names of the two languages, each in itself: the way a switch between them is written in both. */
const OWN_NAMES = new Set(['ar', 'en'].map((language) => new Intl.DisplayNames([language], { type: 'language' }).of(language)));

/**
 * Sentences with places in them, looked up by three words in a row and then compared as a whole: one
 * is found where it begins and ends a sentence of the text, and not inside something longer. What
 * people type is a whole text, however the platform's own words go on around it.
 */
function bookOf(sentences, { whole: isWhole = false } = {}) {
    const index = new Map();
    for (const [sentence, where] of sentences) {
        for (const part of sentence.split(PLACE)) {
            const three = wordsIn(part).slice(0, 3);
            if (three.length < 3) continue;
            const key = three.join(' ');
            if (!index.has(key)) index.set(key, []);
            index.get(key).push({ sentence, where, pattern: null });
        }
    }
    const escaped = (part) => part.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

    return (text) => {
        const [words, whole] = [wordsIn(text), clean(text)];
        for (let i = 0; i + 2 < words.length; i++) {
            for (const one of index.get(words.slice(i, i + 3).join(' ')) ?? []) {
                const said = clean(one.sentence).split(PLACE).map(escaped).join('.*?');
                one.pattern ??= new RegExp(isWhole ? `^${said}$` : `(?:^|[.!?:;،؛؟)"] )${said}(?=$|[.!?:;،؛؟"]| (?<=[.!?:;،؛؟"] ))`, 'iu');
                if (one.pattern.test(whole)) return one.where;
            }
        }
        return null;
    };
}

/**
 * Both dictionaries and the server's sentences, read once for a whole tour.
 *
 * @param {{ ar: object, en: object }?} dictionaries those of the web where no others are given
 */
export async function vocabulary(dictionaries = null) {
    const load = async (language) => flat(dictionaries?.[language] ?? (await import(pathToFileURL(join(BACKEND, `resources/js/i18n/${language}.js`)).href)).default);
    const words = { ar: await load('ar'), en: await load('en') };
    const { stdout } = await run('php', [join(BACKEND, '../tools/screens/tour/sentences.php')], { maxBuffer: 256e6 });
    const { server, typed, labels } = JSON.parse(stdout);
    const sentences = (dictionary) => [...dictionary].map(([key, value]) => [value.replace(/\{\w+\}/g, PLACE), key]);

    return {
        values: Object.fromEntries(Object.entries(words).map(([language, dictionary]) => [language, new Map([...dictionary].map(([key, value]) => [clean(value), key]))])),
        ofDictionary: { ar: bookOf(sentences(words.ar)), en: bookOf(sentences(words.en)) },
        ofServer: bookOf(Object.entries(server)),
        ofPeople: bookOf(Object.entries(typed), { whole: true }),
        typed: new Set(Object.keys(typed)),
        // A word alone is looked up however it is written: "light" on a button is "Light" of the dictionary.
        folded: Object.fromEntries(Object.entries(words).map(([language, dictionary]) => [language, new Map([...dictionary].map(([key, value]) => [clean(value).toLowerCase(), key]))])),
        labels,
    };
}

/** Every text of the answers a page was drawn from, with where it stood and what its own language's field held. */
export function textsOf(answers) {
    const texts = new Map();
    const take = (value, path, key, beside) => {
        if (typeof value === 'string') {
            const text = clean(value);
            if (text === '') return;
            const arabic = beside === null || key.endsWith('_ar') ? null : beside[`${key}_ar`] ?? beside.ar;
            const english = beside === null ? null : key.endsWith('_ar') ? beside[key.slice(0, -3)] : key === 'ar' ? beside.en : null;
            if (!texts.has(text)) texts.set(text, []);
            texts.get(text).push({ text, path, ar: typeof arabic === 'string' ? clean(arabic) : null, en: typeof english === 'string' ? clean(english) : null });
        } else if (Array.isArray(value)) {
            value.forEach((one) => take(one, path, '', null));
        } else if (value && typeof value === 'object') {
            for (const [name, one] of Object.entries(value)) take(one, `${path}.${name}`, name, value);
        }
    };
    for (const [address, body] of answers) take(body, address, '', null);

    return texts;
}

/** Whether a text came with an answer, whole or as a part of one. */
export const isSaid = (text, texts) => texts.has(clean(text)) || [...texts.keys()].some((one) => one.includes(clean(text)));

/** Addresses, names of files and of machines, and lists of the kinds of files, are in no language. */
const NO_LANGUAGE = /^[a-z]+:\/\/\S+$|^\S+@\S+$|^(?:[\w-]+\.)+[\w-]+\.?$|^(?:[\s,.]*\b(?:csv|tsv|txt|md|json|xml|xlsx?|ods|docx?|pdf|png|jpe?g|gif|webp|tiff?|bmp)\b)+$/i;

/** What is pressed to read a letter or a contract in one of its languages. What is read then is in it. */
export const READ_IN = /^(?:Arabic|English|العربية|الإنجليزية)$/;

/**
 * What is wrong with a text in the other language, or null where nothing is.
 *
 * @param {{ text: string, within: string, alone: boolean }} run the words, all that is written where they stand, and whether nothing there is in the page's language
 * @param {'ar'|'en'} locale the language of the page
 */
export function faultOf({ text: words, within, alone }, locale, texts, book) {
    const [foreign, called] = [locale === 'ar' ? 'en' : 'ar', { ar: 'Arabic', en: 'English' }];
    const text = clean(words);
    const few = wordsIn(text).length < 3;
    const quoted = `"${text.length > 110 ? `${text.slice(0, 110)}…` : text}"`;

    // The page's own dictionary writes it so: a currency, the name of a product, the way a file is called.
    if (NO_LANGUAGE.test(text) || NO_LANGUAGE.test(clean(within)) || OWN_NAMES.has(text) || book.values[locale].has(text) || (few && [...book.values[locale].keys()].some((value) => value.includes(text)))) return null;

    // On record in both languages wherever the answers have it, so that somebody who typed it once in one is not meant.
    const places = [...new Set([...(texts.get(text) ?? []), ...(texts.get(clean(within)) ?? [])])];
    if (places.length > 0 && (alone || !few) && places.every((place) => place[locale] && !place[locale].includes(text))) {
        return { kind: 'language', what: `${called[foreign]} where the ${called[locale]} is on record: ${quoted} for "${places[0][locale].slice(0, 60)}" (${places[0].path})` };
    }

    // A sentence comes in both languages with the same name in it, and the one that is meant is the one that stands here.
    const holding = places.length > 0 ? [] : [...texts.keys()].filter((one) => one.includes(text));
    const standing = holding.filter((one) => clean(within).includes(one));
    const given = places.length > 0 ? [places[0].text] : standing.length > 0 ? standing : holding;
    if (few) {
        const label = alone ? places.find(({ path }) => /(^|[._])(label|title|status|state|kind|type|subject|unit)$/.test(path)) : null;
        // A record can be called by a word that the server has too.
        if (label && /(^|[._])(label|title)$/.test(label.path) && book.typed.has(text)) return null;
        if (label && book.labels[text]) return { kind: 'language', what: `${called[foreign]} from the server: ${quoted} (${label.path}, and ${book.labels[text]} has the word)` };
        // A word in small letters that the dictionary writes with a large one is the value of a field. Units are typed so.
        const value = alone && locale === 'ar' && /^[a-z]{3,}$/.test(text) && places.length > 0 && !places.some(({ path }) => /unit|uom|name/.test(path)) ? book.folded.en.get(text) : null;
        if (value) return { kind: 'code', what: `a code where a person reads: ${quoted}` };
        const key = given.length === 0 && alone ? book.folded[foreign].get(text.toLowerCase()) : null;

        return key ? { kind: 'language', what: `${called[foreign]} of the dictionary, ${key}: ${quoted}` } : null;
    }

    const said = given[0] ?? clean(within);
    if (book.ofPeople(said) !== null) return null;
    const [whole, isMine] = [book.ofServer(said), (where) => where?.includes(`/lang/${locale}/`)];
    // What stands in a sentence that the server has in the page's language is a name, unless it is a sentence of the server too.
    const server = isMine(whole) ? book.ofServer(text) : whole;
    if (server && !isMine(server)) return { kind: 'language', what: `${called[foreign]} written by the server: ${quoted}`, file: server.replace(/:\d+$/, ''), at: server };
    if (whole) return null;
    if (given.length > 0) return null;
    const key = book.ofDictionary[foreign](said) ?? book.ofDictionary[foreign](text);
    if (key) return { kind: 'language', what: `${called[foreign]} of the dictionary, ${key}: ${quoted}` };

    // Put together from more than one answer, as a name beside another name is.
    let left = text;
    for (const one of [...texts.keys()].sort((a, b) => b.length - a.length)) if (one.length > 3 && left.includes(one)) left = left.replaceAll(one, ' ');

    return wordsIn(left).length < 3 ? null : { kind: 'language', what: `${called[foreign]} that no answer and no dictionary has: ${quoted}` };
}
