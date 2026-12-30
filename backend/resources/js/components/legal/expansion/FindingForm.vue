<script setup>
/*
 * Writing down what was found out about one place on one subject, or correcting what is on file.
 *
 * The day it was read and where are asked for every time: an answer without them looks current for
 * ever and cannot be checked by anybody else.
 */
import { computed, ref, watch } from 'vue';
import ActForm from '../ActForm.vue';
import { expansion as api } from '../../../api/endpoints.js';
import { useChoices } from '../../../composables/useChoices.js';
import { useResource } from '../../../composables/useResource.js';
import { inLanguage, SEVERITY_TONES, today } from '../../../lib/legalRisk.js';
import { textOnFile } from '../../../lib/legalExpansion.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    open: { type: Boolean, default: false },
    /** The covered places of the study, and its currency to start from. */
    places: { type: Array, required: true },
    currency: { type: String, required: true },
    /** `{ cell, place }` when an answer on file is being corrected. */
    correcting: { type: Object, default: null },
    /** The place something new is about, where the form is opened from it. */
    place: { type: Number, default: null },
    /** The subject nobody has looked up yet, where the form is opened from its gap. */
    subject: { type: String, default: null },
    /** The study it was opened from, by name. */
    study: { type: String, default: null },
    /** Whether this reader sees the amounts already on file. Without them a cost is not theirs to rewrite. */
    seesCosts: { type: Boolean, default: false },
});
const emit = defineEmits(['close', 'done']);

const { t, locale } = useI18n();
const catalogue = useResource((signal) => api.subjects(signal));
const choices = useResource((signal) => api.choices(signal));
const shared = useChoices();

watch(() => props.open, (open) => { if (open) [catalogue, choices].forEach((resource) => resource.load()); }, { immediate: true });

const words = (row, key = '') => inLanguage(locale.value, row[key || 'en'], row[key ? `${key}_ar` : 'ar']);
const subjects = computed(() => Object.entries(catalogue.data.value?.data ?? {})
    .filter(([key, { group, shape }]) => group !== 'tax' && (shape !== 'money' || props.seesCosts) && key)
    .map(([value, spec]) => ({ value, label: words(spec) })));
const shapeOf = (subject) => catalogue.data.value?.data?.[subject]?.shape ?? null;
const currencies = computed(() => (choices.data.value?.data?.currencies ?? []).map((code) => ({ value: code, label: code })));
const inWords = (one) => ({ value: one.value, label: words(one, 'label') });
const countries = computed(() => (choices.data.value?.data?.countries ?? []).map(inWords));
const activities = computed(() => (choices.data.value?.data?.activities ?? []).map(inWords));

const OUTCOMES = {
    foreign_ownership: ['permitted', 'capped', 'not_permitted', 'unknown'],
    permitted_activities: ['permitted', 'capped', 'not_permitted', 'unknown'],
    residence: ['permitted', 'capped', 'not_permitted', 'unknown'],
    audit_requirements: ['not_permitted', 'permitted', 'unknown'],
};
const TRADE = ['import_export', 'domestic_and_international_sales'];

const isCost = ({ subject }) => shapeOf(subject) === 'money';
/** The way out is written step by step, whether or not anybody knows what a step costs. */
const isExit = ({ subject }) => subject === 'dissolution';
const isAudit = ({ subject, outcome }) => subject === 'audit_requirements' && outcome === 'permitted';
const costAs = (...ways) => ways.map((value) => ({ value, label: t(`legal.expansion.form.costAs.${value}`) }));
const outcomesOf = (subject) => (OUTCOMES[subject] ?? []).map((value) => ({ value, label: t(`legal.expansion.finding.${subject}.${value}`) }));

/** What has been filled in so far: the penalty rules a risk may name are those of the place chosen. */
const typed = ref({});
const penaltyRules = computed(() => {
    const id = props.correcting?.place.id ?? typed.value.place;

    return (props.places.find((place) => String(place.id) === String(id))?.penalty_rules ?? [])
        .map((rule) => ({ value: rule.rule_id, label: words(rule, 'title') }));
});
/** The forms the rules of that place describe, by the name each has there. The code is kept, because a simulation compares it. */
const forms = computed(() => {
    const id = props.correcting?.place.id ?? typed.value.place;

    return (props.places.find((place) => String(place.id) === String(id))?.forms_of_company ?? []).map((form) => ({ value: form.code, label: words(form, 'name') }));
});
const matters = computed(() => (props.places[0]?.topics ?? []).filter(({ topic }) => topic !== 'penalties').map((one) => ({ value: one.topic, label: words(one, 'label') })));
const severities = computed(() => Object.keys(SEVERITY_TONES).filter((key) => key !== 'none').map((value) => ({ value, label: t(`legal.risk.severity.${value}`) })));

