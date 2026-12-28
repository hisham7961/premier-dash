/*
 * The forms of a plan. What they offer (figures, people, budgets, products) is asked for as one is opened, so that
 * nobody is offered what they may no longer see. A line is changed alone and goes back with the whole of its part.
 */
import { choicesFrom, LEVELS, objectivesWith, PARTS, partWith, SPANS, WORK_STATES } from '../lib/strategy/plans.js';
import { BASES, projectFields, projectHeld, projectOf } from '../lib/strategy/project.js';
import { countryOptions } from '../lib/countries.js';
import { formatDateRange } from '../lib/format.js';
import { inLocale } from '../lib/bilingual.js';
import { sentenceOf } from '../lib/strategy/words.js';
import { evidenceOption, idsOf, useEvidenceField } from './useEvidenceField.js';
import { useDialog } from './useDialog.js';
import { useI18n } from '../i18n/index.js';
import { useStrategyApi } from './useStrategyView.js';

const kept = (values) => Object.fromEntries(Object.entries(values).filter(([, value]) => value !== null && value !== undefined && value !== ''));
const named = ({ key, value }, language) => inLocale(value, 'name', language) || (typeof value === 'string' ? value : key);

/**
 * @param {() => object|null} plan the plan as its address answered, with the version that is shown
 * @param {(answer: object) => void} done after something was saved
 */
