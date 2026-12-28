<script setup>
/*
 * One card of the control tower, and the same card where another part of the center gives a summary:
 * what it is about, how it stands, the figure or the count, and the way to where it is worked on.
 * One that has nothing to say yet says that, and is no good news.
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

const props = defineProps({
    /** `{ key, title, state, said, figure, count, as_of, coverage, link }`. */
    card: { type: Object, required: true },
});

const TONES = { good: 'positive', watch: 'warning', act: 'danger', unknown: 'neutral' };
const { t, locale } = useI18n();
const opens = useOpenable();
const to = computed(() => opens(props.card.link ?? null));
/** Of what is not known a count of nought was never counted. */
const holds = computed(() => Boolean(props.card.figure) || Boolean(props.card.count) || (props.card.count === 0 && props.card.state !== 'unknown'));
</script>

<template>
  <article class="tower">
    <header>
      <h3><router-link v-if="to" :to="to">{{ sentenceOf(card.title, locale) }}</router-link><template v-else>{{ sentenceOf(card.title, locale) }}</template></h3>
      <StatusChip v-if="TONES[card.state]" :tone="TONES[card.state]" :label="t(`strategy.parts.tower.${card.state}`)" />
    </header>
    <FactValue v-if="holds" class="tower__figure" :fact="{ figure: card.figure, count: card.count }" />
    <SaidLines :said="card.said" />
    <footer v-if="card.as_of || (card.coverage !== null && card.coverage !== undefined)">
      <CoverageNote v-if="card.coverage !== null && card.coverage !== undefined" :percent="card.coverage" plain />
      <FreshNote v-if="card.as_of" :as-of="card.as_of" />
    </footer>
  </article>
</template>

<style scoped>
.tower { position: relative; display: grid; align-content: start; gap: var(--space-2); min-width: 0; padding: var(--space-4) var(--space-4); background: var(--surface); border-radius: var(--radius-lg); }
.tower header { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: var(--space-2) var(--space-3); }
.tower h3 { flex: 1 1 8rem; margin: 0; font-size: var(--type-2); line-height: var(--leading-body); font-weight: 500; color: var(--text); }
.tower h3 a { color: inherit; }
/* The whole card is the way in, and its name is what a keyboard and a screen reader find. */
.tower h3 a::after { content: ''; position: absolute; inset: 0; border-radius: inherit; }
.tower h3 a:focus-visible { outline: none; }
.tower:has(h3 a:focus-visible) { outline: 2px solid var(--signal-ink); outline-offset: 2px; }
.tower:has(h3 a:hover) { background: var(--up); }
.tower__figure :deep(.fact__value) { font-size: var(--type-4); line-height: var(--leading-head); font-weight: 500; }
.tower footer { display: grid; gap: var(--space-1); }
</style>
