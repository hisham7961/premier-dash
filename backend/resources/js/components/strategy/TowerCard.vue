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
import { formatDate } from '../../lib/format.js';
import { sentenceOf } from '../../lib/strategy/words.js';
import { useI18n } from '../../i18n/index.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { useUsual } from '../../composables/useUsual.js';

const props = defineProps({
    /** `{ key, title, state, said, figure, count, as_of, coverage, link }`. */
    card: { type: Object, required: true },
    /** The question it answers, in words, where cards of several stand together. */
    asks: { type: String, default: null },
    /** A line among lines: its count stands at the end and no piece of colour before the name. */
    line: { type: Boolean, default: false },
    /** The heading over the cards says how all of them stand already. */
    told: { type: Boolean, default: false },
});

const TONES = { watch: 'warning', act: 'danger' };
const { t, locale } = useI18n();
const opens = useOpenable();
const to = computed(() => opens(props.card.link ?? null));
/** Of what is not known a count of nought was never counted. */
const holds = computed(() => Boolean(props.card.figure) || Boolean(props.card.count) || (props.card.count === 0 && props.card.state !== 'unknown'));
const usual = useUsual();
/** The day of it is the day of the page: an hour that came with it makes no other day. */
const isOfTheDay = computed(() => usual.value.as_of !== null && formatDate(props.card.as_of, locale.value) === formatDate(usual.value.as_of, locale.value));
/** Said where some of it is missing. That all is known goes without saying, but not for whoever only hears it. */
const isWhole = computed(() => Number(props.card.coverage ?? 0) >= 100);
</script>

<template>
  <article class="tower" :class="[`tower--${card.state}`, { 'tower--opens': to, 'tower--mute': !holds, 'tower--line': line }]">
    <header>
      <h3><router-link v-if="to" :to="to">{{ sentenceOf(card.title, locale) }}</router-link><template v-else>{{ sentenceOf(card.title, locale) }}</template></h3>
      <StatusChip v-if="TONES[card.state] && !line" :class="{ 'sr-only': told }" :tone="TONES[card.state]" :label="t(`strategy.parts.tower.${card.state}`)" />
      <span v-else-if="['good', 'unknown'].includes(card.state)" class="tower__quiet">{{ t(`strategy.parts.tower.${card.state}`) }}</span>
    </header>
    <span v-if="!holds || line" class="tower__mark" aria-hidden="true" />
    <FactValue v-if="holds" class="tower__figure" :fact="{ figure: card.figure, count: card.count }" />
    <SaidLines :said="card.said" />
    <p v-if="asks" class="tower__asks">{{ asks }}</p>
    <footer v-if="card.as_of || (card.coverage !== null && card.coverage !== undefined)">
      <CoverageNote v-if="card.coverage !== null && card.coverage !== undefined" :class="{ 'sr-only': isWhole }" :percent="card.coverage" plain />
      <FreshNote v-if="card.as_of" :class="{ 'sr-only': isOfTheDay }" :as-of="card.as_of" />
    </footer>
  </article>
</template>

<style scoped>
/* The figure stands before its name, on the hue of how the matter stands: the same as its thread has in the tower. */
.tower { --of: var(--sky-hue); position: relative; display: grid; grid-template-columns: 58px minmax(0, 1fr); align-content: start; gap: var(--space-1) var(--space-3); min-width: 0; }
.tower--act { --of: var(--coral-hue); }
.tower--watch { --of: var(--amber-hue); }
.tower--good { --of: var(--teal-hue); }
.tower--unknown { --of: var(--hatch); }
.tower > :not(.tower__figure, .tower__mark) { grid-column: 2; }
.tower header { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-2); min-width: 0; }
.tower h3 { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); font-weight: var(--weight-figure); color: var(--text); }
.tower h3 a { color: inherit; text-decoration: none; }
.tower > :deep(.said-lines) { font-size: var(--type-0); line-height: var(--leading-body); }
/* All of it is the way in, and its name is what a keyboard and a screen reader find. Under the hand it stands on a ground. */
.tower--opens { isolation: isolate; }
.tower h3 a { position: static; }
.tower h3 a::after { content: ''; position: absolute; inset: -6px -8px; z-index: -1; border-radius: var(--corner-inner); }
.tower h3 a:focus-visible { outline: none; }
.tower h3 a:focus-visible::after { outline: 2px solid var(--accent-ink); outline-offset: -2px; }
.tower h3 a:hover::after { background: color-mix(in srgb, var(--text) 6%, transparent); }
.tower__quiet { font-size: var(--type-0); color: var(--text-3); }
.tower__figure, .tower__mark { grid-column: 1; grid-row: 1 / span 3; display: grid; place-items: center; align-self: start; min-block-size: 46px; border-radius: var(--corner-inner); background: color-mix(in srgb, var(--of) 17%, transparent); box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--of) 45%, transparent); }
.tower__figure :deep(.fact__value) { font-size: var(--type-4); line-height: var(--leading-tight); font-weight: var(--weight-lead); }
.tower__mark::before { content: ''; inline-size: 13px; block-size: 13px; border-radius: var(--corner-pill); background: var(--of); }
.tower__asks { margin: 0; font-size: var(--type-0); line-height: var(--leading-head); color: var(--text-3); }
.tower--line { grid-template-columns: 11px minmax(0, 1fr) auto; }
.tower--line .tower__mark { min-block-size: 0; padding-block-start: var(--space-2); border-radius: 0; background: none; box-shadow: none; }
.tower--line .tower__mark::before { inline-size: 11px; block-size: 11px; }
.tower--line .tower__figure { grid-column: 3; grid-row: 1 / span 2; min-block-size: 0; background: none; box-shadow: none; }
.tower--line .tower__figure :deep(.fact__value) { font-size: var(--type-3); }
.tower footer { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); }
.tower footer :deep(p), .tower footer :deep(.fresh) { font-size: var(--type-0); color: var(--text-3); }
</style>
