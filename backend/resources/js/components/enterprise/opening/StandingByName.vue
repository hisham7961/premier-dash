<script setup>
/*
 * How things stand, where they are few enough to be called by their names: each is a stone in the colour of its state, and the states
 * stand beside each other with the one that wants somebody first. What nobody knows is hatched. A share would say that one in six is
 * down; this says which.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import { formatNumber } from '../../../lib/format.js';
import { isolate, isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { TONES } from '../../../lib/enterprise/tones.js';
import { useI18n } from '../../../i18n/index.js';
import UiIcon from '../../UiIcon.vue';

const props = defineProps({
    /** `{ key, title, tone, rows: [{ key, title, link, place }] }`, as `composed` found them. */
    stands: { type: Array, required: true },
    label: { type: String, required: true },
});
const { t, locale } = useI18n();
const HUES = { act: 'coral', watch: 'amber', good: 'teal', unknown: 'graphite' };
const ORDER = ['act', 'watch', 'good', null, 'unknown'];
const groups = computed(() => [...props.stands].sort((one, other) => ORDER.indexOf(one.tone ?? null) - ORDER.indexOf(other.tone ?? null)));
const words = (one) => sentenceOf(one?.said ?? one, locale.value);
const nameOf = ({ title, place }) => (place ? t('enterprise.ground.ofSeveral', { name: words(title), n: isolate(formatNumber(place.n, { locale: locale.value })), of: isolate(formatNumber(place.of, { locale: locale.value })) }) : words(title));
</script>

<template>
  <ul class="standing" :aria-label="label">
    <li v-for="one in groups" :key="one.key" class="standing__state" :class="`hue-${HUES[one.tone] ?? 'sky'}`" :style="{ flexGrow: Math.max(1, Math.ceil(one.rows.length / 2)), '--stone': `var(--${HUES[one.tone] ?? 'sky'}-fill)`, '--on': `var(--${HUES[one.tone] ?? 'sky'}-on)` }">
      <p class="standing__head"><UiIcon v-if="TONES[one.tone]" :name="TONES[one.tone].mark" :size="14" />{{ isolateFigures(words(one.title)) }}<b class="num">{{ formatNumber(one.rows.length, { locale }) }}</b></p>
      <ul class="standing__all">
        <li v-for="row in one.rows" :key="row.key" class="standing__one" :class="{ 'standing__one--unknown': one.tone === 'unknown' }"><OpenableName :to="row.link"><bdi>{{ nameOf(row) }}</bdi></OpenableName></li>
      </ul>
    </li>
  </ul>
</template>

<style scoped>
.standing, .standing__all { margin: 0; padding: 0; list-style: none; }
.standing { display: flex; flex-wrap: wrap; gap: var(--space-4) var(--space-3); container-type: inline-size; }
.standing__state { display: flex; flex: 1 1 200px; flex-direction: column; gap: var(--space-2); min-inline-size: 0; }
.standing__head { display: flex; align-items: center; gap: var(--space-2); margin: 0; color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-head); }
.standing__head svg { flex: none; color: var(--ink); }
.standing__head b { color: var(--text); font-weight: var(--weight-figure); }
.standing__all { display: grid; flex: 1 1 auto; grid-template-columns: repeat(auto-fit, minmax(min(100%, 190px), 1fr)); grid-auto-rows: minmax(64px, 1fr); gap: var(--space-1); max-block-size: 320px; }
.standing__one { display: flex; align-items: flex-end; padding: var(--space-3) var(--space-4); border-radius: var(--corner-inner); background: var(--stone); color: var(--on); font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.standing__one :deep(a) { color: inherit; }
/* Nobody looks at it: no colour of a state, and its name stands on a plate clear of the hatching. */
.standing__one--unknown { background: repeating-linear-gradient(115deg, var(--rest-lit) 0 2px, transparent 2px 8px); box-shadow: inset 0 0 0 1.5px var(--rest-lit); color: var(--text); }
.standing__one--unknown > :deep(*) { padding: 0 var(--space-2); margin-inline-start: calc(-1 * var(--space-2)); border-radius: var(--corner-mark); background: var(--fill-b); }
/* In a hand two stand beside each other. */
@container (max-width: 420px) { .standing__one:last-child:nth-child(odd) { grid-column: 1 / -1; } .standing__all { grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); grid-auto-rows: minmax(56px, 1fr); } .standing__one { padding: var(--space-2) var(--space-3); font-size: var(--type-1); } }
</style>
