<script setup>
/*
 * A row of figures, the most telling first and the largest. Each says what it was before and whether that is good
 * news, where the server knows which way is better.
 */
import { computed } from 'vue';
import ChangeBadge from '../../ChangeBadge.vue';
import OpenableName from '../../OpenableName.vue';
import Sparkline from '../../Sparkline.vue';
import ViewFigure from '../ViewFigure.vue';
import WhyMissing from '../WhyMissing.vue';
import { isolateFigures } from '../../figureText.js';
import { figureColumns } from '../../../lib/figureNotes.js';
import { isAvailable, isRange } from '../../../lib/metric.js';
import { isWelcome, longestPiece, written } from '../../../lib/enterprise/figures.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ block: { type: Object, required: true } });
const { t, tn, locale } = useI18n();

const reader = computed(() => ({ t, tn, locale: locale.value }));
const tiles = computed(() => props.block.tiles.map((tile, at) => ({
    ...tile,
    signs: longestPiece(tile.value, reader.value),
    label: sentenceOf(tile.title, locale.value),
    note: sentenceOf(tile.says, locale.value),
    isLead: at === 0 && props.block.tiles.length > 2,
    isNone: !isAvailable(tile.value) && !isRange(tile.value),
    before: isAvailable(tile.before) ? t('enterprise.ground.before', { value: written(tile.before, reader.value) }) : null,
    /** A movement can be an amount or a number of things as well as a share. */
    moved: isAvailable(tile.change) ? written(tile.change, reader.value, { signed: true }) : null,
    welcome: isWelcome(tile.change, tile.is_more_better),
    hasCourse: tile.course.filter((value) => value !== null).length > 1,
})));
/** The rest stands in even rows beside the first, which takes the room of two. */
const columns = computed(() => figureColumns(tiles.value.length + (tiles.value[0]?.isLead ? 1 : 0)));
/** A number is never broken: a tile is at least as wide as the longest of those beside each other. The first has a row or two places. */
const widest = computed(() => Math.max(0, ...tiles.value.filter(({ isLead }) => !isLead).map(({ signs }) => signs)));
</script>

<template>
  <div class="tiles">
    <dl class="tiles__all" :style="{ '--columns': columns, '--widest': widest }">
      <div v-for="tile in tiles" :key="tile.key" class="tile" :class="{ 'tile--lead': tile.isLead, 'tile--leads': tile.link }">
        <dt class="tile__label"><OpenableName :to="tile.link" class="tile__link">{{ tile.label }}</OpenableName></dt>
        <dd class="tile__value" :class="{ 'tile__value--none': tile.isNone }" :style="{ '--signs': Math.max(1, tile.signs) }"><ViewFigure :metric="tile.value" /></dd>
        <dd v-if="tile.before || tile.moved" class="tile__before">
          <ChangeBadge v-if="tile.moved" :percent="tile.change" :said="tile.moved" :favourable="tile.welcome" :unjudged="tile.welcome === null" />
          <span v-if="tile.before" class="figures">{{ tile.before }}</span>
        </dd>
        <dd v-if="tile.note" class="tile__note">{{ isolateFigures(tile.note) }}</dd>
        <dd v-if="tile.hasCourse" class="tile__course"><Sparkline :values="tile.course" :width="120" :height="28" :label="t('enterprise.ground.course', { title: tile.label })" /></dd>
      </div>
    </dl>
    <WhyMissing class="tiles__why" :figures="tiles.map(({ label, value }) => ({ label, metric: value }))" />
  </div>
</template>

<style scoped>
.tiles { container-type: inline-size; overflow: hidden; background: var(--surface); border-radius: var(--radius-lg); }
/* Two beside each other as long as the letters and the longest number leave room, else one below the other. */
.tiles__all {
    --least: calc(var(--widest) * 0.7rem + 34px);
    display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, max(9rem, 34%, var(--least))), 1fr)); margin: 0;
}
.tile { position: relative; min-width: 0; margin-block-start: -1px; margin-inline-start: -1px; padding: var(--space-4) var(--space-4); border-block-start: 1px solid var(--border); border-inline-start: 1px solid var(--border); }
.tile--lead { grid-column: 1 / -1; }
.tile__label { font-size: var(--type-1); line-height: var(--leading-head); font-weight: 500; color: var(--text-muted); }
.tile__link { color: inherit; text-decoration: none; }
a.tile__link::after { content: ''; position: absolute; inset: 0; }
a.tile__link:focus-visible { outline: none; }
a.tile__link:focus-visible::after { outline: 2px solid var(--signal-ink); outline-offset: -3px; border-radius: var(--radius-sm); }
.tile--leads:has(a:hover) { background: var(--surface-sunken); }
.tile__value {
    --fits: calc((100cqi - 34px) / (var(--signs) * 0.62));
    margin: var(--space-1) 0 0; font-size: min(var(--type-3), var(--fits)); line-height: var(--leading-body); font-weight: 500; color: var(--text); font-variant-numeric: tabular-nums; overflow-wrap: normal;
}
.tile--lead .tile__value { font-size: min(var(--type-5), 12cqi, var(--fits)); line-height: var(--leading-head); }
.tile .tile__value--none { font-size: var(--type-1); line-height: var(--leading-read); font-weight: 500; color: var(--text-muted); }
.tile__before { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.tile__note { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.tile__course { margin: var(--space-2) 0 0; line-height: 0; }
.tiles__why { padding: var(--space-3) var(--space-4); background: var(--surface-sunken); border-block-start: 1px solid var(--border); }

@container (max-width: 37.99rem) {
    .tile:last-child:nth-child(odd):not(:first-child) { grid-column: 1 / -1; }
    .tile--lead ~ .tile:last-child:nth-child(odd) { grid-column: auto; }
    .tile--lead ~ .tile:last-child:nth-child(even) { grid-column: 1 / -1; }
}
@container (min-width: 38rem) {
    .tiles__all { grid-template-columns: repeat(auto-fit, minmax(max(calc(100% / var(--columns) - 1px), var(--least)), 1fr)); }
    .tile--lead { grid-column: span 2; }
}
</style>
