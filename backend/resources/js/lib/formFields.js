/*
 * A form written as a list of fields: what it opens with, and what it sends.
 *
 * A field is `{ key, type, label, hint?, required?, wide?, options?, placeholder?, when? }`. The
 * options of a `choice` or of `several` may be a function of what the other boxes hold, and an answer
 * that is no longer among them is no answer. A field's value is held as the text in its box until it is sent,
 * and a box left empty is not sent at all: the server tells "not said" from "none". One that opened
 * with something and was emptied is sent as none, or what it held would stay.
 *
 * `at: [column, line]` lays a field out as in a table where three stand beside each other; on a phone the order of the list holds.
 *
 * A `reads(value)` says under a filled box what it comes to: minutes that are a day.
 *
 * | type | what it asks for |
 * |---|---|
 * | `text`, `long`, `date` | words, several lines of them, a day; a text may suggest `options` |
 * | `both`, `bothLong` | the same in English and in Arabic: `key` and `key_ar`; a needed one is `required` in both, or says `'english'` where the Arabic may wait and `'either'` where one of them is enough |
 * | `moment` | a day and a time, held as typed; `momentFrom` of `lib/compliance.js` gives what is sent |
 * | `number` | a figure, sent as the plain decimal the server reads |
 * | `share` | a percentage, sent as a part of one |
 * | `percent` | a percentage, sent as it is written |
 * | `money` | an amount in `key` and its currency in `currency` |
 * | `choice` | one of `options`; with `cards` each is a card that says in its `body` what follows from it, for two or three |
 * | `yes_no` | yes, no, or not said |
 * | `several` | any number of `options` |
 * | `words` | any number of words, those in `options` suggested |
 * | `pick` | one record found by typing: `search(words)` asks the server; `options` names the one held |
 * | `rows` | the same few fields (`of`) over again, `add` being what the button says. One is open at first; with `startsEmpty` none is |
 * | `file` | one file, of the kinds `accept` names |
 * | `secret` | a password or a key: hidden while it is typed, and offered by no browser; `lines` where it has several |
 * | `kept` | nothing: what a row is known by, sent back as it was read. A row with nothing else in it is none |
 */
import { inLatinDigits } from './digits.js';

/** What a picker holds while words stand in it and no record is chosen: neither a record nor none. */
export const UNCHOSEN = Symbol('typed and not chosen');

/** Commas that part the thousands, as in `1,234,567.8`. */
const GROUPED = /^[+-]?\d{1,3}(?:,\d{3})+(?:\.\d+)?$/;

/**
 * A figure as somebody typed or pasted it, in the one form the server reads.
 *
 * `100,5` is a hundred and a half to one person and a thousand and five to a program that drops the
 * comma, so it is sent as it was typed and the server refuses it.
 */
export function plainNumber(typed) {
    const latin = inLatinDigits(typed).replace(/\s/g, '');

    return latin.includes(',') && !GROUPED.test(latin) ? latin : latin.replaceAll(',', '');
}

const LISTS = ['several', 'words'];
const empty = (field) => (LISTS.includes(field.type) ? [] : '');
const twoOf = (field) => [field.key, `${field.key}_ar`];
const unsaid = (value) => value === '' || value === null || value === undefined;

/** A stored figure without the noughts behind its last place that nobody would write: `18.000000` is 18 and `22.500000` is 22.5. */
const written = (value) => (/^[+-]?\d+\.\d+$/.test(String(value).trim()) ? String(value).trim().replace(/\.?0+$/, '') : value);

/** A stored value as its box shows it. */
const boxed = {
    yes_no: (value) => (value ? 'yes' : 'no'),
    share: (value) => String(Math.round(Number(value) * 1e6) / 1e4),
    number: written,
    percent: written,
};

/** What the boxes hold when the form opens. `held` is what is already known, by key. */
export function openWith(fields, held = {}) {
    const values = {};
    const put = (key, fallback) => { values[key] = held[key] ?? fallback; };

    for (const field of fields) {
        if (field.type === 'both' || field.type === 'bothLong') twoOf(field).forEach((key) => put(key, ''));
        else if (field.type === 'rows') values[field.key] = (held[field.key]?.length || field.startsEmpty ? held[field.key] ?? [] : [{}]).map((row) => openWith(field.of, row));
        else if (boxed[field.type] && !unsaid(held[field.key])) values[field.key] = boxed[field.type](held[field.key]);
        else put(field.key, field.start ?? empty(field));

        if (field.type === 'money') put(field.currency, field.startCurrency ?? '');
    }

    return values;
}

/** The fields on show for these values. */
export const shownFields = (fields, values) => fields.filter((field) => !field.when || field.when(values));

/** Whether the list of a choice has this answer. A list that never changes is not asked. */
const offers = (field, values, answer) => typeof field.options !== 'function'
    || field.options(values).some(({ value }) => String(value) === String(answer));

/**
 * What a choice says. Where its list has changed since, the box shows nothing, and that is what it
 * says. What is on record and was never on the list stays as it is.
 */
function chosen(field, values, held) {
    const answer = values[field.key];
    const wasNeverListed = String(answer) === String(held[field.key]) && !offers(field, { ...values, ...held }, answer);

    return wasNeverListed || offers(field, values, answer) ? String(answer ?? '').trim() : '';
}

