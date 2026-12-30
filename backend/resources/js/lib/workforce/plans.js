/*
 * What the pages of the Chief of Staff make of a plan as the server sends it: the columns of its graph and what
 * waits for what, the box a question is answered in, and what is sent back with it. Nothing here says how far
 * something is: that is what each step became, and its piece of work says it.
 */
import { countryOptions } from '../countries.js';
import { inLocale } from '../bilingual.js';

/** The states of a project while it is open, and when it is over. */
export const OPEN_STATES = ['planning', 'proposed', 'running', 'stuck', 'to_decide'];
export const OVER_STATES = ['completed', 'refused', 'cancelled'];
export const OUTCOMES = ['came_true', 'partly', 'did_not', 'cannot_say'];
export const PRIORITIES = ['low', 'normal', 'high', 'urgent'];

/**
 * The steps in the columns they begin in, with the pairs of which one waits for the other, and beside them those that
 * neither wait for another nor are waited for. In a column whoever is waited for stands first.
 *
 * @param {object[]} steps of a plan: `{ key, at, after }`
 */
export function graphOf(steps) {
    const known = new Set(steps.map(({ key }) => key));
    const edges = steps.flatMap(({ key, after }) => after.filter((one) => known.has(one)).map((one) => [one, key]));
    const isTied = new Set(edges.flat());
    const tied = steps.filter(({ key }) => isTied.has(key));

    return {
        columns: [...new Set(tied.map(({ at }) => at))].sort((one, other) => one - other).map((at) => ({ key: String(at), nodes: tied.filter((step) => step.at === at) })),
        edges,
        alone: steps.filter(({ key }) => !isTied.has(key)),
    };
}

/** The names of what a step waits for, in the order of the plan. */
export const waitsFor = (step, steps, locale) => steps.filter(({ key }) => step.after.includes(key)).map((one) => inLocale(one, 'title', locale));

/**
 * How a step stands, as `StateMark` tells it, or null while the plan has not begun. A step that is gone without is
 * no piece of work any more, and one without a piece of work has done nothing.
 */
export function standsAt(step) {
    const became = step.became ?? null;
    if (became === null) return null;
    if (became.left_out) return { of: 'part', state: 'left_out', why: became.left_out };

    return became.stage ? { of: 'order', state: became.stage, why: became.why } : { of: 'part', state: 'not_begun', why: null };
}

/** Whether something of the project goes on by itself, so that its page looks again. */
export const isUnderWay = (project) => project?.state === 'running';

const boxes = { text: 'text', number: 'number', choice: 'choice', several: 'several' };

/** How a choice stands in its box. The days a request is about are a choice of two dates, which goes back as it came. */
const chosenAs = (value) => (value !== null && typeof value === 'object' ? JSON.stringify(value) : String(value));

/**
 * The box a question of the Chief of Staff is answered in, as `lib/formFields.js` describes one. Where another
 * country than those offered may be named, every country can be.
 */
export function questionFields(question, locale, words) {
    const offered = (question.choices ?? []).map((one) => ({ value: chosenAs(one.value), label: inLocale(one, 'label', locale) }));
    const others = question.more ? countryOptions(locale).filter(({ value }) => !offered.some((one) => one.value === value)) : [];
    const field = { key: 'answer', type: boxes[question.type] ?? 'text', label: inLocale(question, 'text', locale), required: true, wide: true };

    if (question.type === 'choice') return [{ ...field, options: [...offered, ...others] }];
    if (question.type !== 'several') return [field];

    return [{ ...field, options: offered, required: others.length === 0 }, ...(others.length > 0 ? [{ key: 'other', type: 'choice', label: words.other, options: others }] : [])];
}

/** The answer to a question as `known` takes it, or null where nothing was said. */
export function answerTo(question, body) {
    const told = [body.answer ?? [], body.other ?? []].flat().filter((one) => one !== '');
    if (told.length === 0) return null;
    const whole = question.type === 'choice' ? question.choices?.find((one) => one.value !== null && typeof one.value === 'object' && chosenAs(one.value) === body.answer) : null;
    const value = whole?.value ?? (question.type === 'several' ? told : question.type === 'number' ? Number(body.answer) : body.answer);

    return question.step ? { fields: { [question.step]: { [question.field]: value } } } : { [question.key]: value };
}

/** What was said before with something put over it. Who does a step and what a step asked for are kept one by one. */
export function andKnown(before, more) {
    const fields = Object.fromEntries([...new Set([...Object.keys(before.fields ?? {}), ...Object.keys(more.fields ?? {})])].map((step) => [step, { ...before.fields?.[step], ...more.fields?.[step] }]));
    const lists = Object.fromEntries(['without', 'add'].filter((key) => before[key] || more[key]).map((key) => [key, [...(before[key] ?? []), ...(more[key] ?? [])]]));

    return {
        ...before, ...more,
        ...(before.who || more.who ? { who: { ...before.who, ...more.who } } : {}),
        ...(Object.keys(fields).length > 0 ? { fields } : {}),
        ...lists, ...(lists.without ? { without: [...new Set(lists.without)] } : {}),
    };
}

/** What a box of a part holds where the part is left out of the plan. No employee is called so. */
const OUT = 'out';
const boxOf = ({ key }) => `part_${key}`;

/** One box for each part of a plan: as it is, left out, or done by one of `staff` instead of whoever does it now. */
export const partsOf = (steps, { called, stays, leaveOut, staff }) => steps.map((one) => ({
    key: boxOf(one), type: 'choice', label: called(one),
    options: [{ value: '', label: stays(one) }, { value: OUT, label: leaveOut }, ...staff.filter(({ value }) => value !== one.who?.id)],
}));

/** What those boxes say, as `changeFrom` takes it: who does which part now, and which are left out. */
export function settledParts(body, steps) {
    const said = steps.map(({ key }) => ({ step: key, to: body[boxOf({ key })] })).filter(({ to }) => to);

    return { who: said.filter(({ to }) => to !== OUT), without: said.filter(({ to }) => to === OUT).map(({ step }) => step) };
}

/** The words the next change begins from: those of the version that waits for a yes, or else of the project. */
export const wordsOf = (project) => project.proposed?.understood.request ?? project.request;

/**
 * What `POST projects/{project}/plans` takes from the form of a change, or null where nothing was changed. What was
 * settled belonged to its words, so that it does not go along with others.
 */
export function changeFrom(body, project, known) {
    const who = Object.fromEntries((body.who ?? []).filter(({ step, to }) => step && to).map(({ step, to }) => [step, to]));
    const taken = new Set((project.proposed ?? project.plan)?.steps.map(({ key }) => key) ?? []);
    const add = (body.add ?? []).filter(({ method }) => method).map(({ method, title }) => {
        let number = 1;
        while (taken.has(`added_${number}`)) number += 1;
        taken.add(`added_${number}`);

        return { key: `added_${number}`, method, ...(title ? { title } : {}) };
    });
    const more = { ...(Object.keys(who).length > 0 ? { who } : {}), ...(body.without?.length > 0 ? { without: body.without } : {}), ...(add.length > 0 ? { add } : {}) };
    const request = body.request && body.request.trim() !== wordsOf(project) ? { request: body.request.trim() } : {};
    if (Object.keys(more).length === 0 && !request.request) return null;

    return { ...request, ...(body.because ? { because: body.because } : {}), ...(Object.keys(more).length > 0 ? { known: request.request ? more : andKnown(known ?? {}, more) } : {}) };
}
