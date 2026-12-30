<script setup>
/*
 * Everybody in view, stood up by how they stand: a pile of faces for each standing on a foot of its colour, so that the eye
 * sees how many there are and who. Pressed, the list under it holds only those. On a phone the piles lie on their side.
 */
import { computed } from 'vue';
import FigureText from '../../ui/FigureText.vue';
import MarkSign from '../../office/MarkSign.vue';
import StandingLegend from './StandingLegend.vue';
import Tile from '../../layout/Tile.vue';
import WhoFace from '../shared/WhoFace.vue';
import { standingsOf, whoIs } from '../../../lib/workforce/office.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    figures: { type: Array, required: true },
    /** The key of the standing the list is narrowed to. */
    open: { type: String, default: null },
    /** How many of them are at work, in the words of the page. */
    now: { type: String, default: null },
    grips: { type: Object, default: () => ({}) },
});
defineEmits(['open']);

const { t } = useI18n();
const word = (key) => t(`workforce.office.${key}`);
/** No pile is drawn higher than this; its number says how many there are. */
const MOST = 12;
const piles = computed(() => standingsOf(props.figures).map((one) => ({ ...one, who: props.figures.filter(({ state }) => one.states.includes(state)).slice(0, MOST).map(whoIs) })));
</script>

<template>
  <Tile rank="lead" :title="word('counts.label')" :wide="12" :grips="grips">
    <template #acts><StandingLegend /></template>
    <div class="roll">
      <p v-if="now" class="roll__now">{{ now }}</p>
      <ul class="roll__piles">
        <li v-for="one in piles" :key="one.key" class="roll__pile">
          <button type="button" class="roll__one" :class="[`roll__one--${one.sign}`, { 'is-none': one.count === 0 }]" :aria-expanded="open === one.key" :disabled="one.count === 0" @click="$emit('open', open === one.key ? null : one.key)">
            <span class="roll__faces" aria-hidden="true"><WhoFace v-for="who in one.who" :key="who.id" :who="who" :size="40" /></span>
            <span class="roll__foot" aria-hidden="true" />
            <span class="roll__name"><MarkSign :sign="one.sign" :size="16" />{{ word(`standings.${one.key}`) }}</span>{{ ' ' }}<strong><FigureText :value="one.count" kind="count" /></strong>
          </button>
        </li>
      </ul>
    </div>
  </Tile>
</template>

<style scoped>
.roll { --hq-ink: var(--text); --hq-muted: var(--text-3); --hq-tint: var(--rest); display: flex; flex-direction: column; gap: var(--space-4); block-size: 100%; }
.roll__now { max-inline-size: 60%; margin: 0; font-size: var(--type-5); line-height: var(--leading-head); font-weight: var(--weight-lead); }
.roll__piles { display: grid; grid-auto-flow: column; grid-auto-columns: minmax(0, 1fr); grid-template-rows: 1fr auto auto auto; flex: 1; gap: 0 var(--space-1); margin: 0; padding: 0; list-style: none; }
.roll__pile { display: grid; grid-row: 1 / -1; grid-template-rows: subgrid; }
.roll__one { --foot: var(--text-3); display: grid; grid-row: 1 / -1; grid-template-rows: subgrid; align-items: start; inline-size: 100%; padding: var(--space-2); border: 0; border-radius: var(--corner-inner); background: none; color: var(--text); font: inherit; text-align: start; cursor: pointer; }
.roll__one--busy, .roll__one--done { --foot: var(--good); }
.roll__one--review { --foot: var(--sky, var(--accent)); }
.roll__one--waits { --foot: var(--watch); }
.roll__one--failed { --foot: var(--critical); }
.roll__one:hover:not(:disabled), .roll__one[aria-expanded='true'] { background: var(--rest); }
.roll__one:focus-visible { outline: 2px solid currentColor; outline-offset: 1px; }
.roll__one:disabled { color: var(--text-3); cursor: default; }
.roll__faces { display: flex; flex-wrap: wrap-reverse; align-content: flex-start; align-self: end; gap: var(--space-1); min-block-size: 44px; }
.roll__foot { block-size: var(--space-1); margin-block: var(--space-2); border-radius: var(--corner-pill); background: var(--foot); }
.is-none .roll__foot { background: var(--line); }
.roll__one strong { grid-row: 3; font-size: var(--type-6); line-height: var(--leading-tight); font-weight: var(--weight-lead); }
.is-none strong { font-weight: var(--weight-text); }
.roll__name { grid-row: 4; display: flex; align-items: flex-start; gap: var(--space-1); font-size: var(--type-1); line-height: var(--leading-head); font-weight: var(--weight-name); }
@media (max-width: 999px) {
    .roll__now { max-inline-size: none; }
    .roll__piles { grid-auto-flow: row; grid-template-rows: none; gap: var(--space-1); }
    .roll__pile { grid-row: auto; grid-template-rows: none; }
    .roll__one { grid-row: auto; grid-template: auto auto / minmax(0, 1fr) auto; align-items: center; gap: var(--space-2) var(--space-3); min-block-size: 48px; padding: var(--space-2) var(--space-3); }
    .roll__one strong { grid-area: 1 / 2; font-size: var(--type-5); }
    .roll__name { grid-area: 1 / 1; align-items: center; gap: var(--space-2); font-size: var(--type-2); }
    .roll__faces { grid-area: 2 / 1 / 3 / 3; flex-wrap: wrap; min-block-size: 0; }
    .roll__foot, .is-none .roll__faces { display: none; }
}
</style>
