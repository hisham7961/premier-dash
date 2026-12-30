/*
 * The forms of the analyses: one is begun with its frame, and a point is written with what it rests on. A point
 * that is changed is a new one in the place of the old, and the old one stays in the history.
 */
import { BASES, projectFields, projectHeld, projectOf } from '../lib/strategy/project.js';
import { choicesFrom, KINDS, LEVELS } from '../lib/strategy/plans.js';
import { countryOptions } from '../lib/countries.js';
import { evidenceOption, idsOf, useEvidenceField } from './useEvidenceField.js';
import { sentenceOf } from '../lib/strategy/words.js';
import { useDialog } from './useDialog.js';
import { useI18n } from '../i18n/index.js';
import { useStrategyApi } from './useStrategyView.js';

export const LEVERS = ['selling_price', 'discount', 'sales_volume', 'purchase_cost', 'operating_expenses'];
export const USES = ['product', 'marketing', 'inventory', 'technology', 'expansion', 'partnership', 'other'];
/** What a point of each kind says beside its words. */
const SAYS = {
    bcg: ['basis', 'definition', 'stands_for', 'quote', 'year', 'growth', 'our_share', 'largest_rival_share', 'offer_key'],
    positioning: ['party_id', 'x', 'y'],
    capital: ['use', 'amount', 'currency', 'basis', 'source'],
};
const kept = (values) => Object.fromEntries(Object.entries(values).filter(([, value]) => value !== null && value !== undefined && value !== '' && !(Array.isArray(value) && value.length === 0)));

/** What a form of one kind answered, as the address takes it. */
export function pointOf(kind, body, project = null) {
    const { place, text, weight, on, source_name: name, address, evidence_ids: evidence, levers, ...rest } = body;
    const says = kept(Object.fromEntries((SAYS[kind] ?? []).map((key) => [key, rest[key]])));
    if (kind === 'scenarios') says.levers = levers;
    if (kind === 'capital' && body.lines?.length) says.project = projectOf(body, project);

    return kept({ place, text, weight, on, source_name: name, address, evidence_ids: idsOf(evidence), ...(Object.keys(says).length > 0 ? { says } : {}) });
}

