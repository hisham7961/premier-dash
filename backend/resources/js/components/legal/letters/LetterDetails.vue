<script setup>
/* What is recorded about a letter besides its words, and changing it. */
import { computed, ref } from 'vue';
import OpenableName from '../../OpenableName.vue';
import ActForm from '../ActForm.vue';
import FactList from '../FactList.vue';
import Paper from '../Paper.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { changedFields } from '../../../lib/documentUpload.js';
import { formatDate } from '../../../lib/format.js';
import { formatDecimal, moneyDecimals } from '../../../lib/money.js';
import { inLanguage, nameOf, placeOf } from '../../../lib/legalWords.js';
import { legal as api } from '../../../api/endpoints.js';
import { mayChange } from '../../../lib/letterSteps.js';
import { saidIn } from '../../../lib/bilingual.js';
import { useLegalVocabulary } from '../../../stores/legalVocabulary.js';
import { useLetterActs } from './useLetterActs.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    letter: { type: Object, required: true },
    /** It stands beside what leads, where nothing waits: the corner the lead gives away is its own. */
    grips: { type: Object, default: undefined },
});
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();
const words = useLegalVocabulary();
const { here, answered, mayFile } = useLetterActs(props, emit);
/** A piece calls the place of its acts by another name than a paper does. */
const acts = computed(() => (props.grips ? 'acts' : 'actions'));

const incoming = computed(() => props.letter.direction === 'incoming');
const day = (value) => (value ? formatDate(value, locale.value) : null);

const amount = computed(() => {
    if (props.letter.stated_amount_withheld) return saidIn(props.letter.stated_amount_withheld_because, locale.value) ?? t('legal.letter.amountWithheld');
    const stated = props.letter.stated_amount;

    return stated ? `${formatDecimal(stated.amount, { decimals: moneyDecimals(stated.decimals), locale: locale.value })} ${stated.currency}` : null;
});

const facts = computed(() => {
    const letter = props.letter;

    return [
        { key: 'direction', label: t('legal.letter.direction.label'), value: t(`legal.letter.direction.${letter.direction}`) },
        { key: 'number', label: t('legal.letter.form.number'), value: letter.masked && letter.authority_reference ? t('legal.document.file.withheld') : letter.authority_reference },
        { key: 'country', label: t('legal.document.field.country'), value: nameOf(letter.jurisdiction, locale.value) },
        // Only a letter that came to us has a day it came, an amount it asks for and a grade. On one
        // of ours "not recorded" would read as something still to be filled in.
        ...(incoming.value ? [
            { key: 'issued', label: t('legal.letter.form.issued'), value: day(letter.issued_on) },
            { key: 'received', label: t('legal.letter.form.received'), value: day(letter.received_on) },
            { key: 'amount', label: t('legal.letter.amount'), value: amount.value, sentence: props.letter.stated_amount_withheld === true, note: readAt.value },
            {
                key: 'severity', label: t('legal.letter.severity'),
                value: letter.severity ? words.label('letters', 'severity_labels', letter.severity) : null,
                note: letter.severity ? inLanguage(locale.value, letter.severity_reason, letter.severity_reason_ar) : null,
            },
        ] : []),
    ];
});

/** Where the letter gives the recorded amount, once somebody took it over from there. */
const readAt = computed(() => {
    const stated = props.letter.stated_amount;
    const row = stated && (props.letter.paper?.amounts ?? []).find(({ state, value }) => state === 'confirmed' && value?.amount === stated.amount && value.currency === stated.currency);

    return row ? placeOf(row, t) : null;
});

/* ── Changing it ──────────────────────────────────────────────────────────────────────── */

const editing = ref(false);
const fields = computed(() => [
    { key: 'subject', type: 'both', label: t('legal.letter.form.subject'), required: 'either' },
    { key: 'classification', type: 'choice', label: t('legal.letter.kind'), required: true, options: words.options('letters', 'classifications', 'classification_labels') },
    { key: 'authority_id', type: 'choice', label: t('legal.letter.form.authority'), placeholder: t('legal.document.noAuthority'), options: (words.read('authorities') ?? []).map((row) => ({ value: row.id, label: nameOf(row, locale.value) })) },
    { key: 'authority_reference', type: 'text', label: t('legal.letter.form.number') },
    ...(incoming.value ? [
        { key: 'issued_on', type: 'date', label: t('legal.letter.form.issued') },
        { key: 'received_on', type: 'date', label: t('legal.letter.form.received') },
        // A reader the amount is withheld from is not asked for it: an empty box would clear it.
        ...(props.letter.stated_amount_withheld ? [] : [{ key: 'stated_amount', type: 'money', currency: 'stated_currency', label: t('legal.letter.form.amount') }]),
    ] : []),
]);
const held = computed(() => ({
    ...Object.fromEntries(['subject', 'subject_ar', 'classification', 'authority_id', 'authority_reference', 'issued_on', 'received_on'].map((key) => [key, props.letter[key] ?? ''])),
    stated_amount: props.letter.stated_amount?.amount ?? '',
    stated_currency: props.letter.stated_amount?.currency ?? '',
}));

function open() {
    words.ensure('authorities');
    editing.value = true;
}
/** Only what was changed is sent, and a box that was emptied says there is none. */
function save(body) {
    const asked = fields.value.flatMap((field) => [field.key, ...(field.type === 'both' ? [`${field.key}_ar`] : []), ...(field.currency ? [field.currency] : [])]);
    const after = Object.fromEntries(asked.map((key) => [key, body[key] ?? '']));
    const changes = changedFields(Object.fromEntries(asked.map((key) => [key, held.value[key]])), after);
    const authority = (words.read('authorities') ?? []).find((row) => row.id === Number(changes.authority_id));

    return api.editLetter(...here(), { ...changes, ...(authority ? { jurisdiction_id: authority.jurisdiction_id } : {}) });
}
</script>

<template>
  <component :is="grips ? Tile : Paper" :title="t('legal.letter.about')" v-bind="grips ? { wide: 12, grips } : {}">
    <template #[acts]>
      <UiButton v-if="mayFile && !letter.masked && mayChange(letter)" size="sm" variant="ghost" @click="open">{{ t('app.edit') }}</UiButton>
    </template>
    <FactList :facts="facts" />
    <p v-if="letter.about" class="case">
      {{ t(`legal.letter.case.${letter.about.kind}`) }}
      <OpenableName :to="letter.about.link" class="num">{{ letter.about.reference }}</OpenableName>
    </p>
  </component>

  <ActForm :open="editing" :title="t('legal.letter.form.edit')" :action="t('app.save')" :fields="fields" :held="held" :send="save" @close="editing = false" @done="answered" />
</template>

<style scoped>
.case { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.case a { font-weight: var(--weight-word); color: var(--brand-ink); text-decoration-line: underline; }
</style>
