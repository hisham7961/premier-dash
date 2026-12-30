<script setup>
/*
 * The decisions that are being weighed, as beads on three threads: what is sold, the company itself, its people. Each
 * thread runs from a draft to the plan, and a bead stands as far along it as its decision has come. What cannot be
 * worked out as it stands is hatched and stands before the draft; what was refused stands beside it.
 *
 * A bead opens its scenario. The one that is pointed at is named under the threads and lights in the register, and the
 * other way round (`v-model:near`).
 */
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
import { formatNumber } from '../../../lib/format.js';
import { nameIn } from '../../../lib/legalRisk.js';
import { groupOf, standingOf } from '../../../lib/legalScenario.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    rows: { type: Array, required: true },
    to: { type: Function, required: true },
});
const near = defineModel('near', { type: Number, default: null });

const { t, locale } = useI18n();
const HUES = { selling: 'violet', company: 'sky', people: 'orchid' };
const ROAD = ['not_asked', 'waiting', 'approved', 'adopted'];

const called = (stage) => t(`legal.scenario.standing.${stage}`);
const stages = computed(() => [...['blocked', 'rejected'].filter((stage) => props.rows.some((row) => standingOf(row) === stage)), ...ROAD]
    .map((key) => ({ key, name: called(key), count: props.rows.filter((row) => standingOf(row) === key).length })));
const threads = computed(() => Object.keys(HUES)
    .map((key) => ({ key, hue: HUES[key], name: t(`legal.scenario.group.${key}`), rows: props.rows.filter((row) => groupOf(row.scenario_type) === key) }))
    .filter(({ rows }) => rows.length > 0));
const at = (thread, stage) => thread.rows.filter((row) => standingOf(row) === stage);

/** A stage takes the room its beads need, and an empty one enough for its name. */
const tracks = computed(() => stages.value.map(({ key }) => `minmax(0, ${Math.max(2, ...threads.value.map((thread) => at(thread, key).length))}fr)`).join(' '));
const pointed = computed(() => props.rows.find(({ id }) => id === near.value) ?? null);
</script>

<template>
  <div class="roads" :style="{ '--tracks': tracks, '--threads': threads.length }" @pointerleave="near = null">
    <div class="roads__stages">
      <p v-for="(stage, down) in stages" :key="stage.key" :class="{ 'is-none': stage.count === 0 }" :style="{ '--down': down + 2 }"><b class="big">{{ formatNumber(stage.count, { locale }) }}</b><span>{{ stage.name }}</span></p>
    </div>
    <div v-for="(thread, over) in threads" :key="thread.key" class="thread" :class="`hue-${thread.hue}`" :style="{ '--over': over + 2 }">
      <p class="thread__name">{{ thread.name }}</p>
      <div class="thread__line">
        <ul v-for="(stage, down) in stages" :key="stage.key" class="thread__stage" :style="{ '--down': down + 2 }" :aria-label="`${thread.name}، ${stage.name}`">
          <li v-for="row in at(thread, stage.key)" :key="row.id">
            <RouterLink
              :to="to(row)" class="bead" :class="[`bead--${stage.key}`, { 'is-near': near === row.id, 'is-aside': near !== null && near !== row.id }]"
              @pointerenter="near = row.id" @focus="near = row.id" @blur="near = null"
            ><i :class="{ hatched: stage.key === 'blocked' }" aria-hidden="true" /><span class="sr-only">{{ nameIn(row.name) }}</span></RouterLink>
          </li>
        </ul>
      </div>
    </div>
    <p class="roads__near" aria-hidden="true"><template v-if="pointed"><b>{{ nameIn(pointed.name) }}</b><span>{{ called(standingOf(pointed)) }}</span></template></p>
  </div>
</template>

<style scoped>
.roads { flex: 1; display: flex; flex-direction: column; gap: var(--space-4); }
.roads__stages, .thread__line { display: grid; grid-template-columns: var(--tracks); }
.roads__stages p { display: grid; align-content: start; margin: 0; padding-inline-end: var(--space-3); font-size: var(--type-1); line-height: var(--leading-head); color: var(--text-2); }
.roads__stages b { font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-tight); color: var(--text); }
.roads__stages .is-none :is(b, span) { color: var(--text-3); font-weight: var(--weight-text); }
.thread { flex: 1 1 0; display: grid; align-content: center; }
.thread__name { margin: 0; font-size: var(--type-1); color: var(--text-2); }
/* The thread runs from edge to edge; the beads lie on it. */
.thread__line { position: relative; min-block-size: 44px; }
.thread__line::before { content: ''; position: absolute; inset-inline: 0; inset-block-start: 20px; block-size: 4px; border-radius: var(--corner-pill); background: var(--hue); opacity: 0.45; }
.thread__stage { position: relative; display: flex; flex-wrap: wrap; margin: 0; padding: 0; list-style: none; }
.bead { display: grid; place-items: center start; inline-size: 40px; block-size: 44px; border-radius: var(--corner-pill); transition: opacity var(--time-quick), transform var(--time-quick); }
.bead i { inline-size: 28px; block-size: 28px; border-radius: var(--corner-pill); background-color: var(--hue); }
.bead i.hatched { background-color: var(--tile); --hatch-line: var(--hue-lit); }
.bead--adopted i { inline-size: 36px; block-size: 36px; box-shadow: 0 0 0 4px color-mix(in srgb, var(--hue) 34%, transparent); }
.bead.is-near { transform: scale(1.15); }
.bead.is-aside { opacity: 0.45; }
.bead:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 0; }
.roads__near { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); min-block-size: 24px; margin: 0; font-size: var(--type-1); color: var(--text-2); }
.roads__near b { font-weight: var(--weight-name); color: var(--text); }
@media (max-width: 640px) {
    /* In a hand the threads hang: a stage is a line with its number and its name, and its beads lie on the threads beside it. */
    .roads { display: grid; grid-template-columns: minmax(6rem, 1.3fr) repeat(var(--threads), minmax(0, 1fr)); align-content: start; gap: 0 var(--space-2); }
    .roads__stages, .thread, .thread__line { display: contents; }
    .roads__stages p { grid-row: var(--down); grid-column: 1; align-content: center; min-block-size: 64px; padding: 0; font-size: var(--type-0); }
    .roads__stages b { font-size: var(--type-4); }
    .thread__name { grid-row: 1; grid-column: var(--over); align-self: end; padding-block-end: var(--space-2); font-size: var(--type-0); line-height: var(--leading-head); }
    .thread__stage { grid-row: var(--down); grid-column: var(--over); align-content: center; align-self: stretch; padding-block: var(--space-1); }
    .thread__line::before { content: none; }
    .thread__stage::before { content: ''; position: absolute; inset-block: 0; inset-inline-start: 8px; inline-size: 4px; background: var(--hue); opacity: 0.45; }
    .thread__stage:first-child::before { inset-block-start: 50%; }
    .thread__stage:last-child::before { inset-block-end: 50%; }
    .thread__stage li { position: relative; }
    .bead { inline-size: 24px; block-size: 28px; }
    .bead i { inline-size: 20px; block-size: 20px; }
    .bead--adopted i { inline-size: 24px; block-size: 24px; }
    .roads__near { grid-column: 1 / -1; }
}
</style>
