<script setup>
/*
 * One matter of the control tower, and the same where another part of the center gives a summary: what it is about, the
 * figure or the count, how it stands, and the way to where it is worked on. It is a line of the panel it stands in and has
 * no ground of its own; how it stands is said only where somebody should look, so one that is well is quiet. One that has
 * nothing to say yet says that, and is no good news.
 */
import { computed } from 'vue';
import CoverageNote from './CoverageNote.vue';
import FactValue from './FactValue.vue';
import FreshNote from './FreshNote.vue';
import SaidLines from './SaidLines.vue';
import StatusChip from '../StatusChip.vue';
import { sentenceOf } from '../../lib/strategy/words.js';
import { useI18n } from '../../i18n/index.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { useUsual } from '../../composables/useUsual.js';

const props = defineProps({
    /** `{ key, title, state, said, figure, count, as_of, coverage, link }`. */
    card: { type: Object, required: true },
    /** What presses first in its panel: its figure is set large. */
    first: { type: Boolean, default: false },
});

const TONES = { watch: 'warning', act: 'danger' };
const { t, locale } = useI18n();
const opens = useOpenable();
const to = computed(() => opens(props.card.link ?? null));
/** Of what is not known a count of nought was never counted. */
const holds = computed(() => Boolean(props.card.figure) || Boolean(props.card.count) || (props.card.count === 0 && props.card.state !== 'unknown'));
const usual = useUsual();
/** Said where some of it is missing. That all is known goes without saying, but not for whoever only hears it. */
const isWhole = computed(() => Number(props.card.coverage ?? 0) >= 100);
</script>

<template>
  <article class="tower" :class="{ 'tower--first': first, 'tower--opens': to }">
    <header>
      <h3><router-link v-if="to" :to="to">{{ sentenceOf(card.title, locale) }}</router-link><template v-else>{{ sentenceOf(card.title, locale) }}</template></h3>
      <StatusChip v-if="TONES[card.state]" :tone="TONES[card.state]" :label="t(`strategy.parts.tower.${card.state}`)" />
      <span v-else-if="['good', 'unknown'].includes(card.state)" class="tower__quiet">{{ t(`strategy.parts.tower.${card.state}`) }}</span>
    </header>
    <FactValue v-if="holds" class="tower__figure" :fact="{ figure: card.figure, count: card.count }" />
    <SaidLines :said="card.said" />
    <footer v-if="card.as_of || (card.coverage !== null && card.coverage !== undefined)">
      <CoverageNote v-if="card.coverage !== null && card.coverage !== undefined" :class="{ 'sr-only': isWhole }" :percent="card.coverage" plain />
      <FreshNote v-if="card.as_of" :class="{ 'sr-only': card.as_of === usual.as_of }" :as-of="card.as_of" />
    </footer>
  </article>
</template>

<style scoped>
.tower { position: relative; display: grid; grid-template-columns: minmax(0, 1fr) auto; align-content: start; gap: var(--space-1) var(--space-4); min-width: 0; }
.tower header { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-3); min-width: 0; }
.tower h3 { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); font-weight: 400; color: var(--text); }
.tower h3 a { color: inherit; text-decoration: none; }
.tower > :deep(.said), .tower footer { grid-column: 1 / -1; }
/* All of it is the way in, and its name is what a keyboard and a screen reader find. Under the hand it stands on a ground. */
.tower--opens { isolation: isolate; }
.tower h3 a::after { content: ''; position: absolute; inset: calc(-1 * var(--space-2)) calc(-1 * var(--space-3)); z-index: -1; border-radius: var(--corner-inner); }
.tower h3 a:focus-visible { outline: none; }
.tower h3 a:focus-visible::after { outline: 2px solid var(--signal-ink); outline-offset: -2px; }
.tower h3 a:hover::after { background: var(--up); }
.tower__quiet { font-size: var(--type-1); color: var(--text-3); }
/* The figure keeps the end of the line, where the figures of the others stand under it. */
.tower__figure { justify-self: end; text-align: end; }
.tower__figure :deep(.fact__value) { font-size: var(--type-3); line-height: var(--leading-head); font-weight: 400; }
.tower footer { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); }
.tower footer :deep(p), .tower footer :deep(.fresh) { color: var(--text-3); }
.tower--first { grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.tower--first .tower__figure { justify-self: start; text-align: start; }
.tower--first .tower__figure :deep(.fact__value) { font-size: var(--type-6); line-height: var(--leading-tight); font-weight: 300; }
</style>