export function usePlanForms(plan, done) {
    const { t, locale } = useI18n();
    const center = useStrategyApi();
    const evidenceField = useEvidenceField();
    const dialog = useDialog(done);
    const word = (key, values) => t(`strategy.plans.form.${key}`, values);

    const material = async () => (await center.get('/plan-material')).data;
    const version = () => plan().version;
    const at = () => `/plans/${plan().id}/versions/${version().version}`;
    const save = (parts) => center.patch(at(), { revision: version().revision, ...parts });
    const people = (all) => all.people.map(({ id, name }) => ({ value: id, label: name }));
    const levels = () => choicesFrom(LEVELS, (one) => t(`strategy.parts.severity.${one}`));
    const bases = () => choicesFrom(BASES, (one) => t(`strategy.parts.project.bases.${one}`));
    const themes = () => version().themes.map(({ key, name }) => ({ value: key, label: name }));
    const languages = () => [{ value: 'ar', label: word('arabic') }, { value: 'en', label: word('english') }];
    const figures = (all) => all.figures.map(({ id, name }) => ({ value: id, label: sentenceOf(name, locale.value) }));
    const spans = (all, metric) => choicesFrom(all.figures.find(({ id }) => id === metric)?.over ?? SPANS, (one) => word(`spans.${one}`));
    const person = (all, label = word('person')) => ({ key: 'person_id', type: 'choice', label, options: people(all) });
    const ask = (name, make) => dialog.ask(async () => make(await material()), name);

    /** Taken out after it was asked once more. */
    const drop = (name, parts) => dialog.ask({ title: word('dropTitle', { name }), body: word('dropBody'), action: word('drop'), danger: true, send: () => save(parts()) });

    /* ── A plan begun ── */

    /** What it is for, its days and who looks after it decide; that it takes the place of another is said by a few. */
    const begin = (plans, go) => ask('begin', (all) => ({
        title: word('beginTitle'), action: word('begin'), said: word('begun'), size: 'lg', held: { language: locale.value }, after: go,
        fields: [
            { key: 'name', type: 'text', wide: true, label: word('name'), required: true },
            { key: 'language', type: 'choice', label: word('language'), required: true, options: languages(), hint: word('languageHint') },
            { key: 'summary', type: 'long', label: word('summary') },
            { key: 'starts_on', type: 'date', label: word('startsOn') },
            { key: 'ends_on', type: 'date', label: word('endsOn') },
            { key: 'owner_id', type: 'choice', label: word('owner'), options: people(all) },
            ...(plans.length > 0 ? [{ key: 'instead_of', type: 'choice', rest: true, label: word('insteadOf'), hint: word('insteadOfHint'), options: plans.map(({ id, name }) => ({ value: id, label: name })) }] : []),
        ],
        send: (body) => center.post('/plans', body),
    }));

    const question = (go) => ask('question', (all) => ({
        title: word('questionTitle'), body: word('questionBody'), action: word('makeDraft'), said: word('draftMade'), size: 'lg', held: { language: locale.value }, after: go,
        fields: [
            { key: 'question', type: 'text', wide: true, label: word('question'), hint: word('questionHint'), required: true },
            { key: 'metric', type: 'choice', label: word('metric'), required: true, options: figures(all) },
            { key: 'over', type: 'choice', label: word('over'), required: true, options: ({ metric }) => spans(all, metric) },
            { key: 'how', type: 'choice', label: word('how'), required: true, options: choicesFrom(['times', 'percent', 'value'], (one) => word(`hows.${one}`)) },
            { key: 'by', type: 'number', label: word('by'), hint: word('byHint'), required: true },
            { key: 'until', type: 'date', label: word('until'), required: true },
            { key: 'countries', type: 'several', label: word('countries'), options: countryOptions(locale.value) },
            { key: 'language', type: 'choice', label: word('language'), required: true, options: languages() },
        ],
        send: (body) => center.post('/plans/from-question', body),
    }));

    /* ── The parts of a draft ── */

    const frame = () => ask('frame', (all) => {
        const now = version();

        return {
            title: word('frameTitle'), size: 'lg', held: { ...now, owner_id: now.owner?.id },
            fields: [
                { key: 'name', type: 'text', wide: true, label: word('name'), required: true },
                { key: 'summary', type: 'long', label: word('summary') },
                { key: 'starts_on', type: 'date', label: word('startsOn') },
                { key: 'ends_on', type: 'date', label: word('endsOn') },
                { key: 'owner_id', type: 'choice', label: word('owner'), hint: word('ownerHint'), options: people(all) },
                { key: 'countries', type: 'several', label: word('countries'), options: countryOptions(locale.value) },
                ...(all.offers.length > 0 ? [{ key: 'offer_keys', type: 'several', label: word('offers'), options: all.offers.map((one) => ({ value: one.key, label: named(one, locale.value) })) }] : []),
                ...(all.segments.length > 0 ? [{ key: 'segment_keys', type: 'several', label: word('segments'), options: all.segments.map((one) => ({ value: one.key, label: named(one, locale.value) })) }] : []),
                { key: 'because', type: 'long', label: word('because'), hint: word('becauseHint') },
                { key: 'trade_off', type: 'long', label: word('tradeOff'), hint: word('tradeOffHint') },
            ],
            send: save,
        };
    });

    const themesForm = () => dialog.ask({
        title: word('themesTitle'), size: 'lg', held: { themes: version().themes },
        fields: [{
            key: 'themes', type: 'rows', label: word('themes'), hint: word('themesHint'), add: word('addTheme'),
            of: [
                { key: 'key', type: 'kept' },
                { key: 'name', type: 'text', label: word('name'), required: true },
                { key: 'priority', type: 'choice', label: word('priority'), options: [1, 2, 3, 4, 5].map((one) => ({ value: one, label: word(`priorities.${one}`) })) },
                { key: 'why', type: 'text', wide: true, label: word('why') },
            ],
        }],
        send: (body) => save({ themes: body.themes ?? [] }),
    }, 'themes');

    const objective = (one = null) => ask('objective', (all) => ({
        title: word(one ? 'objectiveChange' : 'objectiveAdd'), held: one ? { ...one, person_id: one.person?.id } : {},
        fields: [
            { key: 'name', type: 'text', wide: true, label: word('objective'), hint: word('objectiveHint'), required: true },
            ...(themes().length > 0 ? [{ key: 'theme_key', type: 'choice', label: word('theme'), options: themes() }] : []),
            { key: 'due_on', type: 'date', label: word('dueOn') },
            person(all),
            { key: 'why', type: 'long', label: word('why') },
        ],
        send: (body) => {
            const results = one ? PARTS.objectives(version()).find(({ key }) => key === one.key).key_results : [];

            return save({ objectives: partWith(version(), 'objectives', one?.key ?? null, kept({ ...body, key_results: results })) });
        },
    }));

    const keyResult = (of, one = null) => ask('result', (all) => ({
        title: word(one ? 'resultChange' : 'resultAdd'), body: word('resultBody'), size: 'lg',
        held: one ? { ...one, person_id: one.person?.id, baseline: one.baseline?.value } : { measure: 'metric', better: 'up' },
        fields: [
            { key: 'name', type: 'text', wide: true, label: word('result'), required: true },
            { key: 'measure', type: 'choice', label: word('measure'), required: true, options: choicesFrom(['metric', 'counted'], (it) => word(`measures.${it}`)) },
            { key: 'metric', type: 'choice', label: word('metric'), required: true, when: ({ measure }) => measure === 'metric', options: figures(all) },
            { key: 'over', type: 'choice', label: word('over'), required: true, when: ({ measure }) => measure === 'metric', options: ({ metric }) => spans(all, metric) },
            { key: 'unit', type: 'text', label: word('unit'), hint: word('unitHint'), required: true, when: ({ measure }) => measure === 'counted' },
            { key: 'baseline', type: 'number', label: word('baseline'), when: ({ measure }) => measure === 'counted' },
            { key: 'baseline_on', type: 'date', label: word('baselineOn'), hint: word('baselineHint') },
            { key: 'target', type: 'number', label: word('target'), required: true },
            { key: 'target_on', type: 'date', label: word('targetOn'), required: true },
            { key: 'better', type: 'choice', label: word('better'), required: true, options: choicesFrom(['up', 'down'], (it) => word(`betters.${it}`)) },
            person(all),
            { key: 'note', type: 'text', wide: true, label: word('note') },
        ],
        send: (body) => save({ objectives: objectivesWith(version(), of.key, one?.key ?? null, kept(body)) }),
    }));

    const heldWork = (one) => ({ ...one, person_id: one.person?.id, amount: one.budget?.amount, currency: one.budget?.currency, basis: one.budget?.basis.value, source: one.budget?.source });
    const initiative = (one = null) => ask('initiative', (all) => ({
        title: word(one ? 'workChange' : 'workAdd'), size: 'lg', held: one ? heldWork(one) : {},
        fields: [
            { key: 'name', type: 'text', wide: true, label: word('work'), required: true },
            { key: 'what', type: 'long', label: word('what') },
            ...(themes().length > 0 ? [{ key: 'theme_key', type: 'choice', label: word('theme'), options: themes() }] : []),
            ...(version().objectives.length > 0 ? [{ key: 'objective_keys', type: 'several', label: word('serves'), options: version().objectives.map(({ key, name }) => ({ value: key, label: name })) }] : []),
            { key: 'starts_on', type: 'date', label: word('startsOn') },
            { key: 'due_on', type: 'date', label: word('dueOn') },
            person(all),
            { key: 'country', type: 'choice', label: word('country'), options: countryOptions(locale.value) },
            { key: 'amount', type: 'money', currency: 'currency', label: word('budget') },
            { key: 'basis', type: 'choice', label: word('basis'), required: true, when: ({ amount }) => Boolean(amount), options: bases() },
            { key: 'source', type: 'text', label: word('source'), hint: word('sourceHint'), when: ({ amount }) => Boolean(amount) },
            ...(all.budgets.length > 0 ? [{ key: 'budget_id', type: 'choice', label: word('fromBudget'), options: all.budgets.map((it) => ({ value: it.id, label: `${it.member ? `${it.member}: ` : ''}${it.amount} ${it.currency}, ${formatDateRange(it.from, it.to, locale.value)}` })) }] : []),
            { key: 'means', type: 'words', label: word('means'), hint: word('meansHint'), options: [] },
            ...(version().initiatives.some(({ key }) => key !== one?.key) ? [{ key: 'waits_for', type: 'several', label: word('waitsFor'), options: version().initiatives.filter(({ key }) => key !== one?.key).map(({ key, name }) => ({ value: key, label: name })) }] : []),
            { key: 'milestones', type: 'rows', label: word('milestones'), add: word('addMilestone'), of: [{ key: 'key', type: 'kept' }, { key: 'name', type: 'text', label: word('milestone'), required: true }, { key: 'on', type: 'date', label: word('on'), required: true }] },
        ],
        send: ({ amount, currency, basis, source, ...body }) => save({ initiatives: partWith(version(), 'initiatives', one?.key ?? null, kept({ ...body, budget: amount ? kept({ amount, currency, basis, source }) : null, project: one?.project })) }),
    }));

    const project = (one) => dialog.ask({
        title: word('projectTitle', { name: one.name }), body: word('projectBody'), size: 'lg', action: word('workOut'), said: word('workedOut'),
        fields: projectFields({ t }), held: projectHeld(one.project),
        send: (body) => save({ initiatives: partWith(version(), 'initiatives', one.key, { ...PARTS.initiatives(version()).find(({ key }) => key === one.key), project: projectOf(body, one.project) }) }),
    }, 'project');

    const assumption = (one = null) => ask('assumption', async (all) => {
        const known = one?.evidence_ids?.length ? (await center.get(`/plans/${plan().id}/evidence`, { version: version().version, key: one.key })).data.rows.map((it) => evidenceOption(it, locale.value)) : [];

        return {
            title: word(one ? 'assumptionChange' : 'assumptionAdd'), size: 'lg', held: one ? { ...one, basis: one.basis?.value, evidence_ids: (one.evidence_ids ?? []).map((id) => ({ id })) } : { basis: 'assumed' },
            fields: [
                { key: 'text', type: 'long', label: word('assumption'), required: true },
                { key: 'basis', type: 'choice', label: word('basis'), required: true, options: bases() },
                { key: 'source', type: 'text', label: word('source'), hint: word('sourceHint') },
                evidenceField(known),
                { key: 'metric', type: 'choice', label: word('watchedBy'), hint: word('watchedByHint'), options: figures(all) },
                { key: 'over', type: 'choice', label: word('over'), required: true, when: ({ metric }) => Boolean(metric), options: ({ metric }) => spans(all, metric) },
                { key: 'expected', type: 'number', label: word('expected'), required: true, when: ({ metric }) => Boolean(metric) },
                { key: 'tolerance', type: 'percent', label: word('tolerance'), hint: word('toleranceHint'), required: true, when: ({ metric }) => Boolean(metric) },
            ],
            send: (body) => save({ assumptions: partWith(version(), 'assumptions', one?.key ?? null, kept({ ...body, evidence_ids: idsOf(body.evidence_ids) })) }),
        };
    });

    const risk = (one = null) => ask('risk', (all) => ({
        title: word(one ? 'riskChange' : 'riskAdd'), held: one ?? {},
        fields: [
            { key: 'text', type: 'long', label: word('risk'), required: true },
            { key: 'likelihood', type: 'choice', label: word('likelihood'), options: levels() },
            { key: 'effect', type: 'choice', label: word('effect'), options: levels() },
            { key: 'answer', type: 'long', label: word('answer'), hint: word('answerHint') },
            person(all),
        ],
        send: (body) => save({ risks: partWith(version(), 'risks', one?.key ?? null, kept(body)) }),
    }));

    /* ── What happened since it was approved ── */

    const step = (one, milestone = null) => dialog.ask({
        title: word('stepTitle', { name: milestone?.name ?? one.name }), action: word('noteIt'), said: word('noted'),
        held: { state: (milestone ?? one).step.state.value === 'not_begun' ? 'underway' : (milestone ?? one).step.state.value },
        fields: [
            { key: 'state', type: 'choice', label: word('state'), required: true, options: choicesFrom(WORK_STATES, (it) => t(`strategy.plans.workStates.${it}`)) },
            { key: 'on', type: 'date', label: word('on'), required: true },
            { key: 'note', type: 'long', label: word('whatHappened'), hint: word('whatHappenedHint') },
        ],
        send: (body) => center.post(`/plans/${plan().id}/steps`, { ...body, initiative: one.key, ...(milestone ? { milestone: milestone.key } : {}) }),
    }, 'step');

    const count = (line) => dialog.ask({
        title: word('countTitle', { name: line.name }), action: word('noteIt'), said: word('noted'),
        fields: [
            { key: 'value', type: 'number', label: word('counted', { unit: line.unit }), required: true },
            { key: 'on', type: 'date', label: word('on'), required: true },
            { key: 'note', type: 'text', wide: true, label: word('note') },
        ],
        send: (body) => center.post(`/plans/${plan().id}/readings`, { ...body, key_result: line.key }),
    }, 'count');

    const task = (one) => ask('task', (all) => ({
        title: word('taskTitle', { name: one.name }), action: word('give'), said: word('given'),
        fields: [
            { key: 'detail', type: 'long', label: word('taskDetail') },
            { key: 'target_on', type: 'date', label: word('dueOn'), hint: one.due_on ? word('taskDue') : null },
            { key: 'for', type: 'choice', label: word('for'), options: people(all) },
        ],
        send: (body) => center.post(`/plans/${plan().id}/tasks`, { ...body, initiative: one.key }),
    }));

    const link = (items) => ask('link', (all) => ({
        title: word('linkTitle'), action: word('link'), said: word('linked'), size: 'lg',
        fields: [
            { key: 'record_id', type: 'pick', label: word('record'), hint: word('recordHint'), required: true, search: (words) => found(words, all.can_hang.map(({ key }) => key)) },
            { key: 'item', type: 'choice', label: word('hangsOn'), required: true, options: items.map((it) => ({ value: `${it.item}/${it.key}`, label: `${t(`strategy.plans.items.${it.item}`)}: ${it.name}` })) },
            { key: 'role', type: 'choice', label: word('role'), required: true, options: choicesFrom(['serves', 'threatens', 'led_to'], (it) => word(`roles.${it}`)) },
            { key: 'because', type: 'text', wide: true, label: word('linkBecause') },
        ],
        // A record is named with its kind, because the search answers for every kind at once.
        send: ({ item, record_id: record, ...body }) => {
            const [kind, id] = String(record).split('/');

            return center.post(`/plans/${plan().id}/links`, { ...body, kind, record_id: Number(id), item: item.split('/')[0], item_key: item.slice(item.indexOf('/') + 1) });
        },
    }));

    async function found(words, kinds) {
        const { data } = await center.get('/search', { q: words, per_group: 10 });

        return data.filter(({ type }) => kinds.includes(type)).flatMap((group) => group.results.map((it) => ({ value: `${group.type}/${it.id}`, label: it.title, note: locale.value === 'ar' ? group.label_ar : group.label })));
    }

    return {
        dialog, begin, question, frame, themes: themesForm, objective, keyResult, initiative, project, assumption, risk, step, count, task, link,
        dropObjective: (one) => drop(one.name, () => ({ objectives: partWith(version(), 'objectives', one.key, null) })),
        dropResult: (of, one) => drop(one.name, () => ({ objectives: objectivesWith(version(), of.key, one.key, null) })),
        dropInitiative: (one) => drop(one.name, () => ({ initiatives: partWith(version(), 'initiatives', one.key, null) })),
        dropAssumption: (one) => drop(one.text, () => ({ assumptions: partWith(version(), 'assumptions', one.key, null) })),
        dropRisk: (one) => drop(one.text, () => ({ risks: partWith(version(), 'risks', one.key, null) })),
    };
}
