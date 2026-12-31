/* What a person proposes on how work runs, and what they think is behind something. Whoever proposes is never who approves. */
import { WHOLE, asBoxes, asDefinition, listsOf } from '../lib/enterprise/agreedWork.js';
import { sentenceOf } from '../lib/strategy/words.js';
import { useDialog } from './useDialog.js';
import { useEnterpriseApi } from './useEnterpriseView.js';
import { useI18n } from '../i18n/index.js';

/** @param {() => object|undefined} told what the page was answered: its measures, people and currency */
export function useProcessActs(told, after) {
    const { t, locale } = useI18n();
    const word = (key, values) => t(`enterprise.ops.${key}`, values);
    const api = useEnterpriseApi();
    const dialog = useDialog(after);
    const ask = (key, more, values) => dialog.ask({ title: word(`${key}.title`, values), action: word(`${key}.act`), body: word(`${key}.means`), said: word('kept'), ...more });
    const why = () => ({ key: 'why', type: 'long', label: word('why'), hint: word('whyHint'), required: true, wide: true });
    const sentence = (key, label) => ({ key, type: 'long', label, required: true, wide: true });
    const measure = (key) => told()?.measures.find((one) => one.key === key);

    function stepsOf(process) {
        const steps = process.steps.map(({ key, title }) => ({ value: key, label: sentenceOf(title, locale.value) }));
        const step = (key, label, options = steps) => ({ key, type: 'choice', label, options });

        return { steps, step };
    }

    function agree(process) {
        const { steps, step } = stepsOf(process);
        const lists = [...(process.is_told ? ['starts', 'ends'] : []), ...listsOf(process).filter((key) => key !== 'starts')];
        /** What tells a case apart from the usual one waits behind the line of the rest, open where it holds something. */
        const field = (key) => ({ rest: !['starts', 'ends'].includes(key), key, type: 'several', label: word(`agree.${key}`), hint: word(`agree.${key}Hint`), options: steps, wide: true, required: ['starts', 'ends'].includes(key) });

        return ask('agree', {
            held: asBoxes(process, told()?.currency),
            fields: [
                ...(process.is_told ? [
                    { key: 'name', type: 'text', label: word('agree.name'), hint: word('agree.nameHint') },
                    { key: 'steps', type: 'rows', label: word('agree.steps'), hint: word('agree.stepsHint'), add: word('agree.addStep'), of: [step('step', word('agree.step'))], required: true },
                ] : []),
                ...lists.filter((key) => ['starts', 'ends'].includes(key)).map(field),
                { key: 'agreed', type: 'rows', label: word('agree.times'), hint: word('agree.timesHint'), add: word('agree.addTime'), of: [
                    step('from', word('agree.from'), [{ value: WHOLE, label: word('agree.whole') }, ...steps]),
                    { ...step('to', word('agree.to')), when: ({ from }) => from !== WHOLE },
                    { key: 'hours', type: 'number', label: word('agree.hours') },
                    { key: 'in', type: 'choice', label: word('agree.in'), start: 'hours', options: ['hours', 'working_hours'].map((value) => ({ value, label: word(`agree.by.${value}`) })) },
                ] },
                why(),
                ...lists.filter((key) => !['starts', 'ends'].includes(key)).map(field),
                { key: 'is', rest: true, type: 'rows', label: word('agree.between'), hint: word('agree.betweenHint'), add: word('agree.addBetween'), of: [
                    step('from', word('agree.from')), step('to', word('agree.to')),
                    { key: 'is', type: 'choice', label: word('agree.isA'), options: ['wait', 'work'].map((value) => ({ value, label: word(`agree.is.${value}`) })) },
                ] },
                { key: 'teams', rest: true, type: 'rows', label: word('agree.teams'), hint: word('agree.teamsHint', { n: told()?.least_people }), add: word('agree.addTeam'), of: [
                    { key: 'team', type: 'text', label: word('agree.team') }, { key: 'people', type: 'code', label: word('agree.people') },
                ] },
                { key: 'amount', rest: true, type: 'money', currency: 'currency', label: word('agree.fixed'), hint: word('agree.fixedHint') },
            ],
            send: (typed) => api.post('/operations/processes', { process: process.key, ...(typed.name ? { name: typed.name } : {}), definition: asDefinition(process, typed), why: typed.why }),
        }, { process: sentenceOf(process.name, locale.value) });
    }

    const aim = (process) => ask('aim', {
        held: { currency: told()?.currency },
        fields: [
            { key: 'measure', type: 'choice', label: word('aim.measure'), required: true, wide: true, options: (told()?.measures ?? []).map((one) => ({ value: one.key, label: sentenceOf(one.title, locale.value) })) },
            { key: 'value', type: 'number', label: word('aim.value'), hint: word('aim.valueHint'), required: true, when: ({ measure: key }) => key !== 'cost_each' },
            { key: 'cost', type: 'money', currency: 'currency', label: word('aim.cost'), required: true, when: ({ measure: key }) => key === 'cost_each' },
            { key: 'owner', type: 'choice', label: word('aim.owner'), required: true, options: (told()?.people ?? []).map(({ id, name }) => ({ value: String(id), label: name })) },
            { key: 'from_day', type: 'date', label: word('from'), required: true }, { key: 'until_day', type: 'date', label: word('until'), hint: word('untilHint') },
            why(),
        ],
        send: ({ value, cost, currency, owner, ...rest }) => api.post('/operations/targets', { process: process.key, ...rest, owner: Number(owner), ...(rest.measure === 'cost_each' ? { value: cost, currency } : { value }) }),
    }, { process: sentenceOf(process.name, locale.value) });

    /** Which target it is, by what it says, and what is measured by it. */
    const ofTarget = (target) => ({ about: target.says, note: measure(target.measure) ? sentenceOf(measure(target.measure).title, locale.value) : null });
    const about = (thought, key, more) => ask(key, { about: thought.thought, ...more, send: (typed) => api.post(`/operations/hypotheses/${thought.id}/${more.at}`, { ...typed, lock_version: thought.lock_version }) });
    const choice = (key, group, values) => ({ key, type: 'choice', label: word(`${group}.${key}`), required: true, wide: true, options: values.map((value) => ({ value, label: word(`${group}.${key}s.${value}`) })) });

    return {
        dialog, measure, agree, aim,
        stop: (process) => ask('stop', { about: sentenceOf(process.name, locale.value), fields: [], send: () => api.post(`/operations/processes/${process.stands.id}/end`, {}) }),
        stopAim: (target) => ask('stopAim', { ...ofTarget(target), fields: [], send: () => api.post(`/operations/targets/${target.id}/end`, {}) }),
        except: (target) => ask('except', {
            ...ofTarget(target),
            fields: [{ key: 'from_day', type: 'date', label: word('from'), required: true }, { key: 'until_day', type: 'date', label: word('until'), required: true }, why()],
            send: (typed) => api.post(`/operations/targets/${target.id}/exceptions`, typed),
        }),
        exceptNoMore: (exception, target) => ask('exceptNoMore', { ...(target ? ofTarget(target) : {}), fields: [], send: () => api.post(`/operations/exceptions/${exception.id}/end`, {}) }),
        think: (process) => ask('think', {
            fields: [sentence('thought', word('think.thought')), { ...sentence('test', word('think.test')), hint: word('think.testHint') }],
            send: (typed) => api.post('/operations/hypotheses', { process: process.key, ...typed }),
        }, { process: sentenceOf(process.name, locale.value) }),
        evidence: (thought) => about(thought, 'evidence', { at: 'evidence', fields: [choice('side', 'evidence', ['for', 'against']), sentence('said', word('evidence.said'))] }),
        tested: (thought) => about(thought, 'tested', { at: 'result', fields: [choice('came', 'tested', ['held_up', 'refuted']), { ...sentence('result', word('tested.result')), hint: word('tested.resultHint') }] }),
        drop: (thought) => about(thought, 'drop', { at: 'drop', fields: [] }),
    };
}
