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
 * reading, `acts` in the head, `others` one or two pieces in the row under what stands beside.
 *
 * `form` lets the two grip into each other (`Gripping`): `step` where `NeedsYou` stands beside, `bay` where one block of colour
 * rises into the foot of the lead. Whatever stands beside takes the slot's `grips`.
 */
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
import ChangeBadge from '../ChangeBadge.vue';
import FigureText from '../ui/FigureText.vue';
import Gripping from './Gripping.vue';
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
    form: { type: String, default: null }, // step | bay
    /** The least heights of the two rows, where they grip. */
    rows: { type: Array, default: undefined },
});

const openable = useOpenable();
/** The currency is written once, by the figure that leads; a fact in another one, or beside a range, writes its own. */
const isSaid = (metric) => isAvailable(props.metric) && !isRange(props.metric) && metric?.currency === props.metric.currency;
const isKnown = computed(() => props.statement === null && (isAvailable(props.metric) || isRange(props.metric)));
</script>

<template>
  <Gripping :form="form ?? 'plain'" :wide="form === 'bay' ? 4 : 7" :rows="rows" :beside-first="besideFirst" class="area" :class="{ 'area--alone': !$slots.beside, 'area--plain': !form, 'area--after': besideFirst }">
    <template #lead="{ grips }">
    <Tile class="area__lead" rank="lead" :title="label" :period="period" :to="to" :wide="12" :grips="grips">
      <template v-if="$slots.acts" #acts><slot name="acts" /></template>
      <div class="area__top">
        <div class="area__answer">
          <p class="area__figure big" :class="{ 'area__figure--words': !isKnown }">
            <template v-if="statement !== null">{{ statement }}</template>
            <FigureText v-else :metric="metric" :kind="kind" reason />
          </p>
          <div v-if="$slots.change" class="area__change"><slot name="change" /></div>
          <p v-if="finding" class="area__reading">{{ finding }}</p>
        </div>
        <dl v-if="facts.length > 0" class="area__facts">
          <div v-for="fact in facts" :key="fact.key">
            <dt>{{ fact.label }}</dt>
            <!--
                A fact says the word for what is missing, not the sentence behind it. The figure that leads already
                carries that sentence, and where one hole in a chain stops three figures at once, three copies of the
                same paragraph are the loudest thing on the page and say nothing the first did not.
            -->
            <dd class="big" :class="fact.tone ? `area__fact--${fact.tone}` : null">
              <template v-if="fact.text !== undefined">{{ fact.text }}</template>
              <component :is="fact.to && openable(fact.to) ? RouterLink : 'span'" v-else v-bind="fact.to && openable(fact.to) ? { to: openable(fact.to), 'aria-label': fact.label } : {}"><FigureText :metric="fact.metric" :kind="fact.kind ?? 'money'" :show-currency="!isSaid(fact.metric)" /></component>
              <ChangeBadge v-if="fact.change" class="area__moved" v-bind="fact.change" />
            </dd>
          </div>
        </dl>
      </div>
      <div v-if="$slots.default" class="area__drawing"><slot /></div>
    </Tile>
    </template>
    <template v-if="$slots.beside" #beside="{ grips }"><slot name="beside" :grips="grips" /></template>
    <template v-if="$slots.others" #default><slot name="others" /></template>
  </Gripping>
</template>

<style scoped>
.area__lead { container-type: inline-size; }
.area__lead :deep(.tile__body) { display: flex; flex-direction: column; }
.area__top { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: var(--space-4) var(--space-6); }
.area__answer { flex: 1 1 auto; min-width: 0; }
/* What the figure means, under it, never over it: a reading, not a heading. */
.area__reading { max-width: 46ch; margin: var(--space-2) 0 0; color: var(--text-3); font-size: var(--type-1); line-height: var(--leading-body); }
.area__figure { margin: 0; font-size: var(--type-5); font-weight: var(--weight-lead); overflow-wrap: anywhere; }
.area__figure--words { max-width: 32ch; font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-name); }
.area__change { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); margin-block-start: var(--space-2); color: var(--text-3); font-size: var(--type-1); }
/* What stands beside the figure: each under its name, in a row. The room between holds them apart, and no rule does. */
.area__facts { display: flex; flex-wrap: wrap; gap: var(--space-4) var(--space-6); margin: 0; font-size: var(--type-1); }
.area__facts > div { min-width: 0; }
.area__facts dt { color: var(--text-2); font-weight: var(--weight-text); }
.area__facts dd { margin: var(--space-1) 0 0; font-size: var(--figure-middle); }
.area__facts a { color: inherit; text-decoration: none; }
.area__facts a:hover { text-decoration: underline; }
.area__fact--danger { color: var(--critical); }
.area__fact--warning { color: var(--watch); }
.area__facts .area__moved { display: flex; margin-block-start: var(--space-1); font-size: var(--type-0); font-weight: var(--weight-text); }
.area__drawing { margin-block-start: auto; padding-block-start: var(--space-5); }
@container (min-width: 480px) { .area__figure:not(.area__figure--words) { font-size: var(--type-6); } }
@container (min-width: 700px) { .area__figure:not(.area__figure--words) { font-size: var(--type-7); } }

/* Where a neighbour rises into the foot, the figures beside the great one fill the room over it, two in a row. */
.is-gripping.gripping--bay .area__facts { display: grid; grid-template-columns: repeat(2, auto); justify-content: space-between; gap: var(--space-5) var(--space-5); inline-size: calc(var(--clear) - var(--space-6)); }
.is-gripping.gripping--bay .area__facts dd { font-size: var(--type-5); line-height: var(--leading-tight); }

/* Not in each other: the lead two parts of three, and what stands beside ends on its line. */
.area--plain :deep(> .gripping__beside) { display: flex; flex-direction: column; gap: var(--space-2); }
.area--plain :deep(> .gripping__beside > .tile:last-child:not(:first-child)) { flex: 1 1 auto; }
@media (min-width: 1100px) { .area--plain:not(.area--alone) { grid-template-columns: minmax(0, 2fr) minmax(0, 1fr); } .area--plain.area--after :deep(> .gripping__lead) { order: -1; } }
</style>
