<script setup>
/*
 * What wants a hand, as a list beside the one that is read: names on the one side, and everything the server says of the chosen one on
 * the other, large, over the days each of them has been open. Those days are named in the list, where the names are, and are beads
 * alone on the line: no matter is called by its name twice. What waits for a decision and what is said of the sources stand under it.
 *
 * One alone is no list: it is read across the page, large, and what waits and what is said of the sources stand under it.
 * It says nothing the table of the same block does not. Where there is no room for two (`tight`) the one that is read leads, what
 * waits stands under it, and the names follow.
 * `now` is a block of the kind `table`; `waits` another, of which the first is opened from here; `said` a block of sentences.
 */
import { computed, ref } from 'vue';
import DayLine from '../DayLine.vue';
import DaysAway from '../legal/DaysAway.vue';
import DotCount from '../layout/DotCount.vue';
import Gripping from '../layout/Gripping.vue';
import OpenableName from '../OpenableName.vue';
import Piece from '../layout/Piece.vue';
import RoundWay from '../layout/RoundWay.vue';
import SplitList from './SplitList.vue';
import StatusChip from '../StatusChip.vue';
import Tile from '../layout/Tile.vue';
import ToneMark from './ToneMark.vue';
import { isolateFigures } from '../figureText.js';
import { runs } from '../../lib/bilingual.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { allOf } from '../../lib/enterprise/blocks.js';
import { chipOf } from '../../lib/enterprise/tones.js';
import { formatDate, formatNumber } from '../../lib/format.js';
import { daysBetween } from '../../lib/legalDuty.js';
import { today } from '../../lib/legalRisk.js';
import { sentenceOf } from '../../lib/strategy/words.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    now: { type: Object, required: true },
    waits: { type: Object, default: null },
    said: { type: Object, default: null },
    tight: Boolean,
});
/** Which piece the one that is read is. */
const isAlone = computed(() => props.now.rows.length === 1);
const record = computed(() => (props.tight || isAlone.value ? 'lead' : 'beside'));
const { t, tn, locale } = useI18n();
const openable = useOpenable();
const words = (one) => isolateFigures(sentenceOf(one?.said ?? one, locale.value) ?? '');

const chosen = ref(props.now.rows[0].key);
const row = computed(() => props.now.rows.find(({ key }) => key === chosen.value) ?? props.now.rows[0]);
const columnOf = (type, main = null) => props.now.columns.find((one) => one.type === type && (main === null || one.is_main === main));
const NAME = computed(() => columnOf('words', true)?.key);
const STATE = computed(() => columnOf('state')?.key);
const SINCE = computed(() => columnOf('day')?.key);
/** The sentence of why stands under the name; every other column is a fact with its own name. */
const WHY = 'why';
const facts = computed(() => props.now.columns.filter(({ key }) => ![NAME.value, STATE.value, WHY].includes(key)).map((column) => ({
    key: column.key, label: words(column.title),
    value: row.value.cells[column.key] === null || row.value.cells[column.key] === undefined ? null : column.type === 'day' ? formatDate(row.value.cells[column.key], locale.value) : words(row.value.cells[column.key]),
})));
/** How far off a day is, as everywhere. */
const away = (n) => (n === 0 ? t('legal.frame.dueToday') : isolateFigures(tn(n > 0 ? 'legal.frame.dueIn' : 'legal.frame.dueAgo', Math.abs(n), { n: formatNumber(Math.abs(n), { locale: locale.value }) })));
const days = computed(() => props.now.rows.filter(({ cells }) => cells[SINCE.value]).map((one) => ({ key: one.key, name: words(one.cells[NAME.value]), days: daysBetween(today(), one.cells[SINCE.value]) })));

const first = computed(() => props.waits?.rows[0] ?? null);
/** Everything its row says stands with it: how grave, since when, until when. */
const more = computed(() => props.waits.columns.slice(1).map((column) => {
    const cell = first.value.cells[column.key];
    if (cell === null || cell === undefined) return null;

    return `${words(column.title)}: ${column.type === 'day' ? formatDate(cell, locale.value) : words(cell)}`;
}).filter(Boolean).join(t('enterprise.ground.apart')));
</script>

