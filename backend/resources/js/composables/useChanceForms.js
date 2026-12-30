/*
 * The forms about an opportunity: writing one down, what somebody judges of it, what it rests on, a task, a
 * figure that was counted, a look back. What they offer comes from `GET opportunities/choices`, asked for once.
 */
import { computed } from 'vue';
import { countryOptions } from '../lib/countries.js';
import { evidenceOption, idsOf, useEvidenceField } from './useEvidenceField.js';
import { inLocale } from '../lib/bilingual.js';
import { optionsOf } from '../lib/strategy/chances.js';
import { useI18n } from '../i18n/index.js';
import { useStrategyApi, useStrategyResource } from './useStrategyView.js';

const LEVELS = ['demand', 'competition', 'effort'];
const SUMS = ['value', 'cost', 'financing'];
const LISTS = ['risks', 'constraints', 'alternatives'];
/** A judgement on one of these says what stands behind it. */
const RESTS_ON_SOMETHING = ['verified', 'quoted', 'observed'];

/** @param {() => boolean} may whether this reader may write, and so may ask what there is to choose from */
export function useChanceChoices(may) {
    const { locale } = useI18n();
    const resource = useStrategyResource((ask) => ask('/opportunities/choices'), { ready: may });
    const all = computed(() => resource.data.value?.data ?? {});

    return {
        options: (list) => optionsOf(all.value[list], locale.value),
        people: computed(() => (all.value.people ?? []).map(({ id, name }) => ({ value: id, label: name }))),
        offers: computed(() => (all.value.offers ?? []).map((one) => ({ value: one.key, label: inLocale(one, 'name', locale.value) }))),
    };
}

/** Evidence that is kept for the company already, found by its words. */
export function useKeptEvidence() {
    const { locale } = useI18n();
    const center = useStrategyApi();
    const field = useEvidenceField();
    const search = async (words) => (await center.get('/opportunities/evidence', { words })).data.map((one) => evidenceOption(one, locale.value));

    /** @param {object[]} rows the evidence that is on record for it, so that what is chosen already has its words */
    return (rows = [], more = {}) => {
        const one = field(rows.map((row) => evidenceOption(row, locale.value)));

        return { ...one, ...more, of: one.of.map((its) => ({ ...its, search })) };
    };
}

