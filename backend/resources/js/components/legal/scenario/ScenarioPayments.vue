<script setup>
/*
 * A scenario of the compliance simulator laid beside the bills of the cash-flow statement: what it
 * would have the business pay, on which day, and what of it this statement counts.
 *
 * What is counted is in the balances with assumptions and in no other. What is in none of them has a
 * line of its own with its amount and the reason: a payment without a day, and whatever the scenario
 * is about and says no payment for.
 */
import { computed } from 'vue';
import DueRows from '../../planning/DueRows.vue';
import FigureText from '../../ui/FigureText.vue';
import NoteLine from '../../ui/NoteLine.vue';
import OpenableLink from '../OpenableLink.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { sayFiguresAreSupposed } from '../../../composables/useEstimates.js';
import { formatDate } from '../../../lib/format.js';
import { inLanguage, nameIn } from '../../../lib/legalRisk.js';
import { sayOnce } from '../../../lib/scenarioTables.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `inputs.legal_scenario` of a statement. */
    supposed: { type: Object, required: true },
    /** What the server says of it, in the reader's language. */
    said: { type: Array, default: () => [] },
    /** The statement's currency. */
    currency: { type: String, required: true },
});
defineEmits(['leave']);

const { t, tn, locale } = useI18n();

sayFiguresAreSupposed();

const items = computed(() => [
    ...props.supposed.items.map((item) => ({ ...item, why: item.on === null && inLanguage(locale.value, item.why_undated, item.why_undated_ar) })),
    ...(props.supposed.left_out ?? []).map((part) => ({ ...part, on: null, placement: 'left_out', why: inLanguage(locale.value, part.why, part.why_ar) })),
].map((item) => ({ ...item, what: inLanguage(locale.value, item.label, item.label_ar) })));
const counted = computed(() => items.value.filter(({ placement }) => placement === 'in_window'));
const isConverted = computed(() => counted.value.some(({ amount }) => amount.currency && amount.currency !== props.currency));
const isARange = computed(() => counted.value.some((item) => item.counted_at_the_top_of_its_range));
const ASIDE = { beyond_the_horizon: 'afterIt', before_the_statement_begins: 'beforeIt' };
const rows = computed(() => items.value.map((item, at) => ({
    key: at, on: item.on, name: item.what, metric: item.amount,
    also: item.on === null ? t('legal.scenario.noDate')
        : item.every && item.placement === 'in_window' ? t(`cashFlow.supposed.every.${item.every}`, { date: formatDate(item.on, locale.value), times: tn('cashFlow.supposed.times', item.times) })
        : ASIDE[item.placement] && t(`cashFlow.due.${ASIDE[item.placement]}`),
    counted: item.placement === 'in_window' ? item.counted : null,
})));
const notes = computed(() => [
    ...sayOnce(items.value, locale.value),
    isARange.value && t('cashFlow.supposed.highest'),
    isConverted.value && t('cashFlow.supposed.rate', { date: formatDate(props.supposed.converted_on, locale.value) }),
]);
</script>

<template>
  <Tile :title="nameIn(supposed.name)" :period="t('cashFlow.supposed.subtitle')" :wide="12">
    <template #acts>
      <OpenableLink class="open" :to="{ name: 'legal.scenario', params: { scenario: supposed.id } }">{{ t('cashFlow.supposed.open') }}</OpenableLink>
      <UiButton size="sm" @click="$emit('leave')">{{ t('cashFlow.supposed.leave') }}</UiButton>
    </template>
    <p v-if="counted.length > 0" class="sum"><FigureText class="big" :metric="supposed.expected_out" /><span>{{ t('cashFlow.supposed.total') }}</span></p>
    <DueRows v-if="rows.length > 0" :label="nameIn(supposed.name)" :items="rows" :notes="notes" hue="violet" />
    <template v-if="said.length > 0" #foot><NoteLine :notes="said" /></template>
  </Tile>
</template>

<style scoped>
.sum { display: grid; margin: 0 0 var(--space-4); font-size: var(--type-1); color: var(--text-2); }
.sum > :first-child { color: var(--text); font-size: var(--type-5); font-weight: var(--weight-lead); }
.open { font-size: var(--type-1); font-weight: var(--weight-word); color: inherit; text-underline-offset: 4px; }
</style>
