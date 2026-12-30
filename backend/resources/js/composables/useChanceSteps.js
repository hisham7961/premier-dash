/*
 * The steps an opportunity can take from where it stands, as `DecisionBar` takes them. A step is offered once everything it asks is there;
 * until then what is still missing is listed. Done outside is marked by a person, with what shows it.
 *
 *     const { onward, main, others, act } = useChanceSteps(one, choices);
 *
 * `onward` is the nearest stage that needs no excuse, with what it asks; `main` the act that leads there, `others` everything else.
 */
import { computed } from 'vue';
import { ENDED, JOURNEY, labelOf } from '../lib/strategy/chances.js';
import { sentenceOf } from '../lib/strategy/words.js';
import { useI18n } from '../i18n/index.js';
import { useStrategyApi } from './useStrategyView.js';

export function useChanceSteps(one, choices) {
    const { t, locale } = useI18n();
    const center = useStrategyApi();
    const word = (key, values) => t(`strategy.chances.standing.${key}`, values);
    const lacks = ({ conditions }) => conditions.filter(({ is_met: isMet }) => isMet === false);
    /** On from here: a step that needs no excuse. */
    const onward = computed(() => one.value.next.filter((step) => !step.takes_a_reason && !step.takes_a_day));
    /** Only of the nearest one: what those behind it ask is said when it is their turn. */
    const asked = computed(() => (one.value.waits_for ? [] : onward.value.slice(0, 1)));
    const conditionsOf = (step) => step.conditions.map((its) => ({ key: its.key, name: sentenceOf(its.said, locale.value), done: its.is_met === true, about: its.withheld ? [word('notShown')] : [] }));

    const place = (stage) => JOURNEY.indexOf(stage);
    const isBack = ({ to }) => place(to.value) >= 0 && place(to.value) < place(one.value.stage.value);
    const back = computed(() => one.value.next.filter(isBack));

    const because = (isNeeded) => ({ key: 'because', type: 'long', label: t(isNeeded ? 'strategy.parts.decision.reason' : 'strategy.chances.form.note'), required: isNeeded });
    const fieldsOf = (step) => [
        ...(step.takes_a_day ? [{ key: 'deferred_until', type: 'date', label: word('until'), required: true }] : []),
        ...(step.takes_evidence ? [{ key: 'evidence', type: 'long', label: word('evidence'), hint: word('evidenceHint'), required: true }] : []),
        ...(step.to.value === 'in_progress' ? [{ key: 'person_id', type: 'choice', label: t('strategy.chances.form.person'), options: choices.people.value, required: true }, { key: 'due_on', type: 'date', label: word('due') }] : []),
        because(step.takes_a_reason),
    ];
    const actOf = (step, index) => {
        const label = ENDED.includes(step.to.value) ? word(`end.${step.to.value}`) : ENDED.includes(one.value.stage.value) && step.to.value === 'qualify' ? word('again') : word('to', { stage: labelOf(step.to, locale.value) });

        return {
            key: step.to.value, label: step.takes_a_yes ? word('askForAYes') : label, main: index === 0 && !step.takes_a_reason && !step.takes_a_day, danger: ['rejected', 'abandoned'].includes(step.to.value),
            body: step.takes_a_yes ? word('yesNote') : step.takes_evidence ? word('doneNote') : null, fields: fieldsOf(step), said: step.takes_a_yes ? word('isAsked') : null,
        };
    };
    /** Money or a step outside, without going on to another stage. */
    const mandate = computed(() => ({
        key: 'mandate', label: word('mandate'), body: word('mandateNote'), said: word('isAsked'),
        fields: [
            { key: 'budget', type: 'money', currency: 'currency', label: word('budget') },
            { key: 'is_outside', type: 'yes_no', label: word('outside'), hint: word('outsideHint') },
            { key: 'person_id', type: 'choice', label: t('strategy.chances.form.person'), options: choices.people.value, required: true },
            because(true),
        ],
    }));
    /** Every earlier stage is one act with a choice, and not a button each. */
    const goBack = computed(() => ({
        key: 'back', label: word('back'), body: word('backNote'),
        fields: [{ key: 'to', type: 'choice', label: word('backTo'), required: true, options: back.value.map(({ to }) => ({ value: to.value, label: labelOf(to, locale.value) })) }, because(true)],
    }));
    const acts = computed(() => {
        if (!one.value.may.prepare) return [];
        const open = one.value.next.filter((step) => lacks(step).length === 0 && !isBack(step));

        return [...open.map(actOf), ...(back.value.length > 0 ? [goBack.value] : []), ...(one.value.may.see_money && !one.value.is_settled && one.value.stage.value !== 'outcome_review' ? [mandate.value] : [])];
    });
    const act = (key, { budget, currency, to = key, ...body }) => center.post(`/opportunities/${one.value.id}/moves`, {
        ...body, ...(budget ? { budget: { amount: budget, currency } } : {}), to: key === 'mandate' ? one.value.stage.value : to, revision: one.value.revision,
    });

    return { onward: computed(() => (asked.value[0] ? { to: asked.value[0].to, conditions: conditionsOf(asked.value[0]) } : null)), main: computed(() => acts.value.filter((each) => each.main)), others: computed(() => acts.value.filter((each) => !each.main)), act };
}
