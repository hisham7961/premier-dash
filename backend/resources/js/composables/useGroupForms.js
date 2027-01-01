/*
 * What is written about several companies: a choice of them, options in an order, a scenario, something they do
 * together, and how two options belong together. The companies a form offers are the ones in the view it was opened
 * from; those of a record stay as they were named when it was begun.
 */
import { ABOUT, CRITERIA, EVERY, TIES, newKey, weightsOf } from '../lib/strategy/group.js';
import { BASES } from '../lib/strategy/project.js';
import { inLocale } from '../lib/bilingual.js';
import { useDialog } from './useDialog.js';
import { useI18n } from '../i18n/index.js';
import { useStrategyApi } from './useStrategyView.js';

/** As many options as a record can hold are offered, and a page of the list has fifty. */
const PAGES = 4;

/**
 * @param {() => object|null} scope the companies in view, as an answer about several names them
 * @param {(answer: object) => void} done after something was saved
 */
export function useGroupForms(scope, done) {
    const { t, locale } = useI18n();
    const center = useStrategyApi();
    const dialog = useDialog(done);
    const word = (key, values) => t(`strategy.group.write.${key}`, values);
    const choices = (all, family) => all.map((value) => ({ value, label: t(`strategy.group.${family}.${value}`) }));
    const companies = (of) => (of ?? scope()?.companies ?? []).map((one) => ({ value: one.id, label: inLocale(one, 'name', locale.value) }));

    async function options() {
        const first = await center.get('/capital');
        const more = await Promise.all(Array.from({ length: Math.min(first.meta.last_page, PAGES) - 1 }, (_, index) => center.get('/capital', { page: index + 2 })));
        const called = Object.fromEntries(companies(first.scope.companies).map(({ value, label }) => [value, label]));

        return [first, ...more].flatMap(({ data }) => data.options).map((one) => ({ value: one.id, label: `${one.title} (${called[one.company_id]})` }));
    }

    /** The same foot for every kind: what a record is called, its companies while it is new, a note, and why it changed. */
    const record = (kind, one, { fields, held = {}, content }) => {
        const key = newKey();

        return {
            title: word(one ? 'changeTitle' : `new.${kind}`), action: word(one ? 'save' : 'keep'), said: word('saved'), size: 'lg',
            held: { name: one?.name, note: one?.content.note, company_ids: (scope()?.companies ?? []).map(({ id }) => id), ...held },
            fields: [
                { key: 'name', type: 'text', wide: true, label: word('name'), required: true },
                ...(one ? [] : [{ key: 'company_ids', type: 'several', label: word('companies'), hint: word('companiesHint'), required: true, options: companies() }]),
                ...fields,
                { key: 'note', type: 'long', label: word('note') },
                ...(one ? [{ key: 'because', type: 'text', wide: true, label: word('because') }] : []),
            ],
            send: (body) => {
                const said = { name: body.name, language: one?.language ?? locale.value, note: body.note ?? null, ...content(body) };

                return one ? center.put(`/records/${one.id}`, { ...said, version: one.version, because: body.because ?? null })
                    : center.post(`/records/${kind}`, { ...said, company_ids: body.company_ids.map(Number), request_key: key });
            },
        };
    };

    const ownCompanies = (one) => companies(one?.companies);
    const orderFields = () => [
        { key: 'currency', type: 'text', label: word('currency'), hint: word('currencyHint'), required: true },
        { key: 'available', type: 'number', label: word('available'), hint: word('availableHint'), rest: false },
    ];
    const weightFields = () => CRITERIA.map((key, index) => ({ key: `weight_${key}`, type: 'number', label: t(`strategy.group.weights.${key}`), hint: index === 0 ? word('weightHint') : undefined }));
    const weightsHeld = (weights) => Object.fromEntries(CRITERIA.map((key) => [`weight_${key}`, weights?.[key]]).filter(([, value]) => value !== undefined && value !== null).map(([key, value]) => [key, String(value)]));

    /** Laid in an order on the page. It asks and writes nothing, so nothing is told as done: the order itself says it, or why there is none. */
    const order = (held, weights, go) => dialog.ask({
        title: word('orderTitle'), body: word('orderBody'), action: word('orderAct'), said: null, after: () => {},
        held: { ...held, ...weightsHeld(held?.weights ?? weights) },
        fields: [...orderFields(), ...weightFields()],
        send: async (body) => { await go({ currency: body.currency.toUpperCase(), available: body.available, weights: weightsOf(body) }); return {}; },
    });

    const makers = {
        selection: (one) => record('selection', one, { fields: [], content: () => ({}) }),
        comparison: async (one, held = {}) => record('comparison', one, {
            held: one ? { ...one.content, option_ids: one.content.option_ids, ...weightsHeld(one.content.weights) } : { ...held, ...weightsHeld(held.weights) },
            fields: [...orderFields(), { key: 'option_ids', type: 'several', label: word('options'), hint: word('optionsHint'), options: await options() }, ...weightFields()],
            content: (body) => ({
                currency: body.currency.toUpperCase(), available: body.available ?? null, option_ids: (body.option_ids ?? []).map(Number),
                rates_on: one?.content.rates_on ?? null, ...(weightsOf(body) ? { weights: weightsOf(body) } : {}),
            }),
        }),
        scenario: async (one) => record('scenario', one, {
            held: { choices: one?.content.choices ?? [] },
            fields: [{
                key: 'choices', type: 'rows', label: word('choices'), hint: word('choicesHint'), add: word('addChoice'), required: true,
                of: [
                    { key: 'option_id', type: 'choice', label: word('option'), required: true, options: await options() },
                    { key: 'case', type: 'choice', label: word('case'), required: true, options: ['base', 'best', 'worst'].map((value) => ({ value, label: t(`strategy.parts.project.cases.${value}`) })) },
                    { key: 'later_months', type: 'number', label: word('later'), hint: word('laterHint') },
                ],
            }],
            content: (body) => ({ choices: body.choices.map((row) => ({ option_id: Number(row.option_id), case: row.case, later_months: Number(row.later_months ?? 0) })) }),
        }),
        collaboration: (one, held = {}) => record('collaboration', one, {
            held: one ? { ...one.content } : { sides: (held.company_ids ?? []).map((id) => ({ company_id: id })), dealings: [], ...held },
            fields: [
                { key: 'about', type: 'choice', label: word('about'), required: true, options: choices(ABOUT, 'about') },
                { key: 'purpose', type: 'long', label: word('purpose'), required: true },
                {
                    key: 'sides', type: 'rows', label: word('sides'), hint: word('sidesHint'), add: word('addSide'), required: true,
                    of: [
                        { key: 'company_id', type: 'choice', label: word('company'), required: true, options: ownCompanies(one) },
                        { key: 'gives', type: 'text', label: word('gives') }, { key: 'gets', type: 'text', label: word('gets') },
                    ],
                },
                {
                    key: 'dealings', type: 'rows', label: word('dealings'), hint: word('dealingsHint'), add: word('addDealing'),
                    of: [
                        { key: 'from', type: 'choice', label: word('from'), required: true, options: ownCompanies(one) },
                        { key: 'to', type: 'choice', label: word('to'), required: true, options: ownCompanies(one) },
                        { key: 'what', type: 'text', label: word('what'), required: true },
                        { key: 'amount', type: 'number', label: word('amount') },
                        { key: 'currency', type: 'text', label: word('currency'), required: true, when: ({ amount }) => Boolean(amount) },
                        { key: 'every', type: 'choice', label: word('every'), required: true, when: ({ amount }) => Boolean(amount), options: choices(EVERY, 'every') },
                        { key: 'basis', type: 'choice', label: word('basis'), required: true, when: ({ amount }) => Boolean(amount), options: BASES.map((value) => ({ value, label: t(`strategy.parts.project.bases.${value}`) })) },
                    ],
                },
                { key: 'risks', type: 'long', label: word('risks') },
                { key: 'starts_on', type: 'date', label: word('startsOn') }, { key: 'ends_on', type: 'date', label: word('endsOn') }, { key: 'review_on', type: 'date', label: word('reviewOn') },
            ],
            content: (body) => ({
                ...Object.fromEntries(['about', 'purpose', 'risks', 'starts_on', 'ends_on', 'review_on'].map((name) => [name, body[name] ?? null])),
                sides: body.sides.map((row) => ({ company_id: Number(row.company_id), gives: row.gives ?? null, gets: row.gets ?? null })),
                dealings: (body.dealings ?? []).map((row) => ({ ...row, from: Number(row.from), to: Number(row.to), ...(row.currency ? { currency: row.currency.toUpperCase() } : {}) })),
            }),
        }),
    };

    return {
        dialog,
        order,
        /** @param {string} kind @param {object} [held] what is known already @param {(answer: object) => void} [after] */
        begin: (kind, held, after = done) => dialog.ask(async () => ({ ...await makers[kind](null, held), after }), kind),
        change: (one) => dialog.ask(() => makers[one.kind](one), 'change'),
        tie: (held = {}) => dialog.ask(async () => {
            const all = await options();

            return {
                title: word('tieTitle'), body: word('tieBody'), action: word('tieAct'), said: word('saved'), held,
                fields: [
                    { key: 'option_id', type: 'choice', wide: true, label: word('first'), required: true, options: all },
                    { key: 'kind', type: 'choice', wide: true, label: word('tie'), required: true, options: choices(TIES, 'ties') },
                    { key: 'other_option_id', type: 'choice', wide: true, label: word('second'), required: true, options: all },
                    { key: 'because', type: 'text', wide: true, label: word('tieWhy'), required: true },
                ],
                send: (body) => center.post('/capital/ties', { ...body, option_id: Number(body.option_id), other_option_id: Number(body.other_option_id), language: locale.value }),
            };
        }, 'tie'),
        /** @param {object} tie @param {string[]} [names] what the two are called, as the row says it */
        untie: (tie, names = null) => dialog.ask({
            title: word('untieTitle'), about: names, action: word('untie'), said: word('untied'), danger: true,
            fields: [{ key: 'because', type: 'text', wide: true, label: word('tieWhy'), required: true }],
            send: (body) => center.delete(`/capital/ties/${tie.id}`, body),
        }),
    };
}
