<script setup>
/* One call that was paid for: for what, by whom and at what hour, and its amount. The rest opens under it, by the last word of its line. What nearly every row repeats is left to the list. */
import { computed } from 'vue';
import MoneyText from '../../MoneyText.vue';
import OneLine from '../shared/OneLine.vue';
import OpenableName from '../../OpenableName.vue';
import UiButton from '../../UiButton.vue';
import { comma } from '../../../lib/bilingual.js';
import { calledIn, pageOfEmployee, pageOfOrder, written } from '../../../lib/workforce/cost.js';
import { formatDate, formatNumber, formatTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** A line of `GET costs/entries`. */
    row: { type: Object, required: true },
    digits: { type: Number, required: true },
    /** Who was paid, and for which model. */
    paid: { type: String, required: true },
    isUsual: Boolean,
    /** The kind of research nearly all of them share is said under the list. */
    isUsualSource: Boolean,
    mayBill: Boolean,
    /** The clock of the office: the row says the hour, its day stands over it. */
    zone: { type: String, required: true },
});
const emit = defineEmits(['bill']);
const { t, tn, locale } = useI18n();
const say = (key, words) => t(`workforce.cost.lines.${key}`, words);
const nameOf = (it, what) => (it === null ? null : calledIn({ of: it.id, name: it.name, name_ar: it.name_ar }, what, t, locale.value));
const count = (value) => formatNumber(value, { locale: locale.value });
const who = computed(() => (props.row.deployment ? { id: `d${props.row.deployment.id}`, being: 'ai', name: props.row.deployment.name, name_ar: props.row.deployment.name_ar } : null));
const facts = computed(() => [
    [say('paidTo'), props.paid],
    [say('took'), [tn('workforce.cost.lines.calls', props.row.calls, { n: count(props.row.calls) }), props.row.tokens === null ? say('tokensUnknown') : tn('workforce.cost.lines.tokens', props.row.tokens, { n: count(props.row.tokens) })].join(comma(locale.value))],
    [say('state'), [say(`states.${props.row.state}`), props.row.state === 'charged' && Number(props.row.expected) !== Number(props.row.amount) ? say('expected', { amount: written(props.row.expected, 'USD', locale.value, props.digits) }) : null, props.row.billed_at ? say('billedAt', { day: formatDate(props.row.billed_at, locale.value) }) : null].filter(Boolean).join(comma(locale.value))],
    ...(props.row.receipt ? [[say('proof'), say('receipt', { receipt: `\u2066${props.row.receipt}\u2069` })]] : []),
]);
</script>

<template>
  <OneLine :who="who" class="call">
    <template #name><OpenableName :to="row.order && pageOfOrder(row.order.id)"><bdi>{{ nameOf(row.order, 'order') ?? t('workforce.cost.none.order') }}</bdi></OpenableName></template>
    <template #under>
      <OpenableName :to="row.deployment && pageOfEmployee(row.deployment.id)"><bdi>{{ nameOf(row.deployment, 'deployment') ?? t('workforce.cost.none.deployment') }}</bdi></OpenableName>
      <span v-for="line in [nameOf(row.skill, 'skill'), isUsualSource ? null : nameOf(row.source, 'source')].filter(Boolean)" :key="line">{{ line }}</span>
      <span v-if="!isUsual">{{ paid }}</span>
      <time :datetime="row.at">{{ formatTime(row.at, locale, zone) }}</time>
      <details class="more"><summary>{{ say('details') }}</summary><dl><div v-for="[name, value] in facts" :key="name"><dt>{{ name }}</dt><dd>{{ isolateFigures(value) }}</dd></div></dl></details>
    </template>
    <template #end>
      <span class="amount">
        <b><MoneyText :value="row.amount" currency="USD" :decimals="digits" /></b>
        <small v-if="row.state !== 'charged'">{{ say(`states.${row.state}`) }}</small>
      </span>
      <UiButton v-if="mayBill && row.takes_a_bill" size="sm" @click="emit('bill')">{{ say(row.billed_at ? 'mend' : 'bill') }}</UiButton>
    </template>
  </OneLine>
</template>

<style scoped>
.amount { display: grid; justify-items: end; }
.amount b { font-size: var(--type-3); font-weight: var(--weight-figure); color: var(--text); }
.amount small { font-size: var(--type-1); color: var(--text-2); }
.call { margin-inline: calc(-1 * var(--space-2)); padding-inline: var(--space-2); }
/* The amounts stand under each other at the end, and what may be done before them. */
@container rows (min-width: 36rem) { .call > :deep(.one__end) { flex-direction: row-reverse; } }
/* Where there is room a call is one line: for what, by whom and when. */
@container rows (min-width: 56rem) {
    .call { padding-block: var(--space-2); }
    .call > :deep(.one__mark) { align-self: center; }
    .call > :deep(.one__main) { display: grid; grid-template-columns: 34cqi minmax(0, 1fr); align-items: baseline; column-gap: var(--space-6); }
    .call :deep(.one__under) { margin: 0; }
    .call :deep(.one__under > :first-child) { min-inline-size: 24cqi; }
    .call:has(.more[open]) > :deep(.one__mark) { align-self: start; }
}
.call:has(.more[open]) > :deep(.one__end) { align-self: start; }
/* The last word of the line; opened, it takes a line of its own with what it tells. */
.more[open] { flex: 1 1 100%; }
.more summary { display: inline-flex; align-items: center; min-block-size: 32px; margin-block: calc(-1 * var(--space-1)); color: var(--text-2); }
.more dl { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-6); margin: 0; padding-block: var(--space-3) var(--space-1); }
.more dt { color: var(--text-3); }
.more dd { margin: 0; color: var(--text); overflow-wrap: anywhere; }
@media (max-width: 640px) {
    /* In a hand the amount keeps its column beside the name, so that amounts are read under each other. */
    .call:has(> :deep(.one__end)) { grid-template-columns: auto minmax(0, 1fr) auto; align-items: start; }
    .call > :deep(.one__end) { grid-column: 3; flex-direction: column; align-items: end; }
    .call:has(.more[open]) > :deep(.one__end) { grid-row: 1; }
    /* A name is as high as the word that opens the line stands from it. */
    .call :deep(a) { padding-block: var(--space-1); }
}
</style>