<template>
  <Gripping form="step" :wide="5" :rows="first ? [380, 220] : [440, 132]" class="split" :class="{ 'split--alone': isAlone }">
    <template v-if="!tight && !isAlone" #lead="{ grips }">
      <SplitList v-model="chosen" :now="now" :name="NAME" :state="STATE" :since="SINCE" :grips="grips" />
    </template>
    <template #[record]="{ grips }">
      <Piece as="section" hue="ink" class="split__record" :grips="grips" :cuts="openable(row.link) ? { te: [60, 60] } : {}" aria-live="polite">
        <p class="split__kind"><StatusChip v-if="row.cells[STATE]" :tone="chipOf(row.cells[STATE].tone)" :label="words(row.cells[STATE])" /><DaysAway v-if="SINCE && row.cells[SINCE]" :on="row.cells[SINCE]" /></p>
        <div class="split__under">
          <component :is="record === 'lead' ? 'h2' : 'h3'" id="split-chosen" class="split__title" :dir="runs(words(row.cells[NAME]), locale)"><OpenableName :to="row.link">{{ words(row.cells[NAME]) }}</OpenableName></component>
          <p v-if="row.cells[WHY]" class="split__why">{{ words(row.cells[WHY]) }}</p>
          <dl class="split__facts"><div v-for="fact in facts" :key="fact.key"><dt>{{ fact.label }}</dt><dd>{{ fact.value ?? t('enterprise.ground.notKnown') }}</dd></div></dl>
          <DayLine v-if="days.length > 1" class="split__days" :chosen="row.key" :items="days" :label="words(now.title)" :today="t('range.today')" :write="away" :names="false" :height="112" @choose="chosen = $event" />
        </div>
        <template v-if="openable(row.link)" #cut><RoundWay :to="openable(row.link)" labelledby="split-chosen" /></template>
      </Piece>
    </template>
    <Tile v-if="first" rank="signal" :title="words(waits.title)" :wide="12" :to="first.link">
      <p class="split__waits" :dir="runs(words(first.cells[waits.columns[0].key]), locale)">{{ words(first.cells[waits.columns[0].key]) }}</p>
      <p v-if="more" class="split__says">{{ isolateFigures(more) }}</p>
      <p class="split__says split__foot">{{ words(waits.says) }}</p>
      <DotCount :count="allOf(waits)" class="split__dots" />
    </Tile>
    <Tile v-if="said" :title="words(said.title)" :wide="12" :hue="said.sentences.some(({ tone }) => ['act', 'watch'].includes(tone)) ? 'amber' : 'teal'" :to="said.sentences.find(({ link }) => link)?.link">
      <p v-for="one in said.sentences" :key="one.said.text" class="split__waits" :class="{ 'split__alone': said.sentences.length === 1, 'split__alone--tall': said.sentences.length === 1 && first }"><ToneMark v-if="one.tone" :tone="one.tone" class="split__tone" />{{ words(one.said) }}</p>
    </Tile>
    <SplitList v-if="tight && !isAlone" v-model="chosen" :now="now" :name="NAME" :state="STATE" :since="SINCE" />
  </Gripping>
</template>

<style scoped>
.split__tone { margin-inline-end: var(--space-1); color: inherit; vertical-align: middle; }
.split__says { margin: 0; color: var(--text-2); font-size: var(--type-1); }
.split__record { display: flex; flex-direction: column; padding: 0 var(--space-6) var(--space-5); }
.split__kind { display: flex; align-items: center; gap: var(--space-4); min-block-size: 82px; margin: 0; padding-inline-end: var(--space-8); font-size: var(--type-2); }
.split__under { display: flex; flex: 1 1 auto; flex-direction: column; min-width: 0; padding-inline-start: var(--reach); }
.split__title { margin: 0; font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); overflow-wrap: anywhere; }
.split__why { margin: var(--space-2) 0 0; color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-body); }
.split__facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(108px, 1fr)); gap: var(--space-3) var(--space-4); margin: var(--space-3) 0; }
.split__facts dt { color: var(--text-3); font-size: var(--type-0); }
.split__facts dd { margin: var(--space-1) 0 0; font-size: var(--type-1); font-weight: var(--weight-name); }
.split__days { margin-block-start: auto; }
.split--alone .split__record { min-block-size: clamp(300px, calc(100dvh - 420px), 480px); }
.split--alone .split__under { justify-content: space-evenly; padding-inline-start: 0; }
.split--alone .split__title { max-inline-size: 26ch; text-wrap: balance; }
@media (min-width: 900px) { .split--alone .split__title { font-size: var(--type-6); } }
.split--alone .split__facts { grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); margin-block-start: var(--space-6); }
.split--alone .split__facts dd { font-size: var(--type-2); }
.split__waits { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-body); overflow-wrap: anywhere; }
/* One sentence on a piece of its own is read from afar. */
.split__alone { margin-block-start: auto; font-size: var(--type-4); line-height: var(--leading-head); text-wrap: balance; }
/* Beside what waits it has a tall piece to itself, and fills it. */
@media (min-width: 1200px) { .split__alone--tall { font-size: var(--type-5); } }
.split__foot { margin-block-start: auto; padding-block-start: var(--space-3); }
.split__dots { max-inline-size: 220px; margin-block-start: var(--space-2); }
</style>
