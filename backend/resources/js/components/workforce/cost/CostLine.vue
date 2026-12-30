<script setup>
/* One call that was paid for: for what, by whom and when, and its amount as a bar against the dearest beside it. The rest opens under it. */
import { computed } from 'vue';
import MoneyText from '../../MoneyText.vue';
import OneLine from '../shared/OneLine.vue';
import OpenableName from '../../OpenableName.vue';
import Stretch from '../../marks/Stretch.vue';
import UiButton from '../../UiButton.vue';
import UiIcon from '../../UiIcon.vue';
import { calledIn, pageOfEmployee, pageOfOrder, written } from '../../../lib/workforce/cost.js';
import { formatDate, formatDateTime, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** A line of `GET costs/entries`. */
    row: { type: Object, required: true },
    most: { type: Number, required: true },
    digits: { type: Number, required: true },
    /** Who was paid, and for which model. */
    paid: { type: String, required: true },
    isUsual: Boolean,
    mayBill: Boolean,
});
const emit = defineEmits(['bill']);
const { t, tn, locale } = useI18n();
const say = (key, words) => t(`workforce.cost.lines.${key}`, words);
const nameOf = (it, what) => (it === null ? null : calledIn({ of: it.id, name: it.name, name_ar: it.name_ar }, what, t, locale.value));
const count = (value) => formatNumber(value, { locale: locale.value });
const who = computed(() => (props.row.deployment ? { id: `d${props.row.deployment.id}`, being: 'ai', name: props.row.deployment.name, name_ar: props.row.deployment.name_ar } : null));
const share = computed(() => (props.most > 0 ? (Number(props.row.amount) / props.most) * 100 : 0));
const facts = computed(() => [
    [say('paidTo'), props.paid],
    [say('took'), [tn('workforce.cost.lines.calls', props.row.calls, { n: count(props.row.calls) }), props.row.tokens === null ? say('tokensUnknown') : tn('workforce.cost.lines.tokens', props.row.tokens, { n: count(props.row.tokens) })].join(' · ')],
    [say('state'), [say(`states.${props.row.state}`), props.row.state === 'charged' && Number(props.row.expected) !== Number(props.row.amount) ? say('expected', { amount: written(props.row.expected, 'USD', locale.value, props.digits) }) : null, props.row.billed_at ? say('billedAt', { day: formatDate(props.row.billed_at, locale.value) }) : null].filter(Boolean).join(' · ')],
    ...(props.row.receipt ? [[say('proof'), say('receipt', { receipt: `\u2066${props.row.receipt}\u2069` })]] : []),
]);
</script>

<template>
  <OneLine :who="who">
    <template #name><OpenableName :to="row.order && pageOfOrder(row.order.id)"><bdi>{{ nameOf(row.order, 'order') ?? t('workforce.cost.none.order') }}</bdi></OpenableName></template>
    <template #under>
      <OpenableName :to="row.deployment && pageOfEmployee(row.deployment.id)"><bdi>{{ nameOf(row.deployment, 'deployment') ?? t('workforce.cost.none.deployment') }}</bdi></OpenableName>
      <span v-for="line in [nameOf(row.skill, 'skill'), nameOf(row.source, 'source')].filter(Boolean)" :key="line">{{ line }}</span>
      <span v-if="!isUsual">{{ paid }}</span>
      <time :datetime="row.at">{{ formatDateTime(row.at, locale) }}</time>
    </template>
    <template #end>
      <span class="amount">
        <span class="amount__bar" aria-hidden="true"><Stretch v-if="share > 0" :look="row.state === 'charged' ? 'full' : 'open'" :hue="row.state === 'charged' ? 'azure' : 'amber'" :round="5" :style="{ inlineSize: `max(4px, ${share}%)` }" /></span>
        <b><MoneyText :value="row.amount" currency="USD" :decimals="digits" /></b>
        <small v-if="row.state !== 'charged'">{{ say(`states.${row.state}`) }}</small>
      </span>
    </template>
    <div class="more">
      <details><summary>{{ say('details') }}<UiIcon name="down" :size="14" /></summary><dl><div v-for="[name, value] in facts" :key="name"><dt>{{ name }}</dt><dd>{{ isolateFigures(value) }}</dd></div></dl></details>
      <UiButton v-if="mayBill && row.takes_a_bill" size="sm" @click="emit('bill')">{{ say(row.billed_at ? 'mend' : 'bill') }}</UiButton>
    </div>
  </OneLine>
</template>

<style scoped>
.amount { display: grid; grid-template-columns: 180px minmax(110px, auto); align-items: center; gap: 0 var(--space-4); text-align: end; }
.amount__bar { display: block; block-size: 14px; }
.amount__bar > * { block-size: 100%; }
.amount b { font-size: var(--type-3); font-weight: var(--weight-figure); color: var(--text); }
.amount small { grid-column: 2; font-size: var(--type-1); color: var(--amber-ink); }
.more { display: flex; flex-wrap: wrap; align-items: start; justify-content: space-between; gap: var(--space-2) var(--space-4); }
.more details { flex: 1 1 auto; }
.more summary { display: inline-flex; align-items: center; gap: var(--space-1); min-block-size: 32px; font-size: var(--type-1); color: var(--text-2); cursor: pointer; list-style: none; }
.more summary::-webkit-details-marker { display: none; }
.more dl { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-6); margin: 0; padding-block: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); }
.more dt { color: var(--text-3); }
.more dd { margin: 0; overflow-wrap: anywhere; }
@media (max-width: 640px) { .amount { grid-template-columns: minmax(0, 1fr) auto; inline-size: 100%; } }
</style>
