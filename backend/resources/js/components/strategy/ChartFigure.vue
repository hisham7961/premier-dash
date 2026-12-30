<script setup>
/*
 * A chart with its words: what it shows, over which days and in which currency, what it says in one
 * sentence, and how it is read. Any chart of the application goes into the slot. Its head is the one of the drawings
 * (`charts/ChartFrame`): the name where reading begins, the days and the unit at the other end; what there is to see leads into it.
 */
import { computed } from 'vue';
import ExplainNotes from '../ExplainNotes.vue';
import { daysOf, sentencesOf } from '../../lib/strategy/words.js';
import { isolateFigures } from '../figureText.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    title: { type: String, required: true },
    /** What there is to see in it, in one sentence of the server or of the page. */
    says: { type: [Object, String], default: null },
    /** `{ start, end }` or one day. */
    days: { type: [Object, String], default: null },
    /** The code of the currency, or whatever the values are counted in. */
    unit: { type: String, default: null },
    /** How it is read or worked out, in short plain sentences. */
    method: { type: [Array, Object, String], default: () => [] },
});

const { t, locale } = useI18n();
const about = computed(() => [daysOf(props.days, locale.value), props.unit].filter(Boolean));
</script>

<template>
  <figure class="chart">
    <figcaption class="chart__head">
      <h3>{{ title }}</h3>
      <p v-if="about.length > 0" class="chart__about"><span v-for="one in about" :key="one">{{ isolateFigures(one) }}</span></p>
      <p v-for="line in sentencesOf(says, locale)" :key="line" class="chart__says">{{ isolateFigures(line) }}</p>
    </figcaption>
    <slot />
    <ExplainNotes class="chart__method" :title="t('strategy.parts.chart.method')" :notes="sentencesOf(method, locale)" />
  </figure>
</template>

<style scoped>
.chart { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); margin: 0; padding: var(--box-inset, var(--space-5)); background: var(--box-ground, var(--tile)); border-radius: var(--corner-tile); }
.chart__head { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 0 var(--space-4); }
.chart h3 { margin: 0; font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-name); color: var(--text); text-wrap: pretty; }
.chart__about { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); margin: 0; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-3); }
.chart__says { flex: 1 0 100%; margin: var(--space-2) 0 0; max-width: 60ch; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-2); }
.chart__method { border-block-end: 0; }
</style>
