/*
 * How what is said is read and sent: the record of a meeting in the order it came, what can be pointed to, and
 * the bodies of the requests. Nothing is worked out here that the server says.
 */
import { asWritten, inLocale } from '../bilingual.js';

/** The kinds a person writes. An answer to a message has its own, further down. */
export const MESSAGE_KINDS = ['note', 'request', 'evidence', 'clarification', 'review', 'escalation', 'handover'];
export const ANSWER_KINDS = ['answer', 'clarification', 'evidence', 'note', 'request', 'escalation'];
export const POINT_KINDS = ['said', 'question', 'evidence', 'option', 'disagreement', 'decision', 'action'];

/** One press sent twice, or once more after the connection broke, is one of it. */
export const keyOfAClick = () => `web-${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 10)}`;

export const isAnEmployee = (id) => String(id ?? '').startsWith('d');
/** `u7` and `d12` as the numbers they stand for. */
export const numberOf = (id) => Number(String(id).slice(1));

/** `result:9` as `{ kind, id }`. */
export function pointed(value) {
    const [kind, id] = String(value ?? '').split(':');

    return kind && Number(id) > 0 ? { kind, id: Number(id) } : null;
}
/** The rows of a form in which records are pointed to, each once. */
export const refsOf = (rows) => [...new Set((rows ?? []).map(({ ref }) => ref).filter(Boolean))].map(pointed).filter(Boolean);

export const everyPoint = (minutes) => ['said', 'evidence', 'questions', 'options', 'disagreements', 'decisions', 'actions'].flatMap((name) => minutes[name].filter(({ id, by }) => id !== null && by !== undefined));
/** What was said in answer to one point, in the order it came. */
export const answersTo = (minutes, id) => everyPoint(minutes).filter(({ answers }) => answers === id).sort((one, other) => one.id - other.id);

/**
 * What was said, found and laid before a meeting, in the order it came. What an employee found stands at the hour
 * of its result, and what answers another point stands beneath that one.
 */
export function recordOf(minutes) {
    const there = new Set(everyPoint(minutes).map(({ id }) => id));
    const points = [['said', 'said'], ['evidence', 'evidence']].flatMap(([kind, name]) => minutes[name]
        .filter(({ id, by, answers }) => id !== null && by !== undefined && !there.has(answers)).map((point) => ({ key: `point-${point.id}`, kind, at: point.at, point })));
    const found = minutes.employees.filter(({ gave }) => gave !== null).map((one) => ({ key: `found-${one.who.id}`, kind: 'found', at: one.gave.as_of, found: one }));

    return [...points, ...found].sort((one, other) => String(one.at).localeCompare(String(other.at)));
}
/** One list of the minutes without what stands beneath another point already. */
export function onTheirOwn(minutes, name) {
    const there = new Set(everyPoint(minutes).map(({ id }) => id));

    return minutes[name].filter(({ answers }) => answers === undefined || !there.has(answers));
}
/** What was laid before it when it was called: records, and nobody's words. */
export const papersOf = (minutes) => minutes.evidence.filter(({ by }) => by === undefined);

/** Who can be chosen, by name and by what they are, so that nobody takes an employee for a colleague. */
export const namesOf = (people, t, locale) => people.map((one) => ({ value: one.id, label: `${asWritten(inLocale(one, 'name', locale))} (${t(`workforce.parts.being.${one.being === 'ai' ? 'ai' : 'human'}`)})` }));

/** What a call for a meeting sends. `asked` is what each employee has to find out, by its id. */
export function meetingFrom(form, { who, asked, moment, key }) {
    const about = pointed(form.about);
    const limits = Object.fromEntries([['seconds', form.minutes ? Number(form.minutes) * 60 : null], ['pages', form.pages ? Number(form.pages) : null]].filter(([, value]) => value));
    const evidence = refsOf(form.evidence);

    return {
        subject: form.subject, aim: form.aim, kind: form.kind, key, keeps_words: form.keeps_words === true,
        people: who.filter((id) => !isAnEmployee(id)).map(numberOf),
        employees: who.filter(isAnEmployee).map((id) => ({ id: numberOf(id), ...(asked[id]?.trim() ? { asked_for: asked[id].trim() } : {}) })),
        agenda: String(form.agenda ?? '').split('\n').map((line) => line.trim()).filter(Boolean),
        ...(about ? { about } : {}), ...(evidence.length > 0 ? { evidence } : {}),
        ...(form.when === 'later' ? { starts_at: moment } : {}), ...(Object.keys(limits).length > 0 ? { limits } : {}),
    };
}
