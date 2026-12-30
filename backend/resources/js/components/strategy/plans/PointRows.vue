<script setup>
/* Points by name, each opened under its row to be read and changed. For the kinds that are drawn from figures, and for what was replaced or left out. */
import { ref, useId } from 'vue';
import OpensUnder from '../../motion/OpensUnder.vue';
import PointBody from './PointBody.vue';
import UiIcon from '../../UiIcon.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatFacts, formatNumber, quantityDecimals } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { saysOf, textOf } from '../../../lib/strategy/analyses.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    analysis: { type: Object, required: true },
    points: { type: Array, required: true },
    change: { type: Function, default: null },
    /** Each says how it stands, for they are not in the analysis any more. */
    past: Boolean,
});
const emit = defineEmits(['done']);
const { t, locale } = useI18n();
/** The figures its place was given stand under its name while it is closed. */
const standsBy = (one) => (props.past || !one.says || props.analysis.kind.value !== 'positioning' ? [] : [formatFacts((props.analysis.drawn?.axes ?? []).map((axis, at) => { const value = one.says[['x', 'y'][at]]; return isKnown(value) ? `${asWritten(axis.name)}: ${formatNumber(value, { locale: locale.value, decimals: quantityDecimals(value) })}` : null; }).filter(Boolean), locale.value)].filter(Boolean));
const isKnown = (value) => value !== null && value !== undefined && value !== '';
/** What would mislead if it were not seen is said while the row is still closed. */
const warned = (one) => saysOf(one, { t, locale: locale.value }).filter(({ tone }) => tone).map(({ text }) => text);
const id = useId();
/** The only one there is stands open. */
const opened = ref(props.points.length === 1 ? props.points[0].id : null);
</script>

<template>
  <ul class="rows">
    <li v-for="one in points" :key="one.id">
      <button type="button" :aria-expanded="String(opened === one.id)" :aria-controls="`${id}-${one.id}`" @click="opened = opened === one.id ? null : one.id"><strong><bdi>{{ isolateFigures(textOf(one, locale)) }}</bdi></strong><small v-if="past">{{ sentenceOf(one.state.label, locale) }}</small><UiIcon :name="opened === one.id ? 'up' : 'down'" :size="16" /></button>
      <template v-if="opened !== one.id"><p v-for="line in [...standsBy(one), ...warned(one)]" :key="line">{{ isolateFigures(line) }}</p></template>
      <OpensUnder :id="`${id}-${one.id}`" :open="opened === one.id"><PointBody class="rows__read" :analysis="analysis" :point="one" :change="change" :placed="past" is-under @done="emit('done')" /></OpensUnder>
    </li>
  </ul>
</template>

<style scoped>
.rows { margin: 0; padding: 0; list-style: none; }
.rows li + li { border-block-start: 1px solid var(--line); }
.rows button[aria-expanded] { display: flex; align-items: center; gap: var(--space-4); inline-size: 100%; min-block-size: 52px; padding: var(--space-2) 0; border: 0; background: none; font: inherit; text-align: start; color: var(--text); cursor: pointer; }
.rows strong { flex: 1; min-inline-size: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.rows li > p { margin: calc(-1 * var(--space-1)) 0 var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.rows small { font-size: var(--type-1); color: var(--text-3); }
.rows__read { padding-block-end: var(--space-5); }
</style>
