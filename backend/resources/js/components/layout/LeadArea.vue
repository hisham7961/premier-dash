<script setup>
/*
 * The first screen of a page: what it is about, large, and beside it what needs somebody.
 *
 *     <LeadArea :finding="…" :label="…" period="Dec 2026" :metric="net" :facts="[{ key, label, metric, kind }]" to="/pnl">
 *         <Columns … />                         the drawing the figure stands on
 *         <template #beside><NeedsYou … /></template>
 *     </LeadArea>
 *
 * The tile is named for what it holds, always by `label`, in two or three words. `finding` is the sentence the answer
 * allows ("Of every 100 dinars 15.8 were left"): it reads UNDER the figure, quietly, and is never the heading -- the
 * owner settled that on 28 December. The figure takes the largest step that has room. Slots: `change` under the
 * reading, `acts` in the head.
 */
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
import ChangeBadge from '../ChangeBadge.vue';
import FigureText from '../ui/FigureText.vue';
import Tile from './Tile.vue';
import { useOpenable } from '../../composables/useOpenable.js';
import { isAvailable, isRange } from '../../lib/metric.js';

const props = defineProps({
    label: { type: String, required: true },
    finding: { type: String, default: null },
    period: { type: String, default: null },
    metric: { type: Object, default: null },
    kind: { type: String, default: 'money' },
    /** Words where the answer is no figure. */
    statement: { type: String, default: null },
    /** What stands beside the figure: { key, label, metric, kind, tone?, to?, change? } or { key, label, text }. Three or four. With `to` a count opens what it counted; `change` says how far it moved, as `ChangeBadge` takes it. */
    facts: { type: Array, default: () => [] },
    to: { type: [String, Object], default: null },
    /** What stands beside is read before the figure, and on a phone stands above it: what is confirmed wrong. */
    besideFirst: Boolean,
});

const openable = useOpenable();
const isKnown = computed(() => props.statement === null && (isAvailable(props.metric) || isRange(props.metric)));
</script>

<template>
  <div class="area" :class="{ 'area--alone': !$slots.beside, 'area--after': besideFirst }">
    <div v-if="$slots.beside && besideFirst" class="area__beside"><slot name="beside" /></div>
    <Tile class="area__lead" rank="lead" :title="label" :period="period" :to="to" :wide="12">
      <template v-if="$slots.acts" #acts><slot name="acts" /></template>
      <div class="area__top">
        <div class="area__answer">
          <p class="area__figure" :class="{ 'area__figure--words': !isKnown }">
            <template v-if="statement !== null">{{ statement }}</template>
            <FigureText v-else :metric="metric" :kind="kind" reason />
          </p>
          <p v-if="finding" class="area__reading">{{ finding }}</p>
          <div v-if="$slots.change" class="area__change"><slot name="change" /></div>
        </div>
        <dl v-if="facts.length > 0" class="area__facts">
          <div v-for="fact in facts" :key="fact.key">
            <dt>{{ fact.label }}</dt>
            <!--
                A fact says the word for what is missing, not the sentence behind it. The figure that leads already
                carries that sentence, and where one hole in a chain stops three figures at once, three copies of the
                same paragraph are the loudest thing on the page and say nothing the first did not.
            -->
            <dd :class="fact.tone ? `area__fact--${fact.tone}` : null">
              <template v-if="fact.text !== undefined">{{ fact.text }}</template>
              <component :is="fact.to && openable(fact.to) ? RouterLink : 'span'" v-else v-bind="fact.to && openable(fact.to) ? { to: openable(fact.to), 'aria-label': fact.label } : {}"><FigureText :metric="fact.metric" :kind="fact.kind ?? 'money'" /></component>
              <ChangeBadge v-if="fact.change" class="area__moved" v-bind="fact.change" />
            </dd>
          </div>
        </dl>
      </div>
      <div v-if="$slots.default" class="area__drawing"><slot /></div>
    </Tile>
    <div v-if="$slots.beside && !besideFirst" class="area__beside"><slot name="beside" /></div>
  </div>
</template>

<style scoped>
.area { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.area__lead { container-type: inline-size; grid-column: auto; }
.area__lead :deep(.tile__body) { display: flex; flex-direction: column; }
.area__beside { display: flex; flex-direction: column; gap: var(--space-2); min-width: 0; }
/* What follows what waits there takes the room that is left, so that both columns end on one line. */
.area__beside > :deep(.tile:last-child:not(:first-child)) { flex: 1 1 auto; }
.area__top { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: var(--space-4) var(--space-6); }
.area__answer { flex: 1 1 auto; min-width: 0; }
/* What the figure means, under it, never over it: a reading, not a heading. */
.area__reading { max-width: 46ch; margin: var(--space-2) 0 0; color: var(--text-3); font-size: var(--type-1); line-height: var(--leading-body); }
.area__figure { margin: 0; font-size: var(--type-5); line-height: var(--leading-tight); font-weight: 300; overflow-wrap: anywhere; }
.area__figure :deep(.fig__code) { font-size: var(--type-4); font-weight: 400; }
.area__figure--words { max-width: 32ch; font-size: var(--type-4); line-height: var(--leading-head); font-weight: 400; }
.area__change { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-3); margin-block-start: var(--space-2); color: var(--text-2); font-size: var(--type-1); }
.area__facts { flex: 1 1 15rem; max-inline-size: 22rem; margin: 0; font-size: var(--type-1); }
/*
 * No rule between two facts: the label keeps the start and the figure the end, so the two edges hold a row together
 * and the room above and below holds it apart from the next. A panel is not ruled paper (SYSTEM.md, 28 December).
 */
.area__facts > div { display: flex; align-items: baseline; justify-content: space-between; gap: var(--space-4); padding-block: var(--space-3); }
.area__facts dt { color: var(--text-2); }
.area__facts dd { margin: 0; text-align: end; font-weight: 500; }
.area__facts a { color: inherit; }
.area__fact--danger { color: var(--critical); }
.area__fact--warning { color: var(--watch); }
/* How far a fact moved stands under it, so that the figures themselves keep one edge. */
.area__facts .area__moved { display: flex; justify-content: flex-end; font-size: var(--type-0); font-weight: 400; }
.area__drawing { margin-block-start: auto; padding-block-start: var(--space-5); }
@container (min-width: 480px) { .area__figure:not(.area__figure--words) { font-size: var(--type-6); } }
@container (min-width: 820px) { .area__figure:not(.area__figure--words) { font-size: var(--type-7); } }
@container (max-width: 560px) { .area__facts { max-inline-size: none; } }
@media (min-width: 1100px) { .area:not(.area--alone) { grid-template-columns: minmax(0, 2fr) minmax(0, 1fr); } .area--after > .area__lead { order: -1; } }
</style>