export function useAnalysisForms(done) {
    const { t, locale } = useI18n();
    const center = useStrategyApi();
    const evidenceField = useEvidenceField();
    const dialog = useDialog(done);
    const word = (key, values) => t(`strategy.plans.points.form.${key}`, values);
    const named = (key, values) => t(`strategy.plans.form.${key}`, values);
    const material = async () => (await center.get('/plan-material')).data;

    const open = (plans, go, held = {}) => dialog.ask({
        title: word('openTitle'), action: word('open'), said: word('opened'), size: 'lg', after: go, held: { kind: held.kind ?? '', plan_id: held.plan ?? '', by: 'category' },
        fields: [
            // What each kind is for decides which is taken, so it stands beside the name of each.
            { key: 'kind', type: 'choice', cards: true, label: word('kind'), required: true, options: KINDS.map((value) => ({ value, label: t(`strategy.plans.kinds.${value}.name`), body: t(`strategy.plans.kinds.${value}.for`) })) },
            { key: 'name', type: 'text', wide: true, label: named('name'), required: true },
            ...(plans.length > 0 ? [{ key: 'plan_id', type: 'choice', label: word('forPlan'), options: plans.map(({ id, name }) => ({ value: id, label: name })) }] : []),
            { key: 'countries', type: 'several', label: named('countries'), hint: word('countriesHint'), when: ({ kind }) => ['swot', 'pestle', 'forces'].includes(kind), options: countryOptions(locale.value) },
            ...['across', 'up'].flatMap((axis) => ['name', 'low', 'high'].map((part) => ({ key: `${axis}_${part}`, type: 'text', label: word(`${axis}.${part}`), required: part === 'name', when: ({ kind }) => kind === 'positioning' }))),
            { key: 'growth', type: 'percent', label: word('growthLine'), hint: word('growthLineHint'), when: ({ kind }) => kind === 'bcg' },
            { key: 'share', type: 'number', label: word('shareLine'), hint: word('shareLineHint'), when: ({ kind }) => kind === 'bcg' },
            { key: 'by', type: 'choice', label: word('by'), hint: word('byHint'), required: true, when: ({ kind }) => kind === 'bcg', options: choicesFrom(['category', 'brand', 'product'], (one) => word(`bys.${one}`)) },
        ],
        send: ({ kind, name, plan_id: plan, countries, growth, share, by, ...body }) => {
            const frame = kept({
                countries, by: kind === 'bcg' ? by : null, lines: kind === 'bcg' && (growth || share) ? kept({ growth, share }) : null,
                axes: kind === 'positioning' ? ['across', 'up'].map((axis) => kept({ name: body[`${axis}_name`], low: body[`${axis}_low`], high: body[`${axis}_high`] })) : null,
            });

            return center.post('/analyses', kept({ kind, name, plan_id: plan, ...(Object.keys(frame).length > 0 ? { frame } : {}) }));
        },
    }, 'open');

    const own = {
        bcg: (all) => [
            { key: 'basis', type: 'choice', label: word('marketBasis'), hint: word('marketBasisHint'), required: true, options: choicesFrom(['published', 'proxy'], (one) => word(`marketBases.${one}`)) },
            { key: 'definition', type: 'text', wide: true, label: word('definition'), hint: word('definitionHint'), required: true },
            { key: 'stands_for', type: 'text', wide: true, label: word('standsFor'), hint: word('standsForHint'), required: true, when: ({ basis }) => basis === 'proxy' },
            { key: 'quote', type: 'text', wide: true, label: word('quote'), hint: word('quoteHint'), when: ({ basis }) => basis === 'published' },
            { key: 'year', type: 'number', label: word('year'), required: true },
            { key: 'growth', type: 'percent', label: word('growth'), required: true },
            { key: 'our_share', type: 'percent', label: word('ourShare'), required: true },
            { key: 'largest_rival_share', type: 'percent', label: word('rivalShare'), required: true },
            ...(all.offers.length > 0 ? [{ key: 'offer_key', type: 'choice', label: word('offer'), options: all.offers.map((one) => ({ value: one.key, label: one.value?.name ?? one.key })) }] : []),
        ],
        positioning: (all) => [
            ...(all.parties.length > 0 ? [{ key: 'party_id', type: 'choice', label: word('party'), when: ({ place }) => place === 'party', options: all.parties.map(({ id, name }) => ({ value: id, label: name })) }] : []),
            { key: 'x', type: 'number', label: word('x'), hint: word('scale') },
            { key: 'y', type: 'number', label: word('y'), hint: word('scale') },
        ],
        scenarios: () => [{
            key: 'levers', type: 'rows', label: word('levers'), add: word('addLever'), required: true,
            of: [
                { key: 'lever', type: 'choice', label: word('lever'), required: true, options: choicesFrom(LEVERS, (one) => t(`strategy.plans.levers.${one}`)) },
                { key: 'percent', type: 'percent', label: word('percent'), required: true },
            ],
        }],
        capital: () => [
            { key: 'use', type: 'choice', label: word('use'), required: true, options: choicesFrom(USES, (one) => t(`strategy.plans.uses.${one}`)) },
            { key: 'amount', type: 'money', currency: 'currency', label: word('amount'), hint: word('amountHint') },
            { key: 'basis', type: 'choice', label: named('basis'), required: true, when: ({ amount }) => Boolean(amount), options: choicesFrom(BASES, (one) => t(`strategy.parts.project.bases.${one}`)) },
            { key: 'source', type: 'text', label: named('source'), when: ({ amount }) => Boolean(amount) },
            // The calculation has a form of its own on the work of a plan. Here it is asked for only where somebody wants it.
            { key: 'has_project', type: 'yes_no', label: word('hasProject'), hint: word('hasProjectHint'), when: ({ amount }) => Boolean(amount) },
            ...projectFields({ t }).filter(({ key }) => key !== 'currency').map((field) => ({ ...field, when: ({ amount, has_project: has }) => Boolean(amount) && has === 'yes' })),
        ],
    };

    /** @param {object} analysis the whole of it @param {object|null} one the point that is replaced */
    const point = (analysis, one = null, place = null) => dialog.ask(async () => {
        const kind = analysis.kind.value;
        const all = await material();
        const known = one ? (await center.get(`/analyses/${analysis.id}/items/${one.id}/evidence`)).data.rows : [];
        const places = analysis.drawn?.places ?? (kind === 'positioning' ? ['us', 'party'].map((key) => ({ key, name: null })) : []);

        return {
            title: word(one ? 'changeTitle' : 'addTitle', { name: analysis.name }), body: one ? word('changeNote') : null, action: word(one ? 'change' : 'add'), size: 'lg',
            held: { ...projectHeld(one?.says?.project), ...(one?.says ?? {}), has_project: one?.says?.project ? true : null, place: one?.place.value ?? place ?? '', text: one?.text, weight: one?.weight, on: one?.on, evidence_ids: known.map(({ id }) => ({ id })) },
            fields: [
                ...(places.length > 0 ? [{ key: 'place', type: 'choice', label: word('place'), required: true, options: places.map(({ key, name }) => ({ value: key, label: name ? sentenceOf(name, locale.value) : word(`places.${key}`) })) }] : []),
                { key: 'text', type: ['swot', 'pestle', 'forces'].includes(kind) ? 'long' : 'text', wide: true, label: word(`texts.${kind}`), required: true },
                ...(own[kind]?.(all) ?? []),
                ...(['swot', 'pestle', 'forces'].includes(kind) ? [{ key: 'weight', type: 'choice', label: word('weight'), options: choicesFrom(LEVELS, (it) => t(`strategy.parts.severity.${it}`)) }] : []),
                { key: 'on', type: 'date', label: word('on'), hint: word('onHint') },
                // What it rests on waits behind one line, but for a share of a market, which is not taken without it.
                ...[evidenceField(known.map((it) => evidenceOption(it, locale.value))),
                { key: 'source_name', type: 'text', label: word('sourceName'), hint: word('sourceNameHint') },
                { key: 'address', type: 'text', label: word('address'), hint: word('addressHint') }].map((field) => ({ ...field, rest: kind !== 'bcg' })),
            ],
            send: (body) => center.post(`/analyses/${analysis.id}/items`, {
                language: one?.language ?? locale.value, ...(one ? { instead_of: one.id } : {}), ...pointOf(kind, body, one?.says?.project),
                // A place nobody chooses is the only one the kind has.
                ...(places.length > 0 ? {} : { place: one?.place.value ?? { bcg: 'offer', scenarios: 'case', capital: 'option' }[kind] }),
            }),
        };
    }, one ? 'change' : 'point');

    return { dialog, open, point };
}
