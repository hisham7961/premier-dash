<script setup>
/*
 * A figure of the company with what makes it readable: its days, the companies it is made of, where it
 * is from, how fresh it is, and why there is none where there is none.
 *
 * `lead` sets it large, once on a page, as the answer the page is about.
 */
import { computed } from 'vue';
import FigureValue from '../FigureValue.vue';
import FreshNote from './FreshNote.vue';
import LeadArea from '../layout/LeadArea.vue';
import SaidLines from './SaidLines.vue';
import { inOneLine } from '../../lib/bilingual.js';
import { daysOf, sentenceOf } from '../../lib/strategy/words.js';
import { figureNotes } from '../../lib/figureNotes.js';
import { isAvailable } from '../../lib/metric.js';
import { isolateFigures } from '../figureText.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    label: { type: String, required: true },
    /** `{ id, kind, metric, days: { start, end }, parts: [{ company_id, name, metric }] }`, as the server sends every figure. */
    figure: { type: Object, default: null },
    lead: { type: Boolean, default: false },
    /** Where it is from, in words: a sentence of the server or one of the page. */
    source: { type: [Object, String], default: null },
    asOf: { type: String, default: null },
    stale: { type: [String, Boolean], default: null },
});

const { t, locale } = useI18n();

const metric = computed(() => props.figure?.metric ?? null);
const kindOf = (one) => props.figure?.kind ?? (one?.currency ? 'money' : 'count');
const parts = computed(() => props.figure?.parts ?? []);
const days = computed(() => daysOf(props.figure?.days, locale.value));
const from = computed(() => sentenceOf(props.source, locale.value));
/** Why there is none the large figure says itself. */
const notes = computed(() => (props.lead && !isAvailable(metric.value) ? [] : figureNotes([{ label: props.label, metric: metric.value }], { t, locale: locale.value, basis: true }).map(({ text }) => text)));
const ofParts = computed(() => figureNotes(parts.value.map((one) => ({ label: one.name, metric: one.metric })), { t, locale: locale.value, basis: true })
    .filter(({ text }) => !notes.value.includes(text)).map(({ text, labels, all }) => (all ? text : `${inOneLine(labels, locale.value)}: ${text}`)));
const hasMore = computed(() => (props.lead && notes.value.length > 0) || (days.value !== null && !props.lead) || from.value !== null || parts.value.length > 0 || props.asOf !== null || Boolean(props.stale));
</script>

<template>
  <component :is="lead ? LeadArea : 'section'" :class="{ figure: !lead }" v-bind="lead ? { label, metric, kind: kindOf(metric), period: days } : {}">
    <template v-if="!lead">
      <h3 class="figure__label">{{ label }}</h3>
      <p class="figure__value"><FigureValue :metric="metric" :kind="kindOf(metric)" /></p>
      <SaidLines :said="notes" />
    </template>
    <div v-if="hasMore" class="figure__about">
      <SaidLines v-if="lead" :said="notes" />
      <p v-if="days && !lead">{{ isolateFigures(days) }}</p>
      <p v-if="from">{{ t('strategy.parts.figure.source', { source: from }) }}</p>
      <p v-if="asOf || stale"><FreshNote :as-of="asOf" :stale="stale" /></p>
      <dl v-if="parts.length > 0" class="figure__parts">
        <dt class="sr-only">{{ t('strategy.parts.figure.parts') }}</dt>
        <div v-for="one in parts" :key="one.company_id">
          <dt><bdi>{{ one.name }}</bdi></dt>
          <dd><FigureValue :metric="one.metric" :kind="kindOf(one.metric)" /></dd>
        </div>
      </dl>
      <SaidLines :said="ofParts" />
    </div>
  </component>
</template>

<style scoped>
.figure { display: grid; align-content: start; gap: var(--space-1); min-width: 0; }
.figure__label { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); font-weight: 400; color: var(--text-2); }
.figure__value { margin: 0; font-size: var(--type-5); line-height: var(--leading-tight); font-weight: var(--weight-figure); color: var(--text); font-variant-numeric: tabular-nums; }
.figure__about { display: grid; gap: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.figure__about > p { margin: 0; }
.figure__parts { display: grid; max-width: 28rem; margin: var(--space-2) 0 0; }
.figure__parts > div { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 0 var(--space-4); padding-block: var(--space-1); }
.figure__parts dt { min-width: 0; color: var(--text-2); overflow-wrap: anywhere; }
.figure__parts dd { margin: 0; font-weight: 500; color: var(--text); }
</style>