const isUnchosen = (field, values) => (field.type === 'rows'
    ? values[field.key].some((row) => field.of.some((one) => isUnchosen(one, row)))
    : values[field.key] === UNCHOSEN);

/** The pickers somebody typed in and chose nothing from, by label. What was typed would be lost without a word. */
export const notChosen = (fields, values) => shownFields(fields, values).filter((field) => isUnchosen(field, values)).map(({ label }) => label);

/**
 * What must be filled in and is not, by its label. The server's own word for it is a column's name.
 *
 * @param {string} [inEnglish] said after the label where only the English is missing
 */
export const stillNeeded = (fields, values, inEnglish = null) => shownFields(fields, values).flatMap((field) => {
    if (!field.required || isUnchosen(field, values)) return [];
    const filledIn = sendable([field], values);

    if (Object.keys(filledIn).length === 0) return [field.label];
    if (field.required !== 'english' || field.key in filledIn) return [];

    return [inEnglish ? `${field.label} (${inEnglish})` : field.label];
});

/** The same boxes by their keys, so that each can say it where it stands. */
export const keysNeeded = (fields, values) => shownFields(fields, values).filter((field) => stillNeeded([field], values).length > 0).map(({ key }) => key);

/** One value as it is compared: `1000`, `"1000.000"` and `1000.0` are one amount. */
function plainly(value) {
    if (Array.isArray(value)) return [...value].map(String).sort().join();

    return String(written(value ?? '')).trim();
}

/** What of a body differs from what the form opened with, for a request that leaves the rest as it is. */
export const whatChanged = (body, held) => Object.fromEntries(Object.entries(body).filter(([key, value]) => plainly(value) !== plainly(held[key])));

/** A percentage as a part of one, or as it was typed where it is no figure. */
const partOfOne = (percent) => (percent === '' || !Number.isFinite(Number(percent)) ? percent : Number(percent) / 100);

/** The body of the request: only the fields on show, and only what somebody filled in or took away. */
export function sendable(fields, values, held = {}) {
    const body = {};
    const put = (key, value) => {
        if (!unsaid(value)) body[key] = value;
        else if (!unsaid(held[key])) body[key] = null;
    };
    const words = (key) => put(key, String(values[key] ?? '').trim());

    for (const field of shownFields(fields, values)) {
        const value = values[field.key];

        if (field.type === 'both' || field.type === 'bothLong') twoOf(field).forEach(words);
        else if (field.type === 'password' || field.type === 'kept') put(field.key, value);
        else if (field.type === 'code') put(field.key, plainNumber(value));
        // One that nobody touched goes back as it came, with every place the server keeps of it.
        else if (field.type === 'number' || field.type === 'percent') put(field.key, plainNumber(!unsaid(held[field.key]) && value === written(held[field.key]) ? held[field.key] : value));
        else if (field.type === 'share') put(field.key, partOfOne(plainNumber(value)));
        else if (field.type === 'yes_no') put(field.key, { yes: true, no: false }[value]);
        else if (LISTS.includes(field.type)) {
            const still = value.filter((one) => offers(field, values, one));
            if (still.length > 0 || held[field.key]?.length > 0) body[field.key] = still;
        }
        else if (field.type === 'rows') {
            const says = field.of.filter(({ type }) => type !== 'kept');
            const rows = value.filter((row) => Object.keys(sendable(says, row)).length > 0).map((row) => sendable(field.of, row));
            if (rows.length > 0 || held[field.key]?.length > 0) body[field.key] = rows;
        }
        else if (field.type === 'money') {
            const amount = plainNumber(value);
            put(field.key, amount);
            put(field.currency, amount === '' ? '' : String(values[field.currency] ?? '').trim().toUpperCase());
        } else if (field.type === 'pick' || field.type === 'file') put(field.key, value === UNCHOSEN ? '' : value);
        else if (field.type === 'choice') put(field.key, chosen(field, values, held));
        else words(field.key);
    }

    return body;
}

/** A form no longer than this is read at one glance, and folding a part of it would only hide something. */
const AT_ONE_GLANCE = 6;
/** Fewer than this are not worth a line of their own. */
const WORTH_FOLDING = 3;

/**
 * What of a form stands in sight, and the rest that waits behind one line.
 *
 * The rest is the run at its end that nobody has to fill. A box that came because of an answer above it is about that
 * answer and stays beside it. `rest` on a field settles it either way.
 *
 * @param {object[]} shown the fields drawn now, in their order
 * @returns {{ inSight: object[], rest: object[] }}
 */
export function inSightAndRest(shown) {
    if (shown.some(({ rest }) => rest)) return { inSight: shown.filter(({ rest }) => !rest), rest: shown.filter(({ rest }) => rest) };

    const mayWait = ({ rest, required, when }) => rest === undefined && !required && !when;
    let from = shown.length;
    while (from > 0 && mayWait(shown[from - 1])) from -= 1;
    if (from === 0 || shown.length <= AT_ONE_GLANCE || shown.length - from < WORTH_FOLDING) return { inSight: shown, rest: [] };

    return { inSight: shown.slice(0, from), rest: shown.slice(from) };
}

/** Whether a box holds anything, with its second language where it has one. */
export const isFilled = (field, values) => twoOf(field).some((key) => {
    const held = values[key];

    return Array.isArray(held) ? held.some((one) => typeof one !== 'object' || Object.values(one ?? {}).some((value) => !unsaid(value) && value.length !== 0)) : !unsaid(held);
});
