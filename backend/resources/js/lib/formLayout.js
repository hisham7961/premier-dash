/*
 * How an authority wants the file of a form laid out: what stands where, in the order the file has
 * it, and one place of it as the boxes that describe it hold it.
 *
 * The server keeps the places as one ordered list and takes it whole, as it does the fields of a form.
 * Whatever counts or repeats something names it by its key, which nobody is asked for.
 */
import { FACTS_THAT_ARE_DAYS } from './formDefinition.js';

/** The other facts are numbers and codes. */
const FACTS_THAT_ARE_NAMES = ['entity.name', 'entity.name_ar'];

export const KINDS = ['xml', 'fixed', 'sheet'];
export const SHEETS = ['csv', 'xlsx'];
export const SEPARATORS = ['comma', 'semicolon', 'tab', 'bar'];
export const CHARACTERS = ['utf_8', 'utf_8_marked', 'ascii', 'windows_1256', 'iso_8859_6'];
export const LINE_ENDS = ['crlf', 'lf', 'none'];
export const TYPES = ['money', 'number', 'text', 'date'];
export const MARKS = ['point', 'comma', 'none'];
export const ROUNDINGS = ['none', 'half_up', 'down', 'up'];
export const SIGNS = ['before', 'after', 'apart', 'none'];
export const ALIGNS = ['left', 'right'];
export const DAYS = ['YYYY-MM-DD', 'YYYYMMDD', 'YYYY/MM/DD', 'DD/MM/YYYY', 'DD-MM-YYYY', 'DD.MM.YYYY', 'DDMMYYYY', 'YYMMDD', 'YYYY-MM', 'YYYYMM', 'MM/YYYY', 'MMYYYY', 'YYYY', 'MM', 'DD', 'Q'];

/** What can be said of the field that something is written again for. */
const OF_EACH = ['each_key', 'each_label', 'each_label_ar', 'each_value', 'each_sign', 'each_currency'];
const OF_A_FIELD = ['field', 'sign', 'currency'];
/** What is there whatever the filing says. */
const ALWAYS_THERE = ['text', 'count', 'number', 'record_type'];
/** The rows of a sheet have no key of their own to be counted by. */
const ROWS = 'rows';

/** A day as it is written that way, which says more than the letters it is asked for in. */
export const exampleOf = (day) => day.replace('YYYY', '2026').replace('YY', '26').replace('MM', '11').replace('DD', '30');

const isAnAmount = (field) => field !== undefined && field.source !== 'fact' && ['money', 'number'].includes(field.type);
const inside = ({ places }, key) => places.filter((place) => place.inside === key);
export const elementOf = ({ places }, key) => places.find((place) => place.key === key);
export const recordOf = ({ settings }, key) => (settings.records ?? []).find((record) => record.key === key);
export const recordName = (record) => record?.name || record?.type || record?.key || '';

/** An element with everything that stands in it, itself first. */
export const wholeOf = (one, place) => [place, ...inside(one, place.key).flatMap((within) => wholeOf(one, within))];

/** Where an element stands, the way the server names it: `Return/Period/@from`. */
export function pathOf(one, place) {
    const above = place.inside ? elementOf(one, place.inside) : null;

    return `${above ? `${pathOf(one, above)}/` : ''}${place.attribute ? '@' : ''}${place.name}`;
}

/** Every place in the order the file has it. */
export function inOrder(one) {
    if (one.kind === 'fixed') {
        return (one.settings.records ?? []).flatMap(({ key }) => one.places.filter(({ record }) => record === key).sort((a, b) => a.position - b.position));
    }
    if (one.kind === 'sheet') return one.places;

    // An attribute is written before whatever stands in its element.
    const under = (key) => {
        const all = inside(one, key);

        return [...all.filter(({ attribute }) => attribute), ...all.filter(({ attribute }) => !attribute)].flatMap((place) => [place, ...under(place.key)]);
    };

    return under(null);
}

/** What is written again for each field of some kinds, by the key it is counted by. */
export function repeatedIn({ kind, settings, places }) {
    if (kind === 'sheet') return settings.each?.length > 0 ? [{ key: ROWS, each: settings.each }] : [];

    return (kind === 'fixed' ? settings.records ?? [] : places).filter(({ each }) => each?.length > 0);
}

/** The kinds of field that this place is written again for, or none where it stands once. */
function eachAround(one, { record, inside: above, each }) {
    if (one.kind === 'sheet') return one.settings.each ?? [];
    if (one.kind === 'fixed') return recordOf(one, record)?.each ?? [];
    if (each?.length > 0) return each;
    const outer = above ? elementOf(one, above) : null;

    return outer ? eachAround(one, outer) : [];
}

/** What can go into a place there. */
export const sourcesFor = (one, values) => [
    'field', 'sign', 'currency', 'fact', 'text',
    ...(one.kind === 'fixed' || repeatedIn(one).length > 0 ? ['count'] : []),
    ...(one.kind === 'fixed' || eachAround(one, values).length > 0 ? ['number'] : []),
    ...(one.kind === 'fixed' ? ['record_type'] : []),
    ...(eachAround(one, values).length > 0 ? OF_EACH : []),
    'nothing',
];

