<script setup>
/* The names of what wants a hand, one of them in hand: the arrows go along it as along any choice of one. */
import DaysAway from '../legal/DaysAway.vue';
import StatusChip from '../StatusChip.vue';
import Tile from '../layout/Tile.vue';
import { isolateFigures } from '../figureText.js';
import { runs } from '../../lib/bilingual.js';
import { chipOf } from '../../lib/enterprise/tones.js';
import { sentenceOf } from '../../lib/strategy/words.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** A block of the kind `table`, and which of its columns are the name and the state. */
    now: { type: Object, required: true },
    name: { type: String, required: true },
    state: { type: String, default: null },
    /** The column of the day it began: how long ago that is stands under the name. */
    since: { type: String, default: null },
    grips: { type: Object, default: () => ({}) },
});
const chosen = defineModel({ type: String, required: true });
const { locale } = useI18n();
const words = (one) => isolateFigures(sentenceOf(one?.said ?? one, locale.value) ?? '');

function along(event) {
    const step = { ArrowDown: 1, ArrowUp: -1 }[event.key];
    if (!step) return;
    event.preventDefault();
    const at = props.now.rows.findIndex(({ key }) => key === chosen.value), next = props.now.rows[(at + step + props.now.rows.length) % props.now.rows.length];
    chosen.value = next.key;
    event.currentTarget.querySelector(`[data-key="${CSS.escape(next.key)}"]`)?.focus();
}
</script>

<template>
  <Tile :title="words(now.title)" :wide="12" :grips="grips">
    <p class="list__says">{{ words(now.says) }}</p>
    <div class="list" role="radiogroup" :aria-label="words(now.title)" @keydown="along">
      <button v-for="one in now.rows" :key="one.key" type="button" role="radio" class="list__one" :data-key="one.key" :aria-checked="one.key === chosen ? 'true' : 'false'" :tabindex="one.key === chosen ? 0 : -1" @click="chosen = one.key">
        <span class="list__name" :dir="runs(words(one.cells[name]), locale)">{{ words(one.cells[name]) }}<DaysAway v-if="since && one.cells[since]" :on="one.cells[since]" class="list__since" /></span>
        <StatusChip v-if="one.cells[state]" class="list__state" :tone="chipOf(one.cells[state].tone)" :label="words(one.cells[state])" />
      </button>
    </div>
  </Tile>
</template>

<style scoped>
.list__says { margin: 0; color: var(--text-2); font-size: var(--type-1); }
.list { display: flex; flex: 1 1 auto; flex-direction: column; gap: var(--space-1); margin: var(--space-3) calc(-1 * var(--space-3)) 0; }
.list__one { display: flex; flex: 1 1 auto; align-items: center; justify-content: space-between; gap: var(--space-3); min-block-size: 58px; padding: var(--space-2) var(--space-3); border: 0; border-radius: var(--corner-inner); background: none; color: var(--text); font: inherit; font-size: var(--type-1); text-align: start; cursor: pointer; transition: background-color var(--time-quick) var(--spring); }
.list__one:hover { background: var(--up); }
.list__one[aria-checked='true'] { background: var(--bone); color: var(--on-bone); }
.list__one[aria-checked='true'] .list__name { font-weight: var(--weight-name); }
.list__one[aria-checked='true'] :deep(.list__state), .list__one[aria-checked='true'] :deep(.list__state *) { color: inherit; }
.list__name { min-width: 0; line-height: var(--leading-body); overflow-wrap: anywhere; }
.list__one .list__since { display: block; color: var(--text-3); font-size: var(--type-0); font-weight: var(--weight-text); }
.list__one[aria-checked='true'] .list__since { color: inherit; }
.list__state { flex: none; }
</style>
