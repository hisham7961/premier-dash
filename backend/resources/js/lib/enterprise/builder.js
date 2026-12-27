/*
 * A step of a connector as boxes of a form, and back.
 *
 * What a step holds comes from the server as it stands in the description. The words of it that somebody writes often
 * have a box each; everything else of the step stays in one text beside them, so nothing is lost and nothing is hidden.
 */
export const TONES = { waiting: 'warning', in_force: 'positive', refused: 'danger', stopped: 'danger', open: 'brand', reading: 'info' };

/** How the sure of a proposed line looks. */
export const SURE = { sure: 'positive', likely: 'info', guess: 'warning' };

/** The boxes of each step: `at` is the place in the step, or in the part of one dataset. */
export const BOXES = {
    system: { own: [
        { at: 'names.en', as: 'text' }, { at: 'names.ar', as: 'text' }, { at: 'area', as: 'choice', of: 'areas', options: ['own', 'commerce', 'marketing', 'payments', 'banking', 'logistics', 'technology'] },
        { at: 'api.version', as: 'text' }, { at: 'api.read_on', as: 'day' },
    ] },
    host: { own: [{ at: 'hosts', as: 'lines', code: true }] },
    sign_in: { own: [
        { at: 'auth.kind', as: 'choice', of: 'signsIn', options: ['bearer', 'header', 'basic', 'query', 'client', 'refresh', 'signed', 'none'] }, { at: 'auth.name', as: 'text', code: true, when: (part) => ['header', 'query'].includes(part.auth?.kind) },
        { at: 'auth.reads', as: 'lines', code: true }, { at: 'auth.how.en', as: 'long' }, { at: 'auth.how.ar', as: 'long' },
    ] },
    account: { own: [
        { at: 'probe.path', as: 'text', code: true }, { at: 'probe.must', as: 'lines', code: true }, { at: 'sources.kind', as: 'choice', of: 'sourceKinds', options: ['store', 'marketplace', 'ad_account', 'web_property', 'payment_account', 'bank_account', 'carrier', 'warehouse', 'project', 'app', 'system'] },
        { at: 'sources.one.key', as: 'text', code: true }, { at: 'sources.one.name', as: 'text', code: true }, { at: 'sources.one.currency', as: 'text', code: true }, { at: 'sources.one.zone', as: 'text', code: true },
    ] },
    questions: { dataset: [{ at: 'ask.path', as: 'text', code: true }, { at: 'rows', as: 'text', code: true, keepsEmpty: true }, { at: 'ask.query', as: 'pairs', code: true }, { at: 'ask.size', as: 'number' }] },
    pages: { dataset: [
        { at: 'pages.kind', as: 'choice', of: 'pageKinds', options: ['none', 'number', 'offset', 'cursor', 'link', 'address', 'days'] }, { at: 'pages.param', as: 'text', code: true, when: (part) => ['number', 'offset', 'cursor'].includes(part.pages?.kind) },
        { at: 'pages.next', as: 'text', code: true, when: (part) => ['cursor', 'address'].includes(part.pages?.kind) }, { at: 'pages.more', as: 'text', code: true, when: (part) => part.pages?.kind === 'cursor' }, { at: 'pages.from', as: 'number', when: (part) => part.pages?.kind === 'number' },
    ] },
    changes: { dataset: [{ at: 'by.kind', as: 'choice', of: 'marks', options: ['changed', 'day', 'cursor', 'none', 'numbers'] }, { at: 'by.overlap_minutes', as: 'number', when: (part) => part.by?.kind === 'changed' }, { at: 'by.overlap_days', as: 'number', when: (part) => part.by?.kind === 'day' }, { at: 'days.back', as: 'number' }] },
    rhythm: { own: [{ at: 'limits.every_ms', as: 'number' }, { at: 'limits.again_after', as: 'text', code: true }, { at: 'limits.a_day', as: 'number' }], dataset: [{ at: 'every_minutes.least', as: 'number' }, { at: 'every_minutes.usual', as: 'number' }] },
    fields: {}, messages: {},
};

const isMap = (one) => one !== null && typeof one === 'object' && !Array.isArray(one);
const copy = (one) => JSON.parse(JSON.stringify(one ?? {}));

/** What stands at a place, or undefined. */
export const valueAt = (part, at) => at.split('.').reduce((one, name) => (isMap(one) ? one[name] : undefined), part);

