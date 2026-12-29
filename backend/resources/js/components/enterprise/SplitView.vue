<script setup>
/*
 * What wants a hand, as a list beside the one that is read: names on the one side, and everything the server says of the chosen one on
 * the other, large, over the days each of them has been open. What waits for a decision and what is said of the sources stand under it.
 *
 * It says nothing the table of the same block does not, and is drawn only where there is room for two; elsewhere the table stands.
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
import StatusChip from '../StatusChip.vue';
import Tile from '../layout/Tile.vue';
import { isolateFigures } from '../figureText.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { chipOf } from '../../lib/enterprise/tones.js';
import { formatDate } from '../../lib/format.js';
import { daysBetween } from '../../lib/legalDuty.js';
import { today } from '../../lib/legalRisk.js';
import { sentenceOf } from '../../lib/strategy/words.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    now: { type: Object, required: true },
    waits: { type: Object, default: null },
    said: { type: Object, default: null },
});
const { t, locale } = useI18n();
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
const days = computed(() => props.now.rows.filter(({ cells }) => cells[SINCE.value]).map((one) => ({ key: one.key, name: words(one.cells[NAME.value]), days: daysBetween(today(), one.cells[SINCE.value]) })));

/** Arrows go along the list, as they do along any choice of one. */
function along(event) {
    const step = { ArrowDown: 1, ArrowUp: -1 }[event.key];
    if (!step) return;
    event.preventDefault();
    const at = props.now.rows.findIndex(({ key }) => key === chosen.value), next = props.now.rows[(at + step + props.now.rows.length) % props.now.rows.length];
    chosen.value = next.key;
    event.currentTarget.querySelector(`[data-key="${CSS.escape(next.key)}"]`)?.focus();
}
const first = computed(() => props.waits?.rows[0] ?? null);
</script>

<template>
  <Gripping form="step" :wide="5" :rows="[396, 190]" class="split">
    <template #lead="{ grips }">
      <Tile :title="words(now.title)" :wide="12" :grips="grips">
        <p class="split__says">{{ words(now.says) }}</p>
        <div class="split__list" role="radiogroup" :aria-label="words(now.title)" @keydown="along">
          <button v-for="one in now.rows" :key="one.key" type="button" role="radio" class="split__one" :data-key="one.key" :aria-checked="one.key === chosen ? 'true' : 'false'" :tabindex="one.key === chosen ? 0 : -1" @click="chosen = one.key">
            <span class="split__name" dir="auto">{{ words(one.cells[NAME]) }}</span>
            <StatusChip v-if="one.cells[STATE]" class="split__state" :tone="chipOf(one.cells[STATE].tone)" :label="words(one.cells[STATE])" />
          </button>
        </div>
      </Tile>
    </template>
    <template #beside="{ grips }">
      <Piece as="section" hue="ink" class="split__record" :grips="grips" :cuts="openable(row.link) ? { te: [60, 60] } : {}" aria-live="polite">
        <p class="split__kind"><StatusChip v-if="row.cells[STATE]" :tone="chipOf(row.cells[STATE].tone)" :label="words(row.cells[STATE])" /><DaysAway v-if="SINCE && row.cells[SINCE]" :on="row.cells[SINCE]" /></p>
        <div class="split__under">
          <h3 id="split-chosen" class="split__title" dir="auto"><OpenableName :to="row.link">{{ words(row.cells[NAME]) }}</OpenableName></h3>
          <p v-if="row.cells[WHY]" class="split__why">{{ words(row.cells[WHY]) }}</p>
          <dl class="split__facts"><div v-for="fact in facts" :key="fact.key"><dt>{{ fact.label }}</dt><dd>{{ fact.value ?? t('enterprise.ground.notKnown') }}</dd></div></dl>
          <DayLine v-if="days.length > 1" class="split__days" :near="row.key" :items="days" :label="words(now.title)" :today="t('range.today')" :names="false" :height="84" @choose="chosen = $event" />
        </div>
        <template v-if="openable(row.link)" #cut><RoundWay :to="openable(row.link)" labelledby="split-chosen" /></template>
      </Piece>
    </template>
    <Tile v-if="first" rank="signal" :title="words(waits.title)" :wide="12" :to="first.link">
      <p class="split__waits" dir="auto">{{ words(first.cells[waits.columns[0].key]) }}</p>
      <p class="split__says split__foot">{{ words(waits.says) }}</p>
      <DotCount :count="waits.all" :across="12" class="split__dots" />
    </Tile>
    <Tile v-if="said" :title="words(said.title)" :wide="12" :hue="said.sentences.some(({ tone }) => ['act', 'watch'].includes(tone)) ? 'amber' : 'teal'" :to="said.sentences.find(({ link }) => link)?.link">
      <p v-for="one in said.sentences" :key="one.said.text" class="split__waits">{{ words(one.said) }}</p>
    </Tile>
  </Gripping>
</template>

<style scoped>
.split__says { margin: 0; color: var(--text-2); font-size: var(--type-1); }
.split__list { display: flex; flex: 1 1 auto; flex-direction: column; gap: var(--space-1); margin: var(--space-3) calc(-1 * var(--space-3)) 0; }
.split__one { display: flex; flex: 0 0 auto; align-items: center; justify-content: space-between; gap: var(--space-3); min-block-size: 58px; padding: var(--space-2) var(--space-3); border: 0; border-radius: var(--corner-inner); background: none; color: var(--text); font: inherit; font-size: var(--type-1); text-align: start; cursor: pointer; transition: background-color var(--time-quick) var(--spring); }
.split__one:hover { background: var(--up); }
.split__one[aria-checked='true'] { background: var(--bone); color: var(--on-bone); }
.split__one[aria-checked='true'] .split__name { font-weight: var(--weight-name); }
.split__one[aria-checked='true'] :deep(.split__state), .split__one[aria-checked='true'] :deep(.split__state *) { color: inherit; }
.split__name { display: -webkit-box; overflow: hidden; line-height: var(--leading-body); -webkit-box-orient: vertical; -webkit-line-clamp: 2; }
.split__state { flex: none; }
.split__record { display: flex; flex-direction: column; padding: 0 var(--space-6) var(--space-5); }
.split__kind { display: flex; align-items: center; gap: var(--space-4); min-block-size: 82px; margin: 0; padding-inline-end: var(--space-8); font-size: var(--type-2); }
.split__under { display: flex; flex: 1 1 auto; flex-direction: column; min-width: 0; padding-inline-start: var(--reach); }
.split__title { margin: 0; font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); overflow-wrap: anywhere; }
.split__why { margin: var(--space-2) 0 0; color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-body); }
.split__facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(108px, 1fr)); gap: var(--space-3) var(--space-4); margin: var(--space-4) 0; }
.split__facts dt { color: var(--text-3); font-size: var(--type-0); }
.split__facts dd { margin: var(--space-1) 0 0; font-size: var(--type-1); font-weight: var(--weight-name); }
.split__days { margin-block-start: auto; }
.split__waits { display: -webkit-box; overflow: hidden; margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-body); -webkit-box-orient: vertical; -webkit-line-clamp: 3; }
.split__foot { margin-block-start: auto; padding-block-start: var(--space-3); }
.split__dots { max-inline-size: 220px; margin-block-start: var(--space-2); }
</style>
