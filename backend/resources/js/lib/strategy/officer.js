/*
 * The strategy adviser: how its states look, how a day is put in order, and its mandate as a form that opens
 * on what holds now and sends what the server reads.
 */
import { formatNumber } from '../format.js';
import { sentenceOf } from './words.js';

export const STAND_TONES = { at_work: 'info', rests_until_due: 'positive', never_worked: 'neutral', paused: 'warning', stopped: 'danger', mandate_ended: 'warning' };
export const RUN_TONES = { open: 'info', ended: 'neutral', stopped: 'warning' };
export const MANDATE_TONES = { proposed: 'info', in_force: 'positive', refused: 'warning', withdrawn: 'neutral', replaced: 'neutral', laid_down: 'neutral' };
export const WORK_TONES = {
    waiting: 'neutral', waits_for_a_yes: 'warning', at_work: 'info', done: 'positive', nothing: 'neutral', partly: 'warning', refused: 'warning', failed: 'danger', left_out: 'neutral',
};

/** What a light of a day looks like: hatched has not happened yet, hollow was left out. */
export const WORK_HUES = {
    waits_for_a_yes: 'lime', failed: 'coral', refused: 'amber', partly: 'amber', at_work: 'azure', done: 'teal', waiting: 'none', nothing: 'rest', left_out: 'hollow',
};

/** The work of a day in the order it is read in: what asks for an answer first, then what did not succeed. */
const GROUPS = { asks: ['waits_for_a_yes'], open: ['failed', 'refused', 'partly'], now: ['at_work'], done: ['done'], next: ['waiting'], nothing: ['nothing'], left: ['left_out'] };
/** Those that are only opened by whoever looks for them. */
export const FOLDED = ['next', 'nothing', 'left'];

export const inGroups = (steps) => Object.entries(GROUPS)
    .map(([key, states]) => ({ key, steps: steps.filter(({ state }) => states.includes(state.key)) }))
    .filter(({ steps: its }) => its.length > 0);

/** What a day came to, by state and in the order above: `[{ state, many }]`. */
export const countsOf = (byState) => Object.values(GROUPS).flat().filter((state) => byState[state] > 0).map((state) => ({ state, many: byState[state] }));

/** Entries of a list in the order they came, those under one sentence together: `[{ says, items }]`. */
export function bySentence(items) {
    const groups = new Map();
    for (const one of items) {
        const key = one.says?.key ?? '';
        groups.set(key, { says: one.says, items: [...(groups.get(key)?.items ?? []), one] });
    }

    return [...groups.values()];
}

/**
 * What a new mandate would change of the one that holds, line by line: `[{ key, name, now, then, duty? }]`. `words` says a duty, a
 * way of doing it and every other line in the language of the reader; what stays as it is is left out.
 */
export function mandateChanges(officer, words) {
    const { proposed, terms, mandate } = officer, { duties, modes } = officer.choices;
    const mode = (key) => { const found = modes.find((one) => one.key === key); return found ? words.sentence(found) : key; };
    const lines = (of, one) => Object.fromEntries(words.facts(of, one).filter(({ key }) => !['proposed', 'approved', 'because', 'refused', 'refusedBecause'].includes(key)).map((fact) => [fact.key, fact]));
    const before = lines(terms, mandate), after = lines(proposed.terms, proposed);

    return [
        ...duties.filter(({ key }) => terms.duties[key] !== proposed.terms.duties[key])
            .map(({ key, name }) => ({ key: `duty_${key}`, name: words.sentence(name), now: mode(terms.duties[key]), then: mode(proposed.terms.duties[key]), duty: proposed.terms.duties[key] })),
        ...Object.values(after).filter(({ key, value }) => before[key]?.value !== value).map(({ key, label, value }) => ({ key, name: label, now: before[key]?.value ?? null, then: value })),
    ];
}

const HOURS = Array.from({ length: 24 }, (_, hour) => `${String(hour).padStart(2, '0')}:00`);

/** The boxes of a mandate: what it does with each duty, its limits, its quiet hours, who hears, who answers for it. */
export function mandateFields({ duties, modes, limits }, people, held, { t, locale }) {
    const word = (key) => t(`strategy.cso.officer.mandate.${key}`);
    const named = (wanted) => people.filter(wanted).map(({ id, name }) => ({ value: String(id), label: name }));
    const hours = [...new Set([...HOURS, held.quiet_from, held.quiet_to].filter(Boolean))].sort().map((value) => ({ value, label: `\u2066${value}\u2069` }));
    const n = (value) => formatNumber(value, { locale });

    return [
        ...duties.map((one) => ({
            key: `duty_${one.key}`, type: 'choice', required: true, label: sentenceOf(one.name, locale), hint: sentenceOf(one.says, locale),
            options: modes.map((mode) => ({ value: mode.key, label: sentenceOf(mode, locale) })),
        })),
        ...limits.map((one) => ({ key: `limit_${one.key}`, type: 'number', required: true, label: word(`limits.${one.key}`), hint: `\u2066${n(one.least)} – ${n(one.most)}\u2069` })),
        { key: 'quiet_from', type: 'choice', label: word('quietFrom'), hint: word('quietHint'), options: hours },
        { key: 'quiet_to', type: 'choice', label: word('quietTo'), required: true, when: (values) => Boolean(values.quiet_from), options: hours },
        { key: 'hears', type: 'several', label: word('hears'), hint: word('hearsHint'), wide: true, options: named(() => true) },
        { key: 'responsible_id', type: 'choice', label: word('responsible'), required: true, options: named((one) => one.may_answer_for_it) },
        { key: 'until', type: 'date', label: word('until') },
        { key: 'because', type: 'long', label: word('because'), required: true, wide: true },
    ];
}

/** What holds now, as the form opens on it. The reason is always a new one. */
export function heldMandate({ terms, mandate }, reader) {
    const keyed = (prefix, values) => Object.fromEntries(Object.entries(values).map(([key, value]) => [`${prefix}_${key}`, String(value)]));

    return {
        ...keyed('duty', terms.duties), ...keyed('limit', terms.limits),
        quiet_from: terms.quiet?.from ?? '', quiet_to: terms.quiet?.to ?? '',
        hears: terms.hears.map(String), responsible_id: String(mandate?.responsible.may_answer_for_it === false ? '' : mandate?.responsible.id ?? reader ?? ''), until: mandate?.until ?? '',
    };
}

/** What the server reads. Every duty and every limit is named, so that nothing holds unsaid. */
export function mandateSays(body) {
    const under = (prefix, read) => Object.fromEntries(Object.entries(body).filter(([key]) => key.startsWith(`${prefix}_`)).map(([key, value]) => [key.slice(prefix.length + 1), read(value)]));

    return {
        duties: under('duty', String), limits: under('limit', Number),
        quiet: body.quiet_from ? { from: body.quiet_from, to: body.quiet_to } : null,
        hears: (body.hears ?? []).map(Number), responsible_id: Number(body.responsible_id), until: body.until ?? null, because: body.because,
    };
}
