/*
 * The forms of a feasibility paper, a part of it at a time. Each opens with what stands in the draft and changes
 * only that; nothing is kept until the whole of it is saved as one version (`PaperWriting`).
 */
import { idsOf } from './useEvidenceField.js';
import { optionsOf } from '../lib/strategy/chances.js';
import { projectFields, projectHeld, projectOf } from '../lib/strategy/project.js';
import { inLocale } from '../lib/bilingual.js';
import { useI18n } from '../i18n/index.js';
import { useKeptEvidence } from './useChanceForms.js';
import { useStrategyApi } from './useStrategyView.js';

export const DO_NOTHING = 'do_nothing';

/** A name of its own that no other has: `way_1`, `way_2`. */
export const freshKey = (taken, stem) => {
    let at = 1;
    while (taken.includes(`${stem}_${at}`)) at += 1;

    return `${stem}_${at}`;
};

/** Everything of a version that may be written again, and nothing the server worked out. */
export const contentOf = (shown) => JSON.parse(JSON.stringify(shown.content));

export function usePaperForms(choices = null) {
    const { t, locale } = useI18n();
    const center = useStrategyApi();
    const evidenceField = useKeptEvidence();
    const word = (key, values) => t(`strategy.chances.write.${key}`, values);
    const people = () => choices?.people.value ?? [];
    const save = { action: word('take'), said: word('taken') };

    /** The least a paper can begin with. Doing nothing is always one of its ways. */
    const first = (one, name) => ({
        title: word('first'), body: word('firstNote'), size: 'lg', action: word('begin'), said: word('begun'), held: { name },
        fields: [
            { key: 'name', type: 'text', label: word('name'), required: true, wide: true },
            { key: 'summary', type: 'long', label: word('summary'), required: true },
            { key: 'title', type: 'text', label: word('wayTitle'), hint: word('wayFirstHint'), required: true, wide: true },
            { key: 'what', type: 'long', label: word('wayWhat'), required: true },
            { key: 'nothing', type: 'long', label: word('nothingWhat'), hint: word('nothingHint'), required: true },
        ],
        send: ({ name: called, summary, title, what, nothing }) => center.post(`/opportunities/${one.id}/papers`, {
            name: called, content: { summary, alternatives: [{ key: DO_NOTHING, title: word('nothing'), what: nothing, is_chosen: false }, { key: 'way_1', title, what, is_chosen: true }] },
        }),
    });

    const forms = {
        about: (draft, evidence) => ({
            title: word('parts.about'), size: 'lg', ...save,
            held: { name: draft.name, ...draft.content, budget: draft.content.budget?.amount, currency: draft.content.budget?.currency, evidence_ids: (draft.content.evidence_ids ?? []).map((id) => ({ id })) },
            fields: [
                { key: 'name', type: 'text', label: word('name'), required: true, wide: true },
                { key: 'summary', type: 'long', label: word('summary'), required: true },
                { key: 'responsible_id', type: 'choice', label: word('responsible'), options: people() },
                { key: 'budget', type: 'money', currency: 'currency', label: word('budget'), hint: word('budgetHint') },
                { key: 'until', type: 'date', label: word('until'), hint: word('untilHint') },
                evidenceField(evidence, { hint: word('evidenceHint') }),
            ],
            take: ({ name, budget, currency, evidence_ids: ids, ...body }) => ({ name, content: { ...draft.content, ...body, budget: budget ? { amount: budget, currency } : null, evidence_ids: idsOf(ids) } }),
        }),

        way: (draft, evidence, way = null) => ({
            title: way ? way.title : word('addWay'), body: word('wayNote'), ...save, held: { ...way, is_chosen: way?.is_chosen ?? false },
            fields: [
                { key: 'title', type: 'text', label: word('wayTitle'), required: true, wide: true },
                { key: 'what', type: 'long', label: word('wayWhat'), required: true },
                { key: 'is_chosen', type: 'yes_no', label: word('isChosen'), hint: word('isChosenHint'), required: true },
            ],
            take: (body) => {
                const all = draft.content.alternatives;
                const key = way?.key ?? freshKey(all.map((one) => one.key), 'way');
                const next = way ? all.map((one) => (one.key === key ? { ...one, ...body } : one)) : [...all, { key, ...body }];

                return { content: { ...draft.content, alternatives: next.map((one) => ({ ...one, is_chosen: body.is_chosen ? one.key === key : one.is_chosen })) } };
            },
        }),

        plan: (draft, evidence, way) => ({
            title: word('planOf', { way: way.title }), body: word('planNote'), size: 'lg', ...save, held: projectHeld(way.plan), fields: projectFields({ t, locale: locale.value }),
            take: (body) => ({ content: { ...draft.content, alternatives: draft.content.alternatives.map((one) => (one.key === way.key ? { ...one, plan: projectOf(body, way.plan) } : one)) } }),
        }),

        measure: (draft, evidence, measure = null) => ({
            title: measure ? measure.name : word('addMeasure'), body: word('measureNote'), size: 'lg', ...save, held: { ...measure, over_days: measure ? String(measure.over_days) : '30', is_better: measure?.is_better ?? 'up' },
            fields: [
                { key: 'name', type: 'text', label: word('measureName'), required: true, wide: true },
                { key: 'metric', type: 'choice', label: word('metric'), hint: word('metricHint'), options: (choices?.metrics.value ?? []).map((one) => ({ value: one.value, label: inLocale(one, 'name', locale.value) })) },
                { key: 'currency', type: 'text', label: word('currency'), hint: word('currencyHint') },
                { key: 'over_days', type: 'number', label: word('overDays'), required: true },
                { key: 'is_better', type: 'choice', label: word('isBetter'), required: true, options: ['up', 'down'].map((value) => ({ value, label: word(`better.${value}`) })) },
                {
                    key: 'checkpoints', type: 'rows', label: word('checkpoints'), add: word('addCheckpoint'), required: true,
                    of: [{ key: 'on', type: 'date', label: word('on'), required: true }, ...['expected', 'low', 'high'].map((key) => ({ key, type: 'number', label: word(key), required: true }))],
                },
            ],
            take: ({ currency, ...body }) => {
                const all = draft.content.measures ?? [];
                const its = { metric: null, ...body, key: measure?.key ?? freshKey(all.map((one) => one.key), 'measure'), currency: currency?.toUpperCase() ?? null };

                return { content: { ...draft.content, measures: measure ? all.map((one) => (one.key === its.key ? its : one)) : [...all, its] } };
            },
        }),

        tax: (draft) => ({
            title: word('parts.tax'), body: word('taxNote'), ...save, held: draft.content.tax ?? {},
            fields: [{ key: 'is_settled', type: 'yes_no', label: word('taxSettled'), hint: word('taxSettledHint') }, { key: 'text', type: 'long', label: word('taxText'), required: true }],
            take: ({ is_settled: isSettled = null, text }) => ({ content: { ...draft.content, tax: { is_settled: isSettled, text } } }),
        }),
    };

    const ROWS = {
        capacity: () => [
            { key: 'what', type: 'text', label: word('capacity.what'), required: true }, { key: 'needs', type: 'text', label: word('capacity.needs') },
            { key: 'has', type: 'text', label: word('capacity.has') }, { key: 'is_enough', type: 'yes_no', label: word('capacity.isEnough') },
        ],
        roadmap: () => [
            { key: 'what', type: 'text', label: word('roadmap.what'), required: true, wide: true }, { key: 'starts_on', type: 'date', label: word('roadmap.startsOn'), required: true }, { key: 'ends_on', type: 'date', label: word('roadmap.endsOn'), required: true },
            { key: 'person_id', type: 'choice', label: t('strategy.chances.form.person'), options: people() }, { key: 'done_when', type: 'text', label: word('roadmap.doneWhen'), required: true },
        ],
        criteria: () => [
            { key: 'measure', type: 'choice', label: word('criteria.measure'), required: true, options: optionsOf(choices?.criteria.value, locale.value) },
            { key: 'at_least', type: 'number', label: word('criteria.atLeast') }, { key: 'at_most', type: 'number', label: word('criteria.atMost') },
        ],
        risks: () => [
            { key: 'what', type: 'text', label: t('strategy.chances.form.what'), required: true, wide: true },
            { key: 'level', type: 'choice', label: t('strategy.chances.form.riskLevel'), required: true, options: ['low', 'medium', 'high'].map((value) => ({ value, label: t(`strategy.chances.says.risk.${value}`) })) },
            { key: 'answer', type: 'text', label: t('strategy.chances.form.answer') },
        ],
        stops: () => [{ key: 'text', type: 'text', label: word('stop'), required: true, wide: true }],
    };
    for (const [part, of] of Object.entries(ROWS)) {
        forms[part] = (draft) => ({
            title: word(`parts.${part}`), body: word(`${part}Note`), size: 'lg', ...save,
            held: { rows: (draft.content[part] ?? []).map((row) => (part === 'stops' ? { text: row } : row)) },
            fields: [{ key: 'rows', type: 'rows', label: word(`parts.${part}`), add: word(`add.${part}`), of: of() }],
            take: ({ rows }) => ({ content: { ...draft.content, [part]: (rows ?? []).map((row) => (part === 'stops' ? row.text : row)) } }),
        });
    }

    return { first, forms };
}
