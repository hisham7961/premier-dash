/*
 * The two forms of a guardian: how it watches, which one person sets, and what it looks for, which is asked
 * for and holds once it is approved. Only what was changed is sent.
 */
import { CADENCES, choicesOf, SENSITIVITIES, SEVERITIES } from './guard.js';
import { sentenceOf } from './words.js';
import { whatChanged } from '../formFields.js';

const because = (word) => ({ key: 'because', type: 'long', label: word('because'), hint: word('becauseHint'), required: true });

const boxOfYes = (value) => (value ? 'yes' : 'no');

/** `word` reads `strategy.guard.guardian`, `t` everything. `people` are the options of whom it tells. */
export function watchingFields({ word, t, people, settings }) {
    const inMonths = ({ cadence }) => ['monthly', 'quarterly'].includes(cadence);
    /** What is seldom touched waits behind one line that says how it stands now. */
    const waits = (start) => ({ rest: true, start });

    return [
        { key: 'is_on', type: 'yes_no', label: word('turnOn'), required: true },
        { key: 'cadence', type: 'choice', label: word('often'), required: true, options: choicesOf(CADENCES, (one) => t(`strategy.guard.cadences.${one}`)) },
        { key: 'weekday', type: 'choice', label: word('weekday'), required: true, when: ({ cadence }) => cadence === 'weekly', options: choicesOf([0, 1, 2, 3, 4, 5, 6], (one) => t(`strategy.guard.weekdays.${one}`)) },
        { key: 'month_day', type: 'number', label: word('monthDay'), required: true, when: inMonths },
        { key: 'hour', type: 'number', label: word('hour'), required: true },
        { key: 'hears_changes', type: 'yes_no', label: word('hears'), required: true },
        { key: 'rest_hours', type: 'number', label: word('rest'), required: true, ...waits(settings.rest_hours), when: ({ hears_changes: hears }) => hears === 'yes' },
        { key: 'tells_from', type: 'choice', label: word('tells'), required: true, options: choicesOf(SEVERITIES, (one) => t(`strategy.parts.severity.${one}`)) },
        { key: 'told_to', type: 'several', label: word('people'), hint: word('peopleHint'), options: people },
        { key: 'opens_tasks', type: 'yes_no', label: word('tasksYes'), required: true, ...waits(boxOfYes(settings.opens_tasks)) },
        { key: 'quiet_days', type: 'number', label: word('quietField'), required: true, ...waits(settings.quiet_days) },
        { key: 'minutes_a_day', type: 'number', label: word('minutes'), hint: word('minutesHint'), ...waits(settings.minutes_a_day) },
        { key: 'tasks_a_day', type: 'number', label: word('tasksADay'), hint: word('tasksADayHint'), ...waits(settings.tasks_a_day), when: ({ opens_tasks: opens }) => opens === 'yes' },
        { key: 'priority', type: 'choice', label: word('priority'), required: true, ...waits(settings.priority), options: choicesOf([1, 2, 3], (one) => t(`strategy.guard.priorities.${one}`)) },
        because(word),
    ];
}

/** What is sent of the first form. */
export const watchingBody = ({ because: why, ...body }, settings) => ({ ...whatChanged(body, settings), because: why });

const boxOf = (question, limit) => `${question}.${limit}`;

export function lookingFields({ word, t, settings, locale }) {
    return [
        { key: 'sensitivity', type: 'choice', label: word('sensitivity'), required: true, options: choicesOf(SENSITIVITIES, (one) => t(`strategy.guard.sensitivities.${one}`)) },
        { key: 'look_back_days', type: 'number', label: word('back'), required: true },
        { key: 'horizon_days', type: 'number', label: word('ahead'), required: true },
        { key: 'left_out', type: 'several', label: word('left'), options: settings.questions.map((one) => ({ value: one.key, label: sentenceOf(one.name, locale) })) },
        ...settings.questions.flatMap((one) => one.limits.map((limit) => ({
            key: boxOf(one.key, limit.key), type: 'number', label: word('limitOf', { question: sentenceOf(one.name, locale), limit: sentenceOf(limit.name, locale) }), hint: word('usualLimit', { value: limit.usual }), rest: true,
        }))),
        because(word),
    ];
}

/** What the second form opens with. A box that is empty is the usual limit. */
export const lookingHeld = (settings) => ({
    sensitivity: settings.sensitivity, look_back_days: settings.look_back_days, horizon_days: settings.horizon_days, left_out: settings.left_out,
    ...Object.fromEntries(settings.questions.flatMap((one) => one.limits.filter((limit) => limit.is_set_here).map((limit) => [boxOf(one.key, limit.key), limit.value]))),
});

export function lookingBody(body, settings) {
    const held = lookingHeld(settings);
    const plain = Object.fromEntries(['sensitivity', 'look_back_days', 'horizon_days', 'left_out'].filter((key) => body[key] !== undefined && body[key] !== null).map((key) => [key, body[key]]));
    const boxes = settings.questions.flatMap((one) => one.limits.map((limit) => [one.key, limit.key]));
    const isTouched = boxes.some(([question, limit]) => String(body[boxOf(question, limit)] ?? '') !== String(held[boxOf(question, limit)] ?? ''));
    const limits = {};

    for (const [question, limit] of boxes) {
        const value = body[boxOf(question, limit)];
        if (value !== undefined && value !== null) limits[question] = { ...limits[question], [limit]: String(value) };
    }

    return { ...whatChanged(plain, held), ...(isTouched ? { limits } : {}), because: body.because };
}
