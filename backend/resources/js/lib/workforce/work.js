/*
 * What the pages of work make of the answers of the server: one row for every piece of work, whichever center
 * it stands in, the fields a kind of work asks for, and what is sent back.
 */
import { asWritten, inLocale, saidIn } from './../bilingual.js';

/** The parts of the board, in the order they are read in. */
export const PARTS = ['now', 'held_up', 'next', 'done'];
/** Where a piece of work comes from. */
export const FROM = ['workforce', 'law', 'strategy'];
/** The states of a result, those that count first. */
export const RESULT_STATES = ['passed', 'in_review', 'made', 'sent_back', 'refused', 'kept_back'];

/** The stages in which something may change by itself, so that the page looks again. */
const MOVES = ['queued', 'running', 'stopping', 'retry_scheduled'];

/** Whether something of it goes on by itself now. A page asks again only while it does. */
export const isMoving = (order) => MOVES.includes(order?.stage) || ['running', 'stopping'].includes(order?.run?.state);

/**
 * A piece of work as `OrderRow` draws it: by its order in this office, or, where another center has it, by its task.
 *
 * @param {object} row of `GET tasks`: `{ id, from, title, is_closed_to_you, state, due, who, order, to }`
 * @param {(key: string) => string} word of `workforce.work`
 */
export function rowOf(row, word) {
    const { order, from } = row;
    const isKept = row.is_closed_to_you || order?.is_closed_to_you === true;
    const named = isKept ? { title: word('closedTitle'), title_ar: null } : { title: row.title, title_ar: null };
    const about = from === 'workforce' ? null : word(`from.${from}`);

    if (order) return { ...order, ...named, key: `t${row.id}`, from: about, noSteps: order.steps_known === null };

    return { key: `t${row.id}`, id: row.id, ...named, of: 'task', stage: row.state, why: row.reason, who: row.who, steps_done: null, steps_known: null, due: row.due, is_overdue: false, priority: null, to: row.to, from: about, noSteps: true };
}

const TYPES = { choice: 'choice', day: 'date', number: 'number', yes_or_no: 'yes_no', list: 'words', text: 'text' };
/** The box of a field, apart from the others of the form it stands in. */
const boxOf = (name) => `asks_${name}`;

/** The fields a kind of work or a question asks for, as `lib/formFields.js` describes them. */
export const boxesOf = (fields, locale) => (fields ?? []).map((field) => ({
    key: boxOf(field.name), type: TYPES[field.type] ?? 'text', label: saidIn(field.label, locale) ?? field.name, required: field.is_needed === true,
    ...(field.choices ? { options: field.choices.map(({ value, label }) => ({ value: String(value), label: saidIn(label, locale) ?? String(value) })) } : {}),
}));

/** What was filled in, by the names the server asked with and in the values it offered. */
export function answersIn(fields, body) {
    const told = {};

    for (const { name, type, choices } of fields ?? []) {
        const value = body[boxOf(name)];
        if (value === undefined || value === null || value === '') continue;
        if (choices) told[name] = choices.find((one) => String(one.value) === String(value))?.value ?? value;
        else told[name] = type === 'number' && /^-?\d+$/.test(String(value)) ? Number(value) : value;
    }

    return told;
}

/** The beginning of what somebody wrote, as a title: its first sentence or line, cut at a word. */
export function titleFrom(words, most = 80) {
    const first = String(words ?? '').trim().split(/\n|(?<=[.!?؟])\s/)[0].replace(/[.!?؟]+$/u, '').trim();
    if (first.length <= most) return first;
    const cut = first.slice(0, most);

    return `${cut.slice(0, cut.lastIndexOf(' ') > 20 ? cut.lastIndexOf(' ') : most).trim()}…`;
}

/** What `POST orders` takes, from what the form holds. */
export function orderFrom(body, { to, task = null, about = {}, method = null, companies = [], resultMeant, key }) {
    const period = Object.fromEntries([['from', body.period_from], ['to', body.period_to]].filter(([, day]) => day));
    const skill = method ? answersIn(method.fields, body) : {};
    const chosen = (body.companies ?? []).map(Number);
    const input = {
        ...(method ? { method: method.key } : {}), ...(Object.keys(skill).length > 0 ? { skill } : {}), ...(Object.keys(period).length > 0 ? { period } : {}),
        ...(chosen.length > 0 && chosen.length < companies.length ? { companies: chosen } : {}),
    };
    const own = ['detail', 'due_on', 'priority', 'risk', 'reviewer', 'expected_outcome'].filter((name) => body[name]).map((name) => [name, body[name]]);

    return {
        ...about, ...(task ? { task: task.id } : { title: body.title || titleFrom(body.purpose) }), purpose: body.purpose, ...(to ? { to } : {}),
        ...(body.department ? { department: Number(body.department) } : {}), ...(body.responsible ? { responsible: Number(String(body.responsible).replace(/^u/, '')) } : {}),
        ...Object.fromEntries(own), ...(Object.keys(input).length > 0 ? { input } : {}), expects: { result: body.result || resultMeant }, key,
    };
}

/** What a figure or a cell of a result is drawn with: money, a count, a share, or the reason why there is none. */
export function valueOf(one) {
    if (one === null || one === undefined || typeof one !== 'object') return { kind: 'text', text: one ?? null };
    if (one.value === null || one.value === undefined || one.unknown) return { kind: 'none', why: one.unknown ?? null };
    if (one.unit === 'money' || one.currency) return { kind: 'money', value: String(one.value), currency: one.currency, estimated: one.estimated === true };
    const isFigure = /^-?\d+(\.\d+)?$/.test(String(one.value));

    return { kind: isFigure ? (['percent', 'share'].includes(one.unit) ? one.unit : 'count') : 'text', text: String(one.value), value: String(one.value), unit: one.unit ?? null, estimated: one.estimated === true };
}

const ASKED = ['say_first', 'say_which_work'];

/**
 * The note that stands with a piece of work, for this reader. What an employee has to know first is written by the
 * platform, a line in each language; what a person wrote stays whole.
 */
export function noteOf(order, locale) {
    return ASKED.includes(order.why?.key) ? askedIn(order.note, locale) : order.note ?? null;
}

/** A question the platform asks for an employee: the first line is in Arabic and the second in English. */
export function askedIn(question, locale) {
    const [ar, en, ...more] = (question ?? '').split('\n');

    return en && more.length === 0 ? (locale === 'ar' ? ar : en) : question ?? null;
}

/**
 * What handing a piece of work on asks: whoever takes it, what was done and what is open, and who looks at it then. The
 * server wants a person for that where the work is sensitive, or where a person takes on what an AI employee looked at.
 *
 * @param {Array<object>} rows whom work can be given to there
 * @param {{who?: {id: string}|null}} order
 */
export function handsOn(rows, order, { t, locale }) {
    const word = (key) => t(`workforce.work.acts.${key}`);
    const named = (some) => rows.filter((one) => !one.held && some(one))
        .map((one) => ({ value: one.id, label: [asWritten(inLocale(one, 'name', locale)), inLocale(one, 'title', locale) ?? t(`workforce.parts.being.${one.being}`)].join(locale === 'ar' ? '، ' : ', ') }));

    return [
        { key: 'to', type: 'choice', label: word('to'), required: true, wide: true, options: named(({ id }) => id !== order.who?.id) },
        { key: 'done', type: 'long', label: word('done'), required: true }, { key: 'open', type: 'long', label: word('openStill') },
        { key: 'reviewer', type: 'choice', label: word('looksAt'), hint: word('looksAtHint'), wide: true, options: named((one) => one.may_review) },
    ];
}
