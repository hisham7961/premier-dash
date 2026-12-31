<script setup>
/*
 * The advice laid out by what it asks and what it weighs: the first priority on top, little work at the start. So what is worth most and takes
 * least stands in the first corner. A mark is one piece of advice in the hue of what it is about, the larger the more it weighs; one nobody has taken
 * up yet is open. The field is one ground with its lines, and a place without advice is empty.
 *
 *     <AdviceField :items="[{ id, priority, effort: { value, name }, area, areaName, name, state, stateName, to }]" :label :priority-of="(n) => …" />
 */
import { computed, ref } from 'vue';
import { isolateFigures } from '../../figureText.js';
import { RouterLink } from 'vue-router';

const props = defineProps({ items: { type: Array, required: true }, label: { type: String, required: true }, efforts: { type: Array, required: true }, priorityOf: { type: Function, required: true } });
const HUES = { site: 'teal', content: 'violet', reputation: 'orchid' };
const near = ref(null);
const priorities = computed(() => [...new Set(props.items.map(({ priority }) => priority))].sort((one, other) => one - other));
const cell = (priority, effort) => props.items.filter((one) => one.priority === priority && one.effort === effort);
const areas = computed(() => [...new Map(props.items.map((one) => [one.area, one.areaName]))].map(([key, name]) => ({ key, name, hue: HUES[key] ?? 'graphite', held: props.items.filter(({ area }) => area === key).length })));
/** What a ring and a ball say, where both are in the field. */
const states = computed(() => { const some = [...new Map(props.items.filter(({ state }) => ['proposed', 'taken'].includes(state)).map((one) => [one.state, one.stateName]))]; return some.length > 1 ? some : []; });
const said = computed(() => props.items.find(({ id }) => id === near.value) ?? null);
</script>

<template>
  <div class="field" role="group" :aria-label="label">
    <div class="field__grid" :style="{ '--across': efforts.length }">
      <template v-for="(priority, rank) in priorities" :key="priority">
        <span class="field__row">{{ isolateFigures(priorityOf(priority)) }}</span>
        <div v-for="effort in efforts" :key="effort.value" class="field__cell" :class="`is-rank-${Math.min(rank, 2)}`">
          <RouterLink v-for="one in cell(priority, effort.value)" :key="one.id" :to="one.to" :class="[`hue-${HUES[one.area] ?? 'graphite'}`, { 'is-open': one.state === 'proposed', 'is-over': !['proposed', 'taken'].includes(one.state) }]" :aria-label="`${one.name} (${one.stateName})`" :title="one.name" @pointerenter="near = one.id" @pointerleave="near = null" @focus="near = one.id" @blur="near = null" />
        </div>
      </template>
      <span class="field__row" />
      <span v-for="effort in efforts" :key="effort.value" class="field__effort">{{ effort.name }}</span>
    </div>
    <p class="field__says"><template v-if="said"><b>{{ isolateFigures(said.name) }}</b> {{ said.stateName }}</template><template v-else><span v-for="one in areas" :key="one.key" :class="`hue-${one.hue}`"><i aria-hidden="true" />{{ one.name }} <b class="num">{{ one.held }}</b></span><span v-for="[state, name] in states" :key="state" class="field__state" :class="{ 'is-open': state === 'proposed' }"><i aria-hidden="true" />{{ name }}</span></template></p>
  </div>
</template>

<style scoped>
.field { display: grid; gap: var(--space-4); min-width: 0; margin-block: auto; }
.field__grid { display: grid; grid-template-columns: max-content repeat(var(--across), minmax(0, 1fr)); }
.field__row { align-self: stretch; display: flex; align-items: center; border-block-start: 1px solid var(--line); padding-inline-end: var(--space-2); font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-2); }
.field__cell { display: flex; flex-wrap: wrap; align-content: center; gap: var(--space-2); min-block-size: 72px; padding: var(--space-3); border-block-start: 1px solid var(--line); border-inline-start: 1px solid var(--line); }
.field__cell a { inline-size: var(--mark, 44px); block-size: var(--mark, 44px); border-radius: 50%; background: radial-gradient(circle at 35% 30%, var(--hue-lit), var(--hue-deep)); transition: transform 0.18s; }
.is-rank-1 { --mark: 36px; }
.is-rank-2 { --mark: 28px; }
.field__cell .is-open { background: none; box-shadow: inset 0 0 0 5px var(--hue); }
.field__cell .is-over { background: repeating-linear-gradient(135deg, var(--hue) 0 2px, transparent 2px 6px); }
.field__cell a:hover, .field__cell a:focus-visible { transform: scale(1.14); }
.field__row:empty { border: 0; }
.field__effort { padding-block-start: var(--space-2); border-block-start: 1px solid var(--line); font-size: var(--type-0); line-height: var(--leading-head); color: var(--text-3); padding-inline: var(--space-3); }
.field__says { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-4); margin: 0; min-block-size: 2.8em; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.field__says b { font-weight: var(--weight-name); color: var(--text); }
.field__says span { display: inline-flex; align-items: center; gap: var(--space-2); }
.field__says i { inline-size: 12px; block-size: 12px; border-radius: 50%; background: var(--hue); }
.field__says .field__state i { background: var(--text-2); }
.field__says .is-open i { background: none; box-shadow: inset 0 0 0 3px var(--text-2); }
@media (max-width: 560px) { .field__grid { grid-template-columns: repeat(var(--across), minmax(0, 1fr)); } .field__row { grid-column: 1 / -1; padding-block-start: var(--space-2); } .field__cell { border-block-start: 0; min-block-size: 60px; } .field__cell:nth-child(4n + 2) { border-inline-start: 0; } .field__row:empty { display: none; } .field__effort { padding-inline: 0; } .field__cell { padding: var(--space-2); } }
@media (prefers-reduced-motion: reduce) { .field__cell a { transition: none; } }
</style>