/** The text the answer on file names. It stays with it, accepted or not, until somebody chooses another. */
const named = computed(() => {
    const text = props.correcting?.cell.source;

    return text ? [{ value: text.source_version_id, label: textOnFile(text, locale.value).name }] : [];
});

const held = computed(() => {
    if (!props.correcting) return props.place === null ? {} : { place: props.place, ...(props.subject ? { subject: props.subject } : {}) };
    const { cell, place } = props.correcting;
    const conditions = cell.applicability ?? {};
    const cost = cell.figure?.meta ?? {};
    // As they were quoted, the ones no rate converts included.
    const parts = [...(cell.breakdown?.items ?? []), ...(cell.breakdown?.unpriceable ?? [])].map((part) => ({
        label: part.label, label_ar: part.label_ar, as_of: part.as_of,
        amount: plain(part.native_amount ?? part.amount), amount_currency: part.native_currency ?? part.currency,
    }));
    const steps = (cell.steps ?? []).map((step) => ({
        label: step.label, label_ar: step.label_ar, as_of: step.as_of, days: step.days ?? '',
        amount: plain(step.cost.value), amount_currency: step.cost.currency ?? '',
    }));
    const inParts = cell.dimension === 'dissolution' ? '' : 'parts';
    const added = parts.length > 0 || steps.some(({ amount }) => amount !== '');

    return {
        place: place.id, subject: cell.dimension, statement: cell.statement, statement_ar: cell.statement_ar, outcome: cell.outcome,
        cap_percent: cell.cap_percent === null ? '' : String(Number(cell.cap_percent)),
        written: added ? inParts : (cost.native_low ? 'range' : (cost.native_amount ? 'one' : '')),
        amount: plain(cost.native_amount), amount_low: plain(cost.native_low), amount_high: plain(cost.native_high), currency: cost.native_currency ?? '',
        items: steps.length > 0 ? steps : parts, activities: conditions.activities ?? [], zone: conditions.zone, entity_form: conditions.entity_form,
        days_low: cell.takes?.low ?? cell.takes?.value ?? '', days_high: cell.takes?.high ?? cell.takes?.value ?? '',
        risks: (cell.risks ?? []).map((one) => ({
            category: one.category, severity: one.severity, statement: one.statement, statement_ar: one.statement_ar,
            source_locator: one.source_locator, legal_rule_id: one.penalty?.rule_id ?? '',
        })),
        turnover_threshold: conditions.turnover_threshold ?? '', headcount_threshold: conditions.headcount_threshold ?? '',
        requirements: conditions.requirements ?? [], source_locator: cell.source_locator, provenance: cell.provenance,
        checked: !cell.needs_expert_verification, legal_source_version_id: named.value[0]?.value ?? '',
        assumptions: (cell.assumptions ?? []).map(({ en, ar }) => ({ said: en, said_ar: ar })),
    };
});
/** An amount as it was typed: the column it is kept in pads it with noughts. */
const plain = (amount) => (amount ? String(amount).replace(/(\.\d*?)0+$/, '$1').replace(/\.$/, '') : '');

