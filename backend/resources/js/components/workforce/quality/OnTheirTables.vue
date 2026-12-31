<script setup>
/* What lies with each AI employee now: a piece for each open task, coral where late, hatched where a review holds it. It is no measure, so it stands apart from them. */
import { computed } from 'vue';
import Tile from '../../layout/Tile.vue';
import WhoFace from '../shared/WhoFace.vue';
import { inLocale, inOneLine } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The lines of `GET performance`. */
    staff: { type: Array, required: true },
    grips: { type: Object, default: () => ({}) },
});

const { tn, t, locale } = useI18n();
const word = (key, n) => tn(`workforce.quality.measures.${key}`, n);
/** More than these are said and not drawn one by one. */
const MOST = 12;
const lines = computed(() => props.staff.filter(({ load }) => load.open > 0).map(({ who, load: { open, late, in_review: review, stuck } }) => ({
    who, pieces: Array.from({ length: Math.min(MOST, open) }, (_, n) => (n < late ? 'late' : n < late + stuck ? 'stuck' : n >= Math.min(MOST, open) - review ? 'review' : 'open')),
    says: inOneLine([word('open', open), late > 0 ? word('late', late) : null, review > 0 ? word('inReview', review) : null, stuck > 0 ? word('stuck', stuck) : null], locale.value),
})));
const free = computed(() => props.staff.filter(({ load }) => load.open === 0).map(({ who }) => inLocale(who, 'name', locale.value)));
</script>

<template>
  <Tile hue="sky" :title="t('workforce.quality.performance.tables')" :grips="grips">
    <ul class="tables">
      <li v-for="line in lines" :key="line.who.id">
        <WhoFace :who="line.who" :size="32" />
        <div><p><b><bdi>{{ inLocale(line.who, 'name', locale) }}</bdi></b> <span>{{ isolateFigures(line.says) }}</span></p><span class="tables__pieces" aria-hidden="true"><i v-for="(piece, n) in line.pieces" :key="n" :class="`is-${piece}`" /></span></div>
      </li>
    </ul>
    <p v-if="free.length > 0" class="tables__free">{{ t('workforce.quality.performance.free', { names: inOneLine(free, locale) }) }}</p>
  </Tile>
</template>

<style scoped>
.tables { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 200px), 1fr)); flex: 1 1 auto; align-content: space-between; column-gap: var(--space-5); row-gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.tables li { display: grid; grid-template-columns: auto minmax(0, 1fr); align-items: center; gap: var(--space-3); }
.tables p, .tables__free { margin: 0 0 var(--space-1); font-size: var(--type-1); line-height: var(--leading-head); }
.tables b { font-weight: var(--weight-name); }
.tables__pieces { display: flex; gap: var(--space-1); }
.tables__pieces i { flex: 0 1 28px; block-size: 10px; border: 1.5px solid var(--on); border-radius: var(--corner-pill); }
.tables__pieces .is-late { border-color: var(--on); background: var(--on); }
.tables__pieces .is-stuck { background: var(--on); opacity: 0.6; }
.tables__pieces .is-review { background: repeating-linear-gradient(135deg, var(--on) 0 2px, transparent 2px 5px); }
.tables__free { margin: var(--space-5) 0 0; }
</style>