/** What kinds of answer may stand in a place: an amount, a day or words. How each is written is asked only where it can. */
export function heldBy(one, values) {
    const field = one.fields.find(({ key }) => key === values.field);
    const types = {
        field: () => (field === undefined ? [] : [isAnAmount(field) ? 'amount' : field.type === 'date' ? 'day' : 'words']),
        fact: () => [FACTS_THAT_ARE_DAYS.includes(values.fact) ? 'day' : 'words'],
        text: () => ['words'],
        each_value: () => eachAround(one, values).map((type) => ({ money: 'amount', number: 'amount', date: 'day' }[type] ?? 'words')),
        each_label: () => ['words'],
        each_label_ar: () => ['words'],
    }[values.source]?.() ?? [];

    return { amount: types.includes('amount'), day: types.includes('day'), words: types.includes('words') };
}

export const isOfAField = ({ source }) => OF_A_FIELD.includes(source);
export const canBeMissing = ({ source }) => !ALWAYS_THERE.includes(source);
/** The fields a place may take: any of them, or for a sign and a currency only the amounts. */
export const fieldsFor = (one, { source }) => (source === 'field' ? one.fields : one.fields.filter(isAnAmount));

/** The elements another can stand in: none that says something itself, unless it is an attribute that goes in, and none that stands in the first. */
export function elementsFor(one, attribute, itself = null) {
    const own = itself === null ? [] : wholeOf(one, itself).map(({ key }) => key);

    return one.places.filter((place) => !place.attribute && !own.includes(place.key) && (attribute || place.source === 'nothing'));
}

/** The next key nobody uses. */
export function freeKey(rows, letter) {
    const taken = rows.map(({ key }) => key);
    let number = rows.length + 1;
    while (taken.includes(letter + number)) number += 1;

    return letter + number;
}

/** The box that holds what a place takes, by what kind of thing it is. */
const BOX = { field: 'field', sign: 'field', currency: 'field', fact: 'fact', count: 'counted', number: 'counted' };
/** The places another one can be put after: those of its element, or the columns. */
export const besides = (one, itself, above) => one.places.filter((place) => place !== itself && !place.attribute && (one.kind === 'sheet' || place.inside === above));

/** What the boxes open with: the place at hand, or a new one that goes on where the last one ended. */
export function boxesOfPlace(one, place = null) {
    if (place !== null) {
        const before = besides(one, null, place.inside ?? null);

        return { ...place, [BOX[place.source] ?? 'from']: place.from, dropped: place.without === 'out', after: before[before.indexOf(place) - 1]?.key };
    }

    const last = one.places.at(-1);
    const source = one.places.length === 0 && one.kind === 'xml' ? 'nothing' : 'field';

    if (one.kind === 'fixed') {
        const record = last?.record ?? one.settings.records[0]?.key;
        const ends = one.places.filter((held) => held.record === record).map((held) => held.position + held.width);

        return { source, record, position: Math.max(1, ...ends) };
    }

    const above = last?.inside ?? last?.key;

    return { source, inside: one.kind === 'xml' ? above : undefined, after: besides(one, null, above).at(-1)?.key };
}

/** Whether what is written here is a number: an amount, a count, or one that was given to the entity. */
function holdsANumber(one, values) {
    const held = heldBy(one, values);

    return ['count', 'number'].includes(values.source) || held.amount || (values.source === 'fact' && held.words && !FACTS_THAT_ARE_NAMES.includes(values.fact));
}

/** The whole list with the place as it was filled in, where it was asked to stand. */
export function withPlace(one, place, { after, field, fact, counted, dropped, ...said }) {
    const written = {
        ...said,
        key: place?.key ?? freeKey(one.places, 'p'),
        from: { field, fact, counted }[BOX[said.source]] ?? null,
        // What only holds others has nothing of its own to miss.
        ...(said.source === 'nothing' ? { without: dropped ? 'out' : 'blank' } : {}),
        // Noughts stand before a number. After it they would make it larger.
        ...(one.kind === 'fixed' && said.filling === '0' && holdsANumber(one, { ...said, field, fact }) ? { align: 'right' } : {}),
    };
    const others = one.places.filter((held) => held !== place);
    // A position says itself where it stands, and an attribute stands before whatever is in its element.
    const at = one.kind === 'fixed' || said.attribute ? others.length : others.findIndex(({ key }) => key === after) + 1;

    return [...others.slice(0, at), written, ...others.slice(at)];
}

export function withoutPlace(one, place) {
    const gone = wholeOf(one, place);

    return one.places.filter((held) => !gone.includes(held));
}

/**
 * The places for another version of the form. What took a field that one does not have is left empty,
 * and never filled from another.
 */
export const carriedTo = (places, fields) => places.map((place) => (isOfAField(place) && place.from !== null && !fields.some(({ key }) => key === place.from)
    ? { ...place, source: 'nothing', from: null }
    : place));

/** The columns of a file of fixed width, numbered: a digit at every ten. */
export const rulerFor = (text) => Array.from(
    { length: Math.max(0, ...text.split(/\r?\n/).map((line) => line.length)) },
    (_, at) => ((at + 1) % 10 === 0 ? String((at + 1) / 10).at(-1) : (at + 1) % 5 === 0 ? '+' : '.'),
).join('');