const fields = computed(() => [
    { key: 'place', type: 'choice', label: t('legal.expansion.form.place'), options: props.places.map((place) => ({ value: place.id, label: words(place, 'name') })), required: true, when: () => !props.correcting },
    { key: 'subject', type: 'choice', label: t('legal.expansion.subject'), hint: t('legal.expansion.form.taxesNote'), options: subjects.value, required: true, when: () => !props.correcting },
    ...Object.keys(OUTCOMES).map((subject) => ({ key: `outcome_${subject}`, type: 'choice', label: t(`legal.expansion.finding.${subject}.asks`), options: outcomesOf(subject), required: true, wide: true, when: (values) => values.subject === subject })),
    { key: 'cap_percent', type: 'percent', label: t('legal.expansion.form.limit'), required: true, when: (values) => values[`outcome_${values.subject}`] === 'capped' },
    { key: 'statement', type: 'bothLong', label: t('legal.expansion.form.found'), required: true },
    { key: 'activities', type: 'words', label: t('legal.expansion.form.lookedUpFor'), hint: t('legal.expansion.form.lookedUpForHint'), options: activities.value, required: true, when: ({ subject }) => subject === 'permitted_activities' },
    { key: 'days_low', type: 'number', label: t('legal.expansion.form.takesFrom'), hint: t('legal.expansion.form.takesHint'), when: isExit },
    { key: 'days_high', type: 'number', label: t('legal.expansion.form.takesTo'), when: isExit },
    { key: 'written', type: 'choice', label: t('legal.expansion.form.cost'), options: costAs('one', 'range', 'parts'), placeholder: t('legal.expansion.form.costAs.none'), when: (values) => isCost(values) && !isExit(values) },
    { key: 'written', type: 'choice', label: t('legal.expansion.form.wholeCost'), hint: t('legal.expansion.form.wholeCostHint'), options: costAs('one', 'range'), placeholder: t('legal.expansion.form.costAs.fromSteps'), wide: true, when: isExit },
    { key: 'amount', type: 'number', label: t('legal.expansion.form.amount'), required: true, when: (values) => isCost(values) && values.written === 'one' },
    { key: 'amount_low', type: 'number', label: t('legal.expansion.form.from'), required: true, when: (values) => isCost(values) && values.written === 'range' },
    { key: 'amount_high', type: 'number', label: t('legal.expansion.form.to'), required: true, when: (values) => isCost(values) && values.written === 'range' },
    { key: 'turnover_threshold', type: 'number', label: t('legal.expansion.form.fromTurnover'), when: (values) => isAudit({ ...values, outcome: values.outcome_audit_requirements }) },
    { key: 'currency', type: 'choice', label: t('legal.frame.currency'), options: currencies.value, start: props.currency, required: true, when: (values) => (isCost(values) && ['one', 'range'].includes(values.written)) || isAudit({ ...values, outcome: values.outcome_audit_requirements }) },
    { key: 'headcount_threshold', type: 'number', label: t('legal.expansion.form.fromHeadcount'), when: (values) => isAudit({ ...values, outcome: values.outcome_audit_requirements }) },
    {
        key: 'items', type: 'rows', label: t('legal.expansion.form.parts'), add: t('legal.expansion.form.addPart'), when: (values) => isCost(values) && !isExit(values) && values.written === 'parts', of: [
            { key: 'label', type: 'both', label: t('legal.expansion.form.part'), required: true },
            { key: 'amount', type: 'money', currency: 'amount_currency', startCurrency: props.currency, label: t('legal.expansion.form.amount'), required: true },
            { key: 'as_of', type: 'date', label: t('legal.expansion.form.readOn'), hint: t('legal.expansion.form.partDay') },
        ],
    },
    {
        key: 'items', type: 'rows', label: t('legal.expansion.steps'), hint: t('legal.expansion.form.stepsHint'), add: t('legal.expansion.form.addStep'), when: isExit, of: [
            { key: 'label', type: 'both', label: t('legal.expansion.form.step'), required: true },
            { key: 'days', type: 'number', label: t('legal.expansion.form.stepDays') },
            { key: 'amount', type: 'money', currency: 'amount_currency', startCurrency: props.currency, label: t('legal.expansion.form.stepCost') },
            { key: 'as_of', type: 'date', label: t('legal.expansion.form.readOn'), hint: t('legal.expansion.form.partDay') },
        ],
    },
    {
        key: 'risks', type: 'rows', label: t('legal.expansion.form.risks'), hint: t('legal.expansion.form.risksHint'), add: t('legal.expansion.form.addRisk'), when: ({ subject }) => subject === 'risks', of: [
            { key: 'category', type: 'choice', label: t('legal.expansion.form.riskAbout'), options: matters.value, required: true },
            { key: 'severity', type: 'choice', label: t('legal.expansion.form.riskSeverity'), options: severities.value, required: true },
            { key: 'statement', type: 'both', label: t('legal.expansion.form.risk'), required: true },
            { key: 'source_locator', type: 'text', label: t('legal.expansion.form.where'), hint: t('legal.expansion.form.whereHint'), required: true, wide: true },
            ...(penaltyRules.value.length > 0 ? [{ key: 'legal_rule_id', type: 'choice', label: t('legal.expansion.form.riskRule'), hint: t('legal.expansion.form.riskRuleHint'), options: penaltyRules.value, placeholder: t('legal.expansion.form.noRule'), wide: true }] : []),
        ],
    },
    {
        key: 'requirements', type: 'rows', label: t('legal.expansion.form.requirements'), add: t('legal.expansion.form.addRequirement'), when: ({ subject }) => TRADE.includes(subject), of: [
            { key: 'statement', type: 'both', label: t('legal.expansion.form.requirement'), required: true },
            { key: 'markets', type: 'several', label: t('legal.expansion.form.forWhichMarkets'), hint: t('legal.expansion.form.forWhichMarketsHint'), options: countries.value },
        ],
    },
    { key: 'zone', type: 'choice', label: t('legal.expansion.form.zone'), hint: t('legal.expansion.form.zoneHint'), options: ['mainland', 'free_zone'].map((value) => ({ value, label: t(`legal.expansion.zone.${value}`) })), placeholder: t('legal.expansion.zone.either') },
    { key: 'entity_form', type: 'text', label: t('legal.expansion.form.entityForm'), ...(forms.value.length > 0 ? { options: forms.value, hint: t('legal.place.form.suggested') } : {}) },
    {
        key: 'assumptions', type: 'rows', label: t('legal.expansion.form.assumptions'), hint: t('legal.expansion.form.assumptionsHint'), add: t('legal.expansion.form.addAssumption'),
        of: [{ key: 'said', type: 'both', label: t('legal.expansion.form.assumption'), required: true }],
    },
    { key: 'source_locator', type: 'text', label: t('legal.expansion.form.where'), hint: t('legal.expansion.form.whereHint'), required: true, wide: true },
    shared.acceptedText({ label: t('legal.expansion.form.text'), options: named.value, wide: true }),
    { key: 'as_of', type: 'date', label: t('legal.expansion.form.readOn'), start: today(), required: true },
    { key: 'provenance', type: 'choice', label: t('legal.expansion.form.standing'), options: ['observed', 'asserted'].map((value) => ({ value, label: t(`legal.expansion.standing.${value}`) })), required: true },
    { key: 'checked', type: 'yes_no', label: t('legal.expansion.form.checked'), start: 'no', required: true },
]);

