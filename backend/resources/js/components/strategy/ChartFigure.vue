<script setup>
/*
 * A chart with its words: what it shows, over which days and in which currency, what it says in one
 * sentence, and how it is read. Any chart of the application goes into the slot.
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
    <figcaption>
      <h3>{{ title }}</h3>
      <p v-if="about.length > 0" class="chart__about"><span v-for="one in about" :key="one">{{ isolateFigures(one) }}</span></p>
      <p v-for="line in sentencesOf(says, locale)" :key="line" class="chart__says">{{ isolateFigures(line) }}</p>
    </figcaption>
    <slot />
    <ExplainNotes class="chart__method" :title="t('strategy.parts.chart.method')" :notes="sentencesOf(method, locale)" />
  </figure>
</template>

<style scoped>
.chart { display: grid; grid-template-columns: minmax(0, 1fr); gap: 12px; margin: 0; padding: 18px 18px 8px; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
.chart h3 { margin: 0; font-size: 15px; line-height: 1.6; font-weight: 600; color: var(--text); }
.chart__about { display: flex; flex-wrap: wrap; gap: 0 16px; margin: 0; font-size: 13px; line-height: 1.7; color: var(--text-muted); }
.chart__says { margin: 4px 0 0; max-width: 70ch; font-size: 14px; line-height: 1.7; color: var(--text); }
.chart__method { border-block-end: 0; }
</style>
