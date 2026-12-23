/*
 * What the pages of the legal officer say and ask for, from what the server sends.
 */
import { calledApart } from './bilingual.js';
import { clockTime } from './legalWork.js';
import { said } from './legalDuty.js';
import { weekdayName } from './legalCalendar.js';

export const RUN_TONES = { running: 'info', finished: 'positive', incomplete: 'warning', failed: 'danger', refused: 'danger' };

export const STEP_TONES = { running: 'info', done: 'positive', nothing: 'neutral', partly: 'warning', refused: 'warning', failed: 'danger' };

export const SUGGESTION_TONES = { proposed: 'info', accepted: 'positive', declined: 'neutral', lapsed: 'neutral' };

export const isAlone = (operation) => operation.class === 'autonomous';

const hours = Array.from({ length: 24 }, (_, hour) => ({ value: String(hour), label: clockTime(hour) }));

/** What it is let do, how often and when. `operations` is the whole list the server sends. */
export function leaveFields({ operations, cadences }, { t, locale }) {
    const words = (key) => t(`legal.officer.leave.${key}`);

    return [
        { key: 'operations', type: 'several', label: words('operations'), required: true, options: operations.filter(isAlone).map((one) => ({ value: one.key, label: locale === 'ar' ? one.label_ar : one.label })) },
        { key: 'cadence', type: 'choice', label: words('cadence'), required: true, start: cadences[0]?.code, options: cadences.map((one) => ({ value: one.code, label: said(one, locale) })) },
        { key: 'weekday', type: 'choice', label: words('weekday'), required: true, when: ({ cadence }) => cadence === 'weekly', options: [0, 1, 2, 3, 4, 5, 6].map((day) => ({ value: String(day), label: weekdayName(day || 7, locale) })) },
        { key: 'hour', type: 'choice', label: words('hour'), hint: words('hourHint'), required: true, start: '6', options: hours },
    ];
}

/** The leave it has, as its form opens on it. Where it has none everything it could do is ticked. */
export const heldLeave = (leave, operations) => (leave?.stands
    ? { operations: leave.operations, cadence: leave.cadence.code, weekday: leave.weekday === null ? null : String(leave.weekday), hour: String(leave.hour) }
    : { operations: operations.filter(isAlone).map(({ key }) => key) });

/** What taking up a suggestion asks: for a risk what any risk on record says of itself, for work who and by when. */
export function acceptFields(suggestion, { severities, likelihoods, evidence_kinds: papers = [], people }, { t }) {
    const words = (key) => t(`legal.officer.suggestions.${key}`);
    const ofRisk = (key) => t(`legal.risk.form.${key}`);
    const from = (codes, family) => codes.map((value) => ({ value, label: t(`legal.risk.${family}.${value}`) }));
    const persons = people.map((person) => ({ value: String(person.id), label: calledApart(person) }));

    return suggestion?.kind.code === 'risk'
        ? [
            { key: 'severity', type: 'choice', label: words('severity'), required: true, options: from(severities, 'severity') },
            { key: 'likelihood', type: 'choice', label: words('likelihood'), required: true, options: from(likelihoods, 'likelihood') },
            { key: 'confidence', type: 'share', label: t('legal.risk.confidenceLabel'), hint: ofRisk('confidenceHint') },
            { key: 'assigned_to', type: 'choice', label: ofRisk('responsible'), options: persons, placeholder: t('legal.risk.unassigned') },
            { key: 'statutory_deadline', type: 'date', label: t('legal.risk.deadline'), hint: ofRisk('deadlineHint') },
            { key: 'remediation_plan', type: 'long', label: ofRisk('plan') },
            { key: 'required_closure_documents', type: 'several', label: ofRisk('neededToClose'), options: from(papers, 'evidenceKind') },
        ]
        : [
            { key: 'assigned_to', type: 'choice', label: words('who'), options: persons },
            { key: 'target_on', type: 'date', label: words('by') },
        ];
}

/** Everything a run could not do, a line for each: what a step left undone and the companies it was not let into. */
export function undoneOf(run, { t, locale }) {
    const steps = run.steps.flatMap((step) => [
        ...step.not_done.map((one) => ({ step: said(step.name, locale), what: said(one, locale), count: one.count })),
        ...(step.why === null ? [] : [{ step: said(step.name, locale), what: said(step.why, locale), count: null }]),
    ]);

    return [
        ...steps,
        ...run.left_out.map(({ company, why }) => ({ step: company ?? t('legal.officer.run.hiddenCompany'), what: said(why, locale), count: null })),
    ];
}