/** The step with another value at a place. Undefined takes it out, and a part that is empty then goes with it. */
export function withAt(part, at, value) {
    const [first, ...rest] = at.split('.');
    const next = isMap(part) ? { ...part } : {};
    const within = rest.length === 0 ? value : withAt(next[first], rest.join('.'), value);

    if (within === undefined || (rest.length > 0 && isMap(within) && Object.keys(within).length === 0)) delete next[first];
    else next[first] = within;

    return next;
}

/** What a box shows of a value. */
export function shown(value, box) {
    if (box.as === 'lines') return (Array.isArray(value) ? value : []).join('\n');
    if (box.as === 'pairs') return Object.entries(isMap(value) ? value : {}).map(([name, one]) => `${name} = ${one}`).join('\n');

    return value === undefined || value === null || typeof value === 'object' ? '' : String(value);
}

/** What was typed in a box as it stands in the description. An empty box is nothing, except where empty means something. */
export function typed(text, box) {
    const plain = String(text ?? '').trim();
    const lines = plain.split('\n').map((line) => line.trim()).filter(Boolean);

    if (box.as === 'lines') return lines;
    if (box.as === 'pairs') return lines.length === 0 ? undefined : Object.fromEntries(lines.map((line) => line.split(/\s*=\s*/, 2)).map(([name, one]) => [name, one ?? '']));
    if (plain === '') return box.keepsEmpty ? '' : undefined;
    if (box.as === 'number') return /^\d{1,12}$/.test(plain) ? Number(plain) : plain;

    return plain;
}

/** A value that no box could show whole stays in the text: a query with a list in it, a place told in several ways. */
const fits = (value, box) => value === undefined || (box.as === 'lines' ? Array.isArray(value) && value.every((one) => typeof one === 'string') : box.as === 'pairs' ? isMap(value) && Object.values(value).every((one) => typeof one === 'string') : typeof value !== 'object');

/** The boxes that stand for a part as it is now. */
export const boxesFor = (boxes, part) => (boxes ?? []).filter((box) => (box.when === undefined || box.when(part)) && fits(valueAt(part, box.at), box));

/** What of a part has no box, as text. */
export function restOf(part, boxes) {
    const rest = boxes.reduce((left, { at }) => withAt(left, at, undefined), copy(part));

    return Object.keys(rest).length === 0 ? '' : JSON.stringify(rest, null, 2);
}

/** The part again: the boxes over the text beside them. Null where the text is no JSON. */
export function whole(rest, boxes, values) {
    let base = {};

    if (rest.trim() !== '') {
        try { base = JSON.parse(rest); } catch { return null; }
        if (!isMap(base)) return null;
    }

    return boxes.reduce((part, box) => withAt(part, box.at, typed(values[box.at], box)), base);
}

/** How a value is read, among those that need no further word. */
export const READ_AS = ['', 'money', 'money:minor', 'money:100', 'money:micro', 'decimal', 'integer', 'flag', 'moment', 'moment:unix', 'moment:ms', 'day', 'currency', 'country', 'person:customer', 'one_of'];

/** One field of a map as a row: where it stands, how it is read, which word means which; `more` is what fits none of these. */
export function fieldOf(entry) {
    if (entry === undefined) return { place: '', as: '', words: '', more: '' };
    if (typeof entry === 'string') return { place: entry, as: '', words: '', more: '' };

    if (Array.isArray(entry) && entry.length === 2 && READ_AS.includes(entry[1]) && entry[1] !== 'one_of' && typeof entry[0] === 'string') return { place: entry[0], as: entry[1], words: '', more: '' };
    // As PHP writes a list with a name in it: {"0": place, "one_of": {…}}.
    if (isMap(entry) && typeof entry[0] === 'string' && isMap(entry.one_of) && Object.keys(entry).length === 2) return { place: entry[0], as: 'one_of', words: Object.entries(entry.one_of).map(([theirs, ours]) => `${theirs} = ${ours}`).join('\n'), more: '' };

    return { place: '', as: '', words: '', more: JSON.stringify(entry) };
}

/** The row as it stands in the map, undefined where nothing is told; null where the further words are no JSON. */
export function entryOf({ place, as, words, more }) {
    if (more.trim() !== '') {
        try { return JSON.parse(more); } catch { return null; }
    }
    if (place.trim() === '') return undefined;
    if (as === '') return place.trim();
    if (as === 'one_of') return { 0: place.trim(), one_of: typed(words, { as: 'pairs' }) ?? {} };

    return [place.trim(), as];
}

/** A value of a preview as a person reads it. */
export const readable = ({ type, value }, yes, no, kept) => (value === null ? '' : type === 'flag' ? (value ? yes : no) : ['person', 'private'].includes(type) ? kept : typeof value === 'object' ? JSON.stringify(value) : String(value));
