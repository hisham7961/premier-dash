<script setup>
/*
 * The searches of the last weeks from the left, each with what it found stacked over its day; one that found nothing is a hollow ring, and one
 * that has not come to its end is hatched. How one stands that waits, was stopped or failed is a word under its day (`state`).
 *
 *     <RunColumns :runs="[{ id, to, kind, day, finds, isOver, state, says }]" :label />
 */
import { computed, ref } from 'vue';
import { RouterLink } from 'vue-router';
import { useWidth } from '../../charts/width.js';

const props = defineProps({ runs: { type: Array, required: true }, label: { type: String, required: true } });
const host = ref(null);
const width = useWidth(host, 640);
const MOST = 6;
const shown = computed(() => props.runs.slice(-Math.max(3, Math.floor(width.value / 78))));
</script>

<template>
  <ol ref="host" class="runs" :aria-label="label">
    <li v-for="one in shown" :key="one.id" :class="{ 'is-open': !one.isOver }">
      <RouterLink :to="one.to">
        <span class="runs__balls" aria-hidden="true"><i v-for="n in Math.min(MOST, one.finds)" :key="n" /><i v-if="one.finds === 0" class="is-none" /></span>
        <b class="num">{{ one.count }}</b><span>{{ one.kind }}</span><small>{{ one.day }}</small><small v-if="one.state" class="runs__state">{{ one.state }}</small><span class="sr-only">{{ one.says }}</span>
      </RouterLink>
    </li>
  </ol>
</template>

<style scoped>
.runs { direction: ltr; display: grid; grid-auto-flow: column; grid-auto-columns: minmax(0, 1fr); align-items: end; gap: var(--space-2); margin: auto 0 0; padding: 0; list-style: none; }
.runs a { display: grid; justify-items: center; gap: 2px; min-block-size: 200px; align-content: end; padding: var(--space-2) 2px; border-radius: var(--corner-small); color: var(--text); text-decoration: none; text-align: center; font-size: var(--type-1); line-height: var(--leading-head); }
.runs a:hover { background: var(--ring-rest); }
.runs__balls { display: flex; flex-direction: column-reverse; gap: 4px; }
.runs i { inline-size: 24px; block-size: 24px; border-radius: var(--corner-pill); background: radial-gradient(circle at 35% 30%, var(--sky-lit), var(--sky-deep)); }
.runs .is-none { background: none; box-shadow: inset 0 0 0 2.5px var(--rest-lit); }
.runs .is-open i { background: repeating-linear-gradient(135deg, var(--amber-hue) 0 3px, transparent 3px 6px); box-shadow: inset 0 0 0 2px var(--amber-hue); }
.runs b { margin-block-start: var(--space-2); font-size: var(--type-3); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.runs span:not(.runs__balls, .sr-only) { overflow-wrap: anywhere; }
.runs .runs__state { color: var(--text); text-align: center; overflow-wrap: anywhere; }
.runs small { font-size: var(--type-0); color: var(--text-3); }
/* The longest kind, a manufacturer, keeps to one line beside three others. */
@media (max-width: 600px) { .runs { gap: var(--space-1); } .runs a { padding-inline: 0; } .runs a > span:not(.runs__balls, .sr-only) { font-size: var(--type-0); } }
</style>
