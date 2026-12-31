<script setup>
/*
 * What could be better, in the order somebody thinks of it: what they saw, what is behind it, the days it counts for, what it would
 * bring and, only where they can say it, how much. Beside the boxes stands what will be in the ledger, with the worth drawn as the
 * estimate it is, and under it what happens when it is sent.
 */
import { computed, reactive } from 'vue';
import FormAndEffect from '../../layout/FormAndEffect.vue';
import FormFields from '../../legal/FormFields.vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import SheetPart from '../../layout/SheetPart.vue';
import UiButton from '../../UiButton.vue';
import WorthSaid from './WorthSaid.vue';
import { formatDate } from '../../../lib/format.js';
import { amidLine, inOneLine } from '../../../lib/bilingual.js';
import { plainNumber } from '../../../lib/formFields.js';
import { useForm } from '../../../composables/useForm.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorth } from './useWorth.js';

const props = defineProps({ /** What may be chosen, as the server tells it. */ offered: { type: Object, required: true }, /** What the center saw already. */ held: { type: Object, required: true }, /** `(body) => Promise` */ send: { type: Function, required: true } });
const emit = defineEmits(['done']);
const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.assure.${key}`, values);
const worth = useWorth();
const pick = (keys, from) => keys.map((value) => ({ value, label: word(`${from}.${value}`) }));
const isEstimated = ({ has_estimate: has }) => has === 'yes';
const parts = computed(() => [
    { key: 'saw', title: word('sawIt'), fields: [{ key: 'title', type: 'text', label: word('title'), required: true, wide: true }, { key: 'about', type: 'text', label: word('about'), hint: word('aboutHint'), required: true, wide: true }] },
    { key: 'why', title: word('behindIt'), fields: [{ key: 'cause', type: 'choice', label: word('cause'), required: true, options: pick(props.offered.causes, 'causes') }, { key: 'area', type: 'choice', label: word('area'), required: true, options: pick(props.offered.areas, 'areas') }] },
    { key: 'days', title: word('days'), fields: [{ key: 'from_day', type: 'date', label: word('fromDay'), required: true }, { key: 'until_day', type: 'date', label: word('untilDay'), required: true }] },
    { key: 'worth', title: word('worth'), fields: [{ key: 'kind', type: 'choice', cards: true, label: word('kind'), required: true, options: pick(props.offered.kinds, 'kinds') }, { key: 'has_estimate', type: 'choice', cards: true, label: word('mayBeWorth'), options: [{ value: 'no', label: word('estimateNo'), body: word('estimateNoSays') }, { value: 'yes', label: word('estimateYes'), body: word('estimateYesSays') }] }, ...worth.fields(props.offered.currency, isEstimated)] },
]);
const form = useForm(reactive({
    fields: computed(() => parts.value.flatMap(({ fields }) => fields)),
    held: { ...props.held, has_estimate: 'no', ...worth.held(null, props.offered.currency) },
    send: ({ has_estimate: _, ...body }) => props.send(worth.sent(body)),
    said: word('begun'),
}));
const { values, errors, busy, refusals, changed, open, submit } = form;
open();
defineExpose({ changed });

const said = (value) => (/^-?\d+(\.\d+)?$/.test(plainNumber(value ?? '')) ? plainNumber(value) : null);
/** What was typed so far as the estimate it will be, from the least to the most. */
const estimate = computed(() => {
    const [from, to] = [said(values.value['worth.from']), said(values.value['worth.to'])];
    const money = { currency: values.value['worth.currency'] || props.offered.currency, decimals: 3, unit: 'money' };
    if (!isEstimated(values.value) || from === null || to === null || Number(to) < Number(from)) return [];

    return [{ kind: 'estimated', version: 1, amount: Number(from) === Number(to) ? { state: 'ok', value: from, ...money } : { state: 'range', value: null, low: from, high: to, ...money } }];
});
const why = computed(() => inOneLine([...new Set([values.value.kind && word(`kinds.${values.value.kind}`), values.value.cause && amidLine(word(`causes.${values.value.cause}`))])].filter(Boolean), locale.value));
const days = computed(() => (values.value.from_day && values.value.until_day ? word('span', { from: formatDate(values.value.from_day, locale.value), to: formatDate(values.value.until_day, locale.value) }) : null));

async function done() {
    const sent = await submit();
    if (sent !== null) emit('done', sent.answer);
}
</script>

<template>
  <FormAndEffect :label="t('enterprise.assure.pages.begin')" :effect-label="word('willStand')" @send="done">
    <SheetPart v-for="part in parts" :key="part.key" beside :level="2" :title="part.title"><FormFields v-model="values" :fields="part.fields" :errors="errors" /></SheetPart>
    <SheetPart v-if="refusals.length > 0" class="hand"><RefusalNote :reasons="refusals" /></SheetPart>
    <template #summary><bdi>{{ values.title || word('noName') }}</bdi></template>
    <template #effect>
      <p class="name" :class="{ 'name--none': !values.title }"><bdi>{{ values.title || word('noName') }}</bdi></p>
      <p class="quiet">{{ inOneLine([why, days].filter(Boolean), locale) }}</p>
      <WorthSaid :values="estimate" costless />
      <p class="quiet">{{ word('beginSays') }}</p>
    </template>
    <template #acts><RefusalNote class="desk" :reasons="refusals" /><UiButton type="submit" variant="primary" :loading="busy">{{ word('beginDo') }}</UiButton></template>
  </FormAndEffect>
</template>

<style scoped>
.name { margin: 0; font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.name--none { color: var(--text-3); }
.quiet { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
/* What is still wanted stands over the button at a desk, and in a hand at the foot of the form, for the button lies over it there. */
.hand { display: none; }
@media (max-width: 899px) { .hand { display: block; } .desk { display: none; } }
</style>
