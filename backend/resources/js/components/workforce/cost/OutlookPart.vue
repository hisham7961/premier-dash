<script setup>
/* What the month may come to, by real use alone and with what it rests on. Too little use is said, and no figure stands for it. */
import { computed } from 'vue';
import FactList from '../../legal/FactList.vue';
import LeadFigure from '../../LeadFigure.vue';
import NothingYet from '../../legal/NothingYet.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { digitsFor, inDollars, written } from '../../../lib/workforce/cost.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ outlook: { type: Object, required: true } });
const { t, tn, locale } = useI18n();
const say = (key, words) => t(`workforce.cost.outlook.${key}`, words);
const count = (value) => formatNumber(value, { locale: locale.value });
const digits = computed(() => digitsFor(props.outlook.amount, props.outlook.low, props.outlook.high));
const money = (amount) => written(amount, 'USD', locale.value, digits.value);
const isKnown = computed(() => props.outlook.state === 'estimated');

const over = ({ days, calls }) => ({ days: tn('workforce.cost.outlook.nDays', days), calls: tn('workforce.cost.outlook.nCalls', calls) });

const lines = computed(() => {
    const { basis, low, high, assumes = [], needs } = props.outlook;

    return (isKnown.value ? [
        low !== null && high !== null ? say('range', { low: money(low), high: money(high) }) : null,
        say('basis', { ...over(basis), from: formatDate(basis.from, locale.value), to: formatDate(basis.to, locale.value) }),
        ...assumes.map((key) => say(`assumes.${key}`)),
    ] : [
        needs && say('needs', over(needs)),
        basis && say('had', over(basis)),
    ]).filter(Boolean);
});
const facts = computed(() => (isKnown.value ? [
    { key: 'so_far', label: say('soFar'), value: money(props.outlook.so_far) },
    { key: 'days', label: say('days'), value: count(props.outlook.days_left) },
] : []));
</script>

<template>
  <WorkforceRegion :title="say('title')">
    <LeadFigure v-if="isKnown" :label="say('about')" :metric="{ ...inDollars(outlook.amount, digits), state: 'estimated' }">
      <FactList :facts="facts" />
    </LeadFigure>
    <NothingYet v-else :text="inLocale(outlook.said, 'text', locale)" />
    <ul class="said"><li v-for="line in lines" :key="line">{{ isolateFigures(line) }}</li></ul>
  </WorkforceRegion>
</template>

<style scoped>
.said { display: grid; gap: var(--space-1); max-width: 46rem; margin: var(--space-2) 0 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
