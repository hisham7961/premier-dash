/*
 * The forms about a decision: asking a question, writing its options and what is chosen, putting it off, telling
 * what came of it. What they offer comes from `GET board-material` and `GET decisions/people`, asked for once.
 *
 * What the board weighs is one version, written whole by the server: a form sends the part it is about with the
 * revision that was read, so that two who write at once are told.
 */
import { computed } from 'vue';
import { countryOptions } from '../lib/countries.js';
import { decisionAt, optionsToSend, SEVERITIES } from '../lib/strategy/board.js';
import { evidenceOption, idsOf, useEvidenceField } from './useEvidenceField.js';
import { BASES, projectFields, projectHeld, projectOf } from '../lib/strategy/project.js';
import { sentenceOf } from '../lib/strategy/words.js';
import { saidIn } from '../lib/bilingual.js';
import { useI18n } from '../i18n/index.js';
import { useStrategyApi, useStrategyResource } from './useStrategyView.js';

const ABILITIES = ['enough', 'tight', 'not_enough', 'unknown'];
const REACTIONS = ['none', 'mild', 'strong', 'unknown'];
const STEPS = ['low', 'medium', 'high'];
const OWN = 'own';

/** @param {() => boolean} may whether this reader may write, and so may ask what there is to choose from */
export function useBoardMaterial(may) {
    const { locale } = useI18n();
    const material = useStrategyResource((ask) => ask('/board-material'), { ready: may });
    const persons = useStrategyResource((ask) => ask('/decisions/people'), { ready: may });
    const all = computed(() => material.data.value?.data ?? {});
    const named = (one) => sentenceOf(one.name, locale.value) ?? saidIn(one.name, locale.value) ?? one.key;

    return {
        all,
        options: (list) => (all.value[list] ?? []).map((one) => ({ value: one.key, label: named(one) })),
        people: computed(() => (persons.data.value?.data ?? []).map(({ id, name }) => ({ value: id, label: name }))),
        /** Every criterion with what the model gives it, in the order of the model. */
        criteria: computed(() => (all.value.criteria ?? []).map((one) => ({ key: one.key, name: named(one), weight: one.weight }))),
        seesMoney: computed(() => all.value.may_see_money === true),
    };
}

/** Whoever holds it now stays on the list, also where they could not be named today. */
const withWhoever = (people, held) => (held && !people.some(({ value }) => value === held.id) ? [{ value: held.id, label: held.name }, ...people] : people);