const intro = computed(() => (props.correcting
    ? t('legal.expansion.form.correctIntro', { subject: words(props.correcting.cell, 'label'), place: words(props.correcting.place, 'name') })
    : t('legal.expansion.form.recordIntro')));

const opened = computed(() => {
    const known = held.value;

    return known.subject ? { ...known, [`outcome_${known.subject}`]: known.outcome ?? '' } : known;
});

function send({ place, subject, written, checked, items, assumptions, ...body }) {
    const about = props.correcting ? { place: props.correcting.place.id, subject: props.correcting.cell.dimension } : { place, subject };
    const outcome = body[`outcome_${about.subject}`];

    return api.record(about.place, about.subject, {
        ...Object.fromEntries(Object.entries(body).filter(([key]) => !key.startsWith('outcome_'))),
        ...(outcome ? { outcome } : {}),
        ...(items ? { items: items.map(({ amount_currency: currency, ...part }) => ({ ...part, currency })) } : {}),
        ...(assumptions ? { assumptions: assumptions.map(({ said, said_ar: arabic }) => ({ en: said, ar: arabic })) } : {}),
        needs_expert_verification: checked !== true,
    });
}
</script>

<template>
  <ActForm
    :open="open"
    size="lg"
    :about="correcting ? [words(correcting.cell, 'label'), words(correcting.place, 'name')] : study"
    :title="correcting ? t('legal.expansion.form.correctTitle') : t('legal.expansion.record')"
    :action="t('app.save')"
    :body="intro"
    :fields="fields"
    :held="opened"
    :send="send"
    :said="t('legal.expansion.form.recorded')"
    @typed="typed = $event"
    @close="emit('close')"
    @done="emit('done')"
  />
</template>
