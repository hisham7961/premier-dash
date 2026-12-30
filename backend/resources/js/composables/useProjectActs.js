/*
 * What a person does with one project: a yes or a no to its plan, another version of it, going on without a part,
 * the decision on its result, what came of it, and calling it off. The server says which of them are theirs now
 * (`may`); each goes with what was seen of the project, and where it changed meanwhile the page is read again and
 * what was typed stays.
 */
import { asWritten, inLocale } from '../lib/bilingual.js';
import { OUTCOMES, andKnown, changeFrom, partsOf, settledParts, wordsOf } from '../lib/workforce/plans.js';
import { useAct } from './useAct.js';
import { useDialog } from './useDialog.js';
import { useI18n } from '../i18n/index.js';
import { useUiStore } from '../stores/ui.js';
import { useWorkforceApi } from './useWorkforceView.js';
import { useWhatWasRead } from './useWhatWasRead.js';

/** The buttons in the order they stand in. A decision is one act of the server and two of a person. */
const ORDER = ['accept', 'ask_for_yes', 'decide_yes', 'decide_no', 'outcome', 'change', 'without', 'refuse', 'cancel'];
export const FORWARD = ['accept', 'ask_for_yes', 'decide_yes', 'outcome'];
export const HALTING = ['refuse', 'cancel', 'decide_no'];

/** @returns {string[]} what is offered for a project, by what its reader may do with it */
export const offeredFor = (may) => ORDER.filter((act) => may.includes(act.startsWith('decide_') ? 'decide' : act));

/**
 * @param {import('vue').Ref<object|null>} project the whole project in view
 * @param {() => unknown} after reads it again
 */