export function useBoardForms(material) {
    const { t, locale } = useI18n();
    const center = useStrategyApi();
    const evidence = useEvidenceField();
    const word = (key, values) => t(`strategy.board.form.${key}`, values);
    const choices = (codes, family) => codes.map((value) => ({ value, label: t(`${family}.${value}`) }));
    const reason = (key, more = {}) => ({ key: 'note', type: 'long', label: word(key), required: true, ...more });
    const person = (more) => ({ type: 'choice', label: word('holder'), options: material.people.value, ...more });
    const severity = () => ({ key: 'severity', type: 'choice', label: word('severity'), options: choices(SEVERITIES, 'strategy.parts.severity'), start: 'medium', required: true });
    const at = (one, rest = '') => `/decisions/${one.id}${rest}`;
    const write = (one, body) => center.put(at(one, '/version'), { revision: one.version?.revision ?? 0, ...body });

    /** A question for the company, with nothing else asked for: its options are written on its own page. */
    const begin = () => ({
        title: word('begin'), body: word('beginNote'), action: word('beginDo'), said: word('begun'),
        fields: [
            { key: 'question', type: 'long', label: word('question'), hint: word('questionHint'), required: true },
            { key: 'kind', type: 'choice', label: word('kind'), options: material.options('kinds'), required: true },
            { key: 'decide_by', type: 'date', label: word('decideBy') },
            { key: 'why', type: 'long', label: word('why'), rest: true },
            { ...severity(), rest: true },
            { ...person({ key: 'holder_id', hint: word('holderHint') }), rest: true },
        ],
        send: (body) => center.post('/decisions', { ...body, language: locale.value }),
    });

    const change = (one) => ({
        title: word('change'), action: t('app.save'), held: { holder_id: one.holder?.id, severity: one.severity, decide_by: one.decide_by, why: one.why },
        fields: [person({ key: 'holder_id', options: withWhoever(material.people.value, one.holder) }), severity(), { key: 'decide_by', type: 'date', label: word('decideBy') }, { key: 'why', type: 'long', label: word('why') }],
        send: (body) => center.patch(at(one), body),
    });

    const wording = (one) => ({
        title: word('wording'), body: word('wordingNote'), action: t('app.save'), held: { question: one.version?.question ?? saidIn(one.title, one.language), scope: one.version?.scope, baseline: one.version?.baseline },
        fields: [
            { key: 'question', type: 'long', label: word('question'), required: true },
            { key: 'scope', type: 'long', label: word('scope'), hint: word('scopeHint') },
            { key: 'baseline', type: 'long', label: word('baseline'), hint: word('baselineHint') },
        ],
        send: (body) => write(one, body),
    });

    const optionHeld = (option) => (option ? {
        name: option.name, what: option.what, countries: option.countries, serves: option.serves, ability: option.ability?.state, ability_because: option.ability?.because, reaction: option.reaction?.state, reaction_because: option.reaction?.because,
        risks: option.risks, levers: option.levers, amount: option.cost?.amount, currency: option.cost?.currency, basis: option.cost?.basis, evidence_ids: (option.evidence_ids ?? []).map((id) => ({ id })),
    } : { currency: material.all.value.currency, ability: null });

    /** What a form says of an option, as the server keeps it. What the form does not ask about stays as it was. */
    const optionOf = (body, option) => ({
        ...option, name: body.name ?? option?.name, what: body.what ?? null, countries: body.countries ?? [], serves: body.serves ?? option?.serves ?? [], risks: body.risks ?? [], levers: body.levers ?? [], evidence_ids: idsOf(body.evidence_ids),
        ability: body.ability ? { state: body.ability, because: body.ability_because ?? null } : null,
        reaction: body.reaction ? { state: body.reaction, because: body.reaction_because ?? null } : null,
        ...(material.seesMoney.value ? { cost: body.amount ? { amount: body.amount, currency: body.currency, basis: body.basis ?? 'assumed' } : null } : {}),
    });

    /** The options with this one in them, in its place or as the last. */
    const withOne = (one, option, now) => {
        const all = optionsToSend(one.version);

        return option ? all.map((its) => (its.key === option.key ? now : its)) : [...all, now];
    };

    /** @param {object[]} [known] evidence it names already, so that its words are there */
    const option = (one, option = null, known = []) => ({
        title: word(option ? 'optionChange' : 'optionAdd'), body: word('optionNote'), size: 'lg', action: t('app.save'), said: word('written'), held: optionHeld(option),
        fields: [
            { key: 'name', type: 'text', label: word('name'), required: true, wide: true },
            { key: 'what', type: 'long', label: word('what') },
            { key: 'countries', type: 'several', label: word('countries'), hint: word('countriesHint'), options: countryOptions(locale.value) },
            ...((material.all.value.goals ?? []).length > 0 ? [{ key: 'serves', type: 'several', label: word('serves'), options: material.options('goals') }] : []),
            { key: 'ability', type: 'choice', label: word('ability'), options: choices(ABILITIES, 'strategy.board.ability') },
            { key: 'ability_because', type: 'text', label: word('abilityBecause'), when: ({ ability }) => Boolean(ability) && ability !== 'unknown' },
            { key: 'reaction', type: 'choice', label: word('reaction'), hint: word('reactionHint'), options: choices(REACTIONS, 'strategy.board.reaction') },
            { key: 'reaction_because', type: 'text', label: word('reactionBecause'), when: ({ reaction }) => Boolean(reaction) && reaction !== 'unknown' },
            {
                key: 'risks', type: 'rows', startsEmpty: true, label: word('risks'), hint: word('risksHint'), add: word('riskAdd'), of: [
                    { key: 'text', type: 'text', label: word('risk'), required: true, wide: true },
                    { key: 'likelihood', type: 'choice', label: word('likelihood'), options: choices(STEPS, 'strategy.board.steps'), required: true },
                    { key: 'effect', type: 'choice', label: word('effect'), options: choices(STEPS, 'strategy.board.steps'), required: true },
                    { key: 'answer', type: 'text', label: word('answer'), wide: true },
                ],
            },
            ...(material.seesMoney.value ? [
                { key: 'amount', type: 'money', currency: 'currency', label: word('cost'), hint: word('costHint') },
                { key: 'basis', type: 'choice', label: word('costBasis'), options: choices(['quoted', 'assumed'], 'strategy.parts.project.bases'), when: ({ amount }) => Boolean(amount) },
                {
                    key: 'levers', type: 'rows', startsEmpty: true, label: word('levers'), hint: word('leversHint'), add: word('leverAdd'), of: [
                        { key: 'lever', type: 'choice', label: word('lever'), options: material.options('levers'), required: true },
                        { key: 'percent', type: 'percent', label: word('percent'), required: true },
                    ],
                },
            ] : []),
            evidence(known.map((row) => evidenceOption(row, locale.value))),
        ],
        send: (body) => write(one, { options: withOne(one, option, optionOf(body, option)) }),
    });

    /** What an option costs and brings in, month by month, for the engine of projects. */
    const money = (one, option) => ({
        title: word('money'), body: word('moneyNote'), size: 'lg', action: t('app.save'), said: word('written'), held: option.project ? projectHeld(option.project) : { currency: material.all.value.currency }, fields: projectFields({ t }),
        send: (body) => write(one, { options: withOne(one, option, { ...option, project: projectOf(body, option.project) }) }),
    });

    const drop = (one, option) => ({ title: word('drop'), body: word('dropNote', { name: option.name }), action: word('dropDo'), danger: true, said: word('written'), send: () => write(one, { options: optionsToSend(one.version).filter(({ key }) => key !== option.key) }) });

    const assumptions = (one) => ({
        title: word('assumptions'), body: word('assumptionsNote'), size: 'lg', action: t('app.save'), held: { assumptions: one.version?.assumptions },
        fields: [{
            key: 'assumptions', type: 'rows', label: word('assumptions'), add: word('assumptionAdd'), of: [
                { key: 'evidence_ids', type: 'kept' },
                { key: 'text', type: 'text', label: word('assumption'), required: true, wide: true },
                { key: 'basis', type: 'choice', label: word('basis'), options: choices(BASES, 'strategy.parts.project.bases'), required: true },
                { key: 'source', type: 'text', label: word('source'), hint: word('sourceHint') },
            ],
        }],
        send: ({ assumptions: rows = [] }) => write(one, { assumptions: rows.map((row) => ({ ...row, evidence_ids: row.evidence_ids || [] })) }),
    });

    const weights = (one) => ({
        title: word('weights'), body: word('weightsNote'), action: t('app.save'), held: { ...Object.fromEntries(material.criteria.value.map(({ key, weight }) => [key, one.version?.weights[key] ?? weight])), weights_because: one.version?.weights_because },
        fields: [...material.criteria.value.map(({ key, name }) => ({ key, type: 'number', label: name })), { key: 'weights_because', type: 'long', label: word('weightsBecause'), required: true }],
        send: ({ weights_because: because, ...own }) => write(one, { weights: Object.fromEntries(Object.entries(own).filter(([, value]) => value !== null)), weights_because: because }),
    });

    const choice = (one) => {
        const { chosen, because, responsible, holds_until: until, measure, options = [] } = one.version ?? {};
        const isJudged = ({ metric }) => Boolean(metric);
        const isOwn = ({ metric }) => metric === OWN;

        return {
            title: word('choice'), body: word('choiceNote'), size: 'lg', action: t('app.save'), said: word('written'),
            held: {
                chosen, because, responsible_id: responsible?.id, holds_until: until, metric: measure?.metric, name: measure?.metric === OWN ? measure.name.en : null, unit: measure?.unit,
                expected: measure?.expected, higher_is_better: measure?.higher_is_better ?? true, tolerance: measure?.tolerance ?? '5', from: measure?.from, to: measure?.to,
            },
            fields: [
                { key: 'chosen', type: 'choice', label: word('chosen'), options: options.map(({ key, name }) => ({ value: key, label: name })), required: true },
                { key: 'because', type: 'long', label: word('because'), required: true },
                person({ key: 'responsible_id', label: word('responsible'), options: withWhoever(material.people.value, responsible), required: true }),
                { key: 'holds_until', type: 'date', label: word('holdsUntil'), hint: word('holdsUntilHint'), required: true },
                { key: 'metric', type: 'choice', label: word('metric'), hint: word('metricHint'), options: material.options('measures'), required: true },
                { key: 'name', type: 'text', label: word('measureName'), required: true, when: isOwn },
                { key: 'unit', type: 'text', label: word('unit'), when: isOwn },
                { key: 'expected', type: 'number', label: word('expected'), required: true, when: isJudged },
                { key: 'higher_is_better', type: 'yes_no', label: word('higherIsBetter'), required: true, when: isJudged },
                { key: 'tolerance', type: 'percent', label: word('tolerance'), hint: word('toleranceHint'), when: isJudged },
                { key: 'from', type: 'date', label: word('from'), required: true, when: isJudged },
                { key: 'to', type: 'date', label: word('to'), required: true, when: isJudged },
            ],
            send: ({ chosen: now, because: why, responsible_id: who, holds_until: day, ...judged }) => write(one, { chosen: now, because: why, responsible_id: who, holds_until: day, measure: judged }),
        };
    };

    /** One piece of work, about a decision or out of what a meeting left open. */
    const task = (path, title = null) => ({
        title: word('task'), body: word('taskNote'), action: word('taskDo'), said: word('taskGiven'), held: { title },
        fields: [
            { key: 'title', type: 'text', label: word('taskTitle'), required: true, wide: true }, { key: 'detail', type: 'long', label: word('taskDetail') },
            person({ key: 'for_id', label: word('taskFor'), hint: word('taskForHint') }), { key: 'target_on', type: 'date', label: word('taskOn') },
        ],
        send: (body) => center.post(path, body),
    });

    const outcome = (one) => (one.version?.measure?.metric === OWN
        ? { title: word('outcome'), body: word('outcomeOwn', { what: one.version.measure.name.en }), action: t('app.save'), said: word('measured'), fields: [{ key: 'value', type: 'number', label: word('value'), required: true }, { key: 'note', type: 'long', label: word('valueNote'), required: true }], send: (body) => center.post(at(one, '/outcome'), body) }
        : { title: word('outcome'), body: word('outcomeBooks'), action: word('outcomeDo'), said: word('measured'), send: () => center.post(at(one, '/outcome'), {}) });

    const lesson = (one) => ({ title: word('lesson'), body: word('lessonNote'), action: t('app.save'), said: word('lessonWritten'), fields: [{ key: 'text', type: 'long', label: word('lessonText'), required: true }], send: (body) => center.post(at(one, '/lessons'), { ...body, language: locale.value }) });

    return { at, begin, change, wording, option, money, drop, assumptions, weights, choice, task, outcome, lesson, reason, word, center, to: (answer) => decisionAt(answer.data.id) };
}
