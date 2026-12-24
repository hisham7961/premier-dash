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
const holds = computed(() => Boolean(props.card.figure) || (props.card.count !== null && props.card.count !== undefined));
</script>

<template>
  <article class="tower" :class="{ 'tower--act': card.state === 'act' }">
    <header>
      <h3><router-link v-if="to" :to="to">{{ sentenceOf(card.title, locale) }}</router-link><template v-else>{{ sentenceOf(card.title, locale) }}</template></h3>
      <StatusChip v-if="TONES[card.state]" :tone="TONES[card.state]" :label="t(`strategy.parts.tower.${card.state}`)" />
    </header>
    <FactValue v-if="holds" class="tower__figure" :fact="{ figure: card.figure, count: card.count }" />
    <SaidLines :said="card.said" />
    <footer v-if="card.as_of || (card.coverage !== null && card.coverage !== undefined)">
      <CoverageNote v-if="card.coverage !== null && card.coverage !== undefined" :percent="card.coverage" />
      <FreshNote v-if="card.as_of" :as-of="card.as_of" />
    </footer>
  </article>
</template>

<style scoped>
.tower { position: relative; display: grid; align-content: start; gap: 8px; min-width: 0; padding: 16px 18px; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
/* A shape beside the word: what has to be acted on is found without its colour. */
.tower--act { border-inline-start: 4px solid var(--danger); }
.tower header { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: 6px 12px; }
.tower h3 { flex: 1 1 8rem; margin: 0; font-size: 14.5px; line-height: 1.6; font-weight: 600; color: var(--text); }
.tower h3 a { color: inherit; }
/* The whole card is the way in, and its name is what a keyboard and a screen reader find. */
.tower h3 a::after { content: ''; position: absolute; inset: 0; border-radius: inherit; }
.tower h3 a:focus-visible { outline: none; }
.tower:has(h3 a:focus-visible) { outline: 2px solid var(--brand-500); outline-offset: 2px; }
.tower:has(h3 a:hover) { border-color: var(--border-strong); }
.tower__figure :deep(.fact__value) { font-size: 22px; line-height: 1.4; font-weight: 700; }
.tower footer { display: grid; gap: 4px; }
</style>