export function useChanceForms(choices) {
    const { t, locale } = useI18n();
    const center = useStrategyApi();
    const evidenceField = useKeptEvidence();
    const word = (key, values) => t(`strategy.chances.form.${key}`, values);
    const at = (one, rest = '') => `/opportunities/${one.id}${rest}`;
    const person = (more = {}) => ({ key: 'person_id', type: 'choice', label: word('person'), options: choices.people.value, ...more });

    /** Written down by a person: what it is and why somebody thinks of it. */
    const begin = () => ({
        title: word('begin'), body: word('beginNote'), size: 'lg', action: word('begin'), said: word('begun'),
        fields: [
            { key: 'title', type: 'both', label: word('title'), required: 'either' },
            { key: 'type', type: 'choice', label: word('type'), required: true, options: choices.options('types') },
            { key: 'scope', type: 'choice', label: word('scope'), required: true, options: choices.options('scopes') },
            { key: 'because', type: 'long', label: word('because'), hint: word('becauseHint'), required: true },
            { key: 'country', type: 'choice', label: word('country'), hint: word('countryHint'), options: countryOptions(locale.value) },
            person({ key: 'owner_id', label: word('owner') }),
            ...(choices.offers.value.length > 0 ? [{ key: 'offer_keys', type: 'several', label: word('offers'), options: choices.offers.value }] : []),
        ],
        send: (body) => center.post('/opportunities', body),
    });

    /** Who sees to it, what comes next and when somebody looks again. */
    const plan = (one) => ({
        title: word('plan'), action: t('app.save'),
        held: { owner_id: one.owner?.id, next_step: one.next_step, next_step_on: one.next_step_on, next_review_on: one.next_review_on },
        fields: [
            person({ key: 'owner_id', label: word('owner'), options: withWhoeverHoldsIt(choices.people.value, one.owner) }),
            { key: 'next_step', type: 'long', label: word('nextStep') },
            { key: 'next_step_on', type: 'date', label: word('nextStepOn') },
            { key: 'next_review_on', type: 'date', label: word('nextReviewOn') },
        ],
        send: (body) => center.patch(at(one), { ...body, revision: one.revision }),
    });

    const byKind = (field) => {
        if (LEVELS.includes(field)) return [{ key: 'level', type: 'choice', label: word('level'), required: true, options: choices.options('levels') }];
        if (field === 'capability') return [{ key: 'level', type: 'choice', label: word('level'), required: true, options: choices.options('abilities') }];
        if (SUMS.includes(field)) {
            return [
                { key: 'low', type: 'money', currency: 'currency', label: word(`low.${field}`), required: true },
                { key: 'high', type: 'number', label: word('high'), hint: word('highHint') },
                { key: 'over_months', type: 'number', label: word('overMonths') },
            ];
        }
        if (field === 'timing') return [{ key: 'from', type: 'date', label: word('from') }, { key: 'until', type: 'date', label: word('until'), hint: word('untilHint') }];
        if (!LISTS.includes(field)) return [];

        return [{
            key: 'items', type: 'rows', label: word(`items.${field}`), add: word('addItem'), required: true,
            of: [
                { key: 'what', type: 'text', label: word('what'), required: true, wide: true },
                ...(field === 'risks'
                    ? [{ key: 'level', type: 'choice', label: word('riskLevel'), required: true, options: choices.options('levels').filter(({ value }) => value !== 'none') }, { key: 'answer', type: 'text', label: word('answer') }]
                    : [{ key: 'because', type: 'text', label: word('itsReason') }]),
            ],
        }];
    };

    /** What somebody judges of one side, or why nobody can know it. Neither is a guess that looks like the other. */
    const say = (one, its, name) => {
        const isKnown = ({ state }) => state === 'known';

        return {
            title: name, body: word(SUMS.includes(its.field) ? 'sayMoney' : 'sayNote'), size: 'lg', action: t('app.save'),
            held: {
                state: its.state === 'unknown' ? 'unknown' : 'known', text: its.text, basis: its.basis?.value, level: its.level?.value, low: its.low, high: its.high, currency: its.currency, over_months: its.over_months,
                from: its.from, until: its.until, items: its.items, evidence_ids: (its.evidence_ids ?? []).map((id) => ({ id })),
            },
            fields: [
                { key: 'state', type: 'choice', label: word('state'), required: true, options: ['known', 'unknown'].map((value) => ({ value, label: t(`strategy.chances.form.states.${value}`) })) },
                ...byKind(its.field).map((field) => ({ ...field, when: isKnown })),
                { key: 'text', type: 'long', label: word(its.field === 'fit' ? 'whyItFits' : 'words'), hint: word('wordsHint'), required: its.field === 'fit', when: isKnown },
                { key: 'text', type: 'long', label: word('whyUnknown'), required: true, when: (values) => !isKnown(values) },
                { key: 'basis', type: 'choice', label: word('basis'), required: true, options: choices.options('basis'), when: isKnown },
                evidenceField(one.evidence.rows, { hint: word('evidenceHint'), when: (values) => isKnown(values) && RESTS_ON_SOMETHING.includes(values.basis) }),
            ],
            send: ({ evidence_ids: ids, ...body }) => center.put(at(one, `/says/${its.field}`), { ...body, ...(ids ? { evidence_ids: idsOf(ids) } : {}), revision: one.revision }),
        };
    };

    const evidence = (one) => ({
        title: word('evidence'), body: word('evidenceNote'), action: word('evidence'),
        fields: [
            { key: 'text', type: 'long', label: word('evidenceText'), required: true },
            { key: 'role', type: 'choice', label: word('role'), required: true, start: 'supports', options: ['supports', 'contradicts', 'context'].map((value) => ({ value, label: t(`strategy.parts.evidence.roles.${value}`) })) },
        ],
        send: (body) => center.post(at(one, '/evidence'), body),
    });

    const task = (one) => ({
        title: word('task'), body: word('taskNote'), action: word('task'), said: word('taskGiven'),
        fields: [
            { key: 'title', type: 'text', label: word('taskTitle'), required: true, wide: true },
            { key: 'detail', type: 'long', label: word('taskDetail') },
            person({ key: 'for' }), { key: 'on', type: 'date', label: word('taskOn') },
        ],
        send: (body) => center.post(at(one, '/tasks'), body),
    });

    /** The same thing found twice: the other one goes on, this one points to it. */
    const join = (one) => ({
        title: word('join'), about: inLocale(one, 'title', locale.value), body: word('joinNote'), action: word('joinDo'), said: word('joined'),
        fields: [
            {
                key: 'into', type: 'pick', label: word('into'), required: true, wide: true,
                search: async (words) => (await center.get('/opportunities', { words, stage: 'open' })).data.filter(({ id }) => id !== one.id).map((other) => ({ value: other.id, label: inLocale(other, 'title', locale.value) })),
            },
            { key: 'because', type: 'long', label: word('reason'), required: true },
        ],
        send: (body) => center.post(at(one, '/join'), { ...body, into: Number(body.into), revision: one.revision }),
    });

    /** A figure no book holds, counted by a person on a day that was agreed. */
    const counted = (one, measure) => ({
        title: measure.name, body: word('countedNote'), action: t('app.save'),
        fields: [
            { key: 'on', type: 'choice', label: word('countedOn'), required: true, options: measure.days },
            { key: 'value', type: 'number', label: word('countedValue'), required: true },
            { key: 'how', type: 'long', label: word('countedHow'), required: true },
        ],
        send: (body) => center.post(at(one, '/readings'), { ...body, measure: measure.key }),
    });

    /** Looking back begins with how it came out, then why, then what was learned; what is done now follows from them. */
    const review = (one, isTheEnd) => ({
        title: word(isTheEnd ? 'outcome' : 'progress'), about: inLocale(one, 'title', locale.value), body: word(isTheEnd ? 'outcomeNote' : 'progressNote'), size: 'lg', action: t('app.save'),
        fields: [
            ...(isTheEnd ? [{ key: 'outcome', type: 'choice', cards: true, label: word('cameOut'), required: true, options: choices.options('outcomes') }] : []),
            { key: 'reasons', type: 'rows', label: word('reasons'), hint: word('reasonsHint'), add: word('addReason'), required: true, of: [{ key: 'text', type: 'text', label: word('reason'), required: true, wide: true }] },
            ...(isTheEnd ? [{ key: 'lesson', type: 'long', label: word('lesson'), hint: word('lessonHint'), required: true }] : []),
            { key: 'chosen', type: 'choice', label: word('chosen'), required: true, options: choices.options('ways') },
            ...(isTheEnd ? [] : [{ key: 'next_review_on', type: 'date', label: word('nextReviewOn'), required: true }]),
            evidenceField(one.evidence.rows, { hint: word('reviewEvidence') }),
        ],
        send: ({ reasons, evidence_ids: ids, ...body }) => center.post(at(one, '/reviews'), { ...body, reasons: reasons.map(({ text }) => text), ...(ids ? { evidence_ids: idsOf(ids) } : {}), kind: isTheEnd ? 'outcome' : 'progress', revision: one.revision }),
    });

    return { begin, plan, say, evidence, task, join, counted, review };
}

/** Whoever has it now stays among the choices, also after they left the company. */
const withWhoeverHoldsIt = (people, holds) => (!holds || people.some(({ value }) => value === holds.id) ? people : [...people, { value: holds.id, label: holds.name }]);
