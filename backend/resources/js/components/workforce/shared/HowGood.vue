<script setup>
/*
 * How good the work of an employee was, in one drawing: on a gauge against its goal where enough was counted for a
 * share, and as dots, so many of so many, where it was not. The words beside it are the measure's own. Where nothing
 * was counted yet there is nothing here.
 */
import { computed } from 'vue';
import Dots from '../../charts/Dots.vue';
import Gauge from '../../charts/Gauge.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { formatNumber } from '../../../lib/format.js';
import { formatPercent } from '../../../lib/money.js';
import { isolateFigures } from '../../figureText.js';
import { theMeasure } from '../../../lib/workforce/quality.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The measures of one employee, as the page of its performance has them. */
    measures: { type: Array, default: () => [] },
    /** In a row the name of the measure stands in the head of the column and is read aloud. */
    short: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const count = (value) => formatNumber(value, { locale: locale.value });
const one = computed(() => theMeasure(props.measures));
const name = computed(() => inLocale(one.value, 'name', locale.value));
const said = computed(() => [
    name.value,
    !props.short && one.value.share !== null ? formatPercent(one.value.share, { locale: locale.value, decimals: 1 }) : t('chart.kit.doneOf', { done: count(one.value.numerator), all: count(one.value.denominator) }),
    !props.short && one.value.share !== null && one.value.target !== null && `${t('chart.kit.goal')} ${formatPercent(one.value.target, { locale: locale.value, decimals: 1 })}`,
].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', '));
</script>

<template>
  <div v-if="one" class="good">
    <p v-if="!short && one.share !== null" class="good__name" aria-hidden="true">{{ name }}</p>
    <!-- The drawing is for the eye alone. What it shows is said here. -->
    <p class="sr-only">{{ isolateFigures(said) }}</p>
    <Gauge v-if="!short && one.share !== null" bare :label="name" :name="name" :value="one.share" :goal="one.target" kind="percent" :size="220" />
    <Dots v-else bare :label="name" :done="one.numerator" :all="one.denominator" :most="short ? 12 : 60" :name="short ? null : name" />
  </div>
</template>

<style scoped>
.good { min-width: 0; }
.good__name { margin: 0 0 var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
</style>
