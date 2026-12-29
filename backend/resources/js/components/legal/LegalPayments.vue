<script setup>
/*
 * The legal costs a cash-flow statement knows of: an adviser's fee, a renewal, a court fee somebody
 * agreed to and has not paid, and what is left of a fine an authority set. They are on no bill, so they
 * are counted with the assumptions, and one that is listed and not counted says why.
 */
import { computed } from 'vue';
import DueRows from '../planning/DueRows.vue';
import FigureText from '../ui/FigureText.vue';
import NoteLine from '../ui/NoteLine.vue';
import Tile from '../layout/Tile.vue';
import { inLocale } from '../../lib/bilingual.js';
import { formatDate } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** `inputs.legal_costs` of a statement. */
    costs: { type: Object, required: true },
    /** What the server says of them, in the reader's language. */
    said: { type: Array, default: () => [] },
    wide: { type: Number, default: 12 },
});

const { t, locale } = useI18n();
const word = (key, params) => t(`cashFlow.legal.${key}`, params);

const items = computed(() => props.costs.items.map((item) => ({
    key: item.key, on: item.on, to: item.page,
    name: inLocale(item, 'label', locale.value),
    // Two companies may owe the same kind of fee on the same day.
    named: item.entity ? word('item', { cost: inLocale(item, 'label', locale.value), entity: inLocale(item, 'entity', locale.value) }) : undefined,
    also: item.on === null ? t('legal.risk.noDeadline') : item.placement === 'before_the_statement_begins' ? t('cashFlow.due.beforeIt') : null,
    says: [inLocale(item, 'entity', locale.value), item.standing !== 'owed' && word(`standing.${item.standing}`)],
    metric: item.amount, counted: item.counted,
})));
const notes = computed(() => [props.costs.items.some(({ counted, amount }) => counted?.currency && counted.currency !== amount.currency) && t('cashFlow.supposed.rate', { date: formatDate(props.costs.converted_on, locale.value) })]);
</script>

<template>
  <Tile :title="word('title')" :wide="wide">
    <p class="sum"><FigureText class="big" :metric="costs.in_window" /><span>{{ word('total') }}</span></p>
    <DueRows :label="word('title')" :items="items" :notes="notes" hue="orchid" />
    <template #foot><NoteLine :notes="[word('subtitle'), ...said]" /></template>
  </Tile>
</template>

<style scoped>
.sum { display: grid; margin: 0 0 var(--space-4); font-size: var(--type-1); color: var(--text-2); }
.sum > :first-child { color: var(--text); font-size: var(--type-5); font-weight: var(--weight-lead); }
</style>