export function useProjectActs(project, after) {
    const { t, locale } = useI18n();
    const office = useWorkforceApi();
    const dialog = useDialog(after);
    const { busy, refusals, run, forget } = useAct();
    const word = (key, values) => t(`workforce.chief.acts.${key}`, values);
    const own = (one, key) => inLocale(one, key, locale.value);
    /** What the outcome is held against: it is read before the question whether it came true. */
    const expected = () => project.value.expected_outcome && `${t('workforce.chief.project.expected')}: ${asWritten(project.value.expected_outcome)}`;

    const read = useWhatWasRead(() => project.value?.seen, after);

    const send = (act, body = {}) => read.send((seen) => office.post(`/projects/${project.value.id}/${act}`, { seen, ...body }));

    const latest = () => project.value.proposed ?? project.value.plan;
    const people = async (narrowed = () => true) => (await office.get('/whom')).data.filter((one) => !one.held && narrowed(one))
        .map((one) => ({ value: one.id, label: [asWritten(own(one, 'name')), own(one, 'title') ?? t(`workforce.parts.being.${one.being}`)].join(locale.value === 'ar' ? '، ' : ', ') }));
    /** Settle something of the plan, over what was settled before. */
    const settles = (more) => send('plans', { known: andKnown(latest().understood.known ?? {}, more) });
    /** Why a word was not taken stands with the acts: the form it was said in is put away. */
    const changed = (error) => run(() => Promise.reject(error));

    const forms = {
        accept: () => {
            const { seen, plan, proposed: { number } } = project.value;

            return dialog.verdict('accept', {
                title: word('acceptTitle', { n: number }), body: word(plan ? 'acceptNewBody' : 'acceptBody'), action: plan ? word('acceptNew', { n: number }) : word('accept'), said: word('accepted'), send: () => send('accept', { number, seen }),
            }, changed);
        },
        ask_for_yes: () => {
            const { seen, proposed: { number } } = project.value;

            return dialog.verdict('ask_for_yes', {
                title: word('ask_for_yes'), body: word('askBody'), action: word('ask_for_yes'), said: word('asked'),
                fields: [{ key: 'note', type: 'long', label: word('note') }], send: (body) => send('ask_for_yes', { ...body, number, seen }),
            }, changed);
        },
        refuse: ({ number } = project.value.proposed) => ({
            title: word('refuse'), body: word(project.value.plan ? 'refuseNewBody' : 'refuseBody'), action: word('refuse'), said: word('refused'), danger: true,
            fields: [{ key: 'why', type: 'long', label: word('why'), required: true }], send: (body) => send('refuse', { number, ...body }),
        }),
        change: async () => {
            const { steps } = latest();
            const [staff, methods] = await Promise.all([people(({ being }) => being === 'ai'), office.get('/methods')]);
            /** One box for each part, called after it: who does it now, somebody else, or nobody because it is left out. One that was left out already says so. */
            const stays = ({ who, became }) => (became?.left_out ? word('staysOut') : who ? word('staysWith', { name: asWritten(own(who, 'name')) }) : word('staysOpen'));

            return {
                title: word('change'), body: word('changeBody'), action: word('change'), said: word('changed'), size: 'lg', held: { request: wordsOf(project.value) },
                fields: [
                    { key: 'request', type: 'long', label: word('request') },
                    ...(steps.length > 0 ? [
                        ...partsOf(steps, { called: (one) => own(one, 'title'), stays, leaveOut: word('outOne'), staff }),
                        { key: 'add', type: 'rows', rest: true, label: word('add'), add: word('addOne'), startsEmpty: true, of: [{ key: 'method', type: 'choice', label: word('method'), options: methods.data.map((one) => ({ value: one.key, label: own(one, 'name') })), required: true }, { key: 'title', type: 'text', label: word('partName') }] },
                    ] : []),
                    { key: 'because', type: 'text', label: word('because'), wide: true, rest: true },
                ],
                send: async (body) => {
                    const more = changeFrom({ ...body, ...settledParts(body, steps) }, project.value, latest().understood.known);
                    if (more === null) throw Object.assign(new Error(word('nothing')), { status: 422, payload: { details: [{ en: word('nothing'), ar: word('nothing') }] } });

                    return send('plans', more);
                },
            };
        },
        without: () => ({
            title: word('without'), body: word('withoutBody'), action: word('without'), said: word('withoutDone'),
            fields: [
                { key: 'step', type: 'choice', label: word('part'), required: true, wide: true, options: project.value.plan.steps.filter(({ became }) => became?.order_id && !became.left_out && !['completed', 'closed'].includes(became.stage)).map((one) => ({ value: one.key, label: own(one, 'title') })) },
                { key: 'why', type: 'long', label: word('why'), required: true },
            ],
            send: (body) => send('without', body),
        }),
        decide_yes: async () => {
            const { seen } = project.value;
            const everybody = await people();

            return dialog.verdict('decide_yes', {
                title: word('decide_yes'), body: word('yesBody'), action: word('decide_yes'), said: word('decidedYes'), size: 'lg',
                fields: [
                    { key: 'note', type: 'long', label: word('note') },
                    { key: 'next', type: 'rows', label: word('next'), add: word('nextAdd'), startsEmpty: true, of: [
                        { key: 'title', type: 'text', label: word('nextTitle'), required: true, wide: true }, { key: 'to', type: 'choice', label: word('nextTo'), options: [{ value: '', label: word('nextYou') }, ...everybody] }, { key: 'due_on', type: 'date', label: word('nextDue') },
                    ] },
                ],
                send: (body) => send('decide', { ...body, yes: true, seen }),
            }, changed);
        },
        decide_no: () => {
            const { seen } = project.value;

            return dialog.verdict('decide_no', {
                title: word('decide_no'), body: word('noBody'), action: word('decide_no'), said: word('decidedNo'), danger: true,
                fields: [{ key: 'note', type: 'long', label: word('noWhy'), required: true }], send: (body) => send('decide', { ...body, yes: false, seen }),
            }, changed);
        },
        outcome: () => ({
            title: word('outcome'), note: expected(), action: word('outcome'), said: word('outcomeDone'), held: { outcome: project.value.outcome?.key, note: project.value.outcome?.note },
            fields: [{ key: 'outcome', type: 'choice', label: word('outcomeWhat'), required: true, options: OUTCOMES.map((value) => ({ value, label: word(`outcomes.${value}`) })) }, { key: 'note', type: 'long', label: word('note') }],
            send: (body) => send('outcome', body),
        }),
        cancel: () => ({
            title: word('cancel'), body: word('cancelBody'), action: word('cancel'), said: word('cancelled'), danger: true,
            fields: [{ key: 'why', type: 'long', label: word('why'), required: true }], send: (body) => send('cancel', body),
        }),
    };

    return {
        dialog, busy, refusals,
        act(name) {
            forget();
            read.asked();

            return dialog.ask(async () => ({ about: own(project.value, 'title'), ...await forms[name]() }), name);
        },
        /** The answer to the question of a plan that cannot be made yet. The form it is written in says what is refused. */
        answer: settles,
        /** Something missing is settled by one press. */
        async settle(more) {
            read.asked();
            if (await run(() => settles(more))) {
                useUiStore().toast(word('changed'), 'success');
                after();
            }
        },
    };
}
