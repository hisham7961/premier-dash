<script setup>
/*
 * How many points a brief holds of each gravity, or how many matters wait: a row for each, a dot for each point, and where a dot stands for several it is as many in every row, said once under the last. A row is pressed and the list below holds that
 * gravity alone; pressed once more it holds all of them again.
 */
import { computed } from 'vue';
import DotCount from '../../layout/DotCount.vue';
import GravityMark from './GravityMark.vue';
import { formatNumber } from '../../../lib/format.js';
import { GRAVITIES, GRAVITY_HUES, gravityOf } from '../../../lib/strategy/office.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    facts: { type: Array, default: () => [] },
    /** Where the server counted them, `{ critical: 3, … }`. */
    counts: { type: Object, default: null },
});
const chosen = defineModel({ type: String, default: null });
const { t, locale } = useI18n();
const rows = computed(() => GRAVITIES.map((key) => ({ key, count: props.counts ? props.counts[key] ?? 0 : props.facts.filter((fact) => gravityOf(fact) === key).length })).filter(({ count }) => count > 0));
const most = computed(() => Math.max(0, ...rows.value.map(({ count }) => count)));
</script>

<template>
  <ul class="field">
    <li v-for="(one, i) in rows" :key="one.key">
      <button type="button" :aria-pressed="chosen === one.key" @click="chosen = chosen === one.key ? null : one.key">
        <span class="field__name"><GravityMark :severity="one.key" aria-hidden="true" />{{ t(`strategy.parts.severity.${one.key}`) }}</span>
        <DotCount :count="one.count" :hue="GRAVITY_HUES[one.key]" :lines="3" :beside="most" :quiet="i < rows.length - 1" />
        <strong class="num">{{ formatNumber(one.count, { locale }) }}</strong>
      </button>
    </li>
  </ul>
</template>

<style scoped>
.field { flex: 1 1 auto; display: grid; align-content: space-evenly; gap: var(--space-1); margin: 0 calc(-1 * var(--space-3)); padding: 0; list-style: none; }
.field button { display: grid; grid-template-columns: 6rem minmax(0, 1fr) auto; align-items: center; gap: var(--space-3); inline-size: 100%; min-block-size: 44px; padding: var(--space-1) var(--space-3); border: 0; border-radius: var(--corner-inner); background: transparent; color: var(--text); font: inherit; text-align: start; cursor: pointer; }
.field button:hover, .field button[aria-pressed='true'] { background: var(--control); }
.field button[aria-pressed='true'] { box-shadow: inset 0 0 0 1.5px var(--text-3); }
.field__name { display: flex; align-items: center; gap: var(--space-2); font-size: var(--type-1); }
.field strong { font-size: var(--type-3); font-weight: var(--weight-figure); }
</style>
