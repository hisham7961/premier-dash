<script setup>
/*
 * A page of figures before its answer is there: its own pieces at their own places, each with what it will hold (a name, a great
 * figure, a drawing) in the tone of the piece it stands on. Where there is no answer to wait for, one piece says so: its drawing, what
 * is so and what can be done about it, over the width the figures would have had.
 *
 *     <PageComing v-if="blocked || (state === 'loading' && !payload)" :state="state" form="step" :rows="[196, 206]" @retry="load" />
 *
 * A page that begins with one list over its whole width has `form="whole"`: that list, and no window before it. One on which something
 * is written, with whom or what comes of it on black beside it, has `form="paper"`, and says how wide that side is in `--coming-side`.
 *
 * One whose lead is drawn from an answer of its own has `form="lead"` in the place of that lead: one black piece as high as `rows` says, and what
 * stands under it waits.
 *
 *     <Gripping v-if="live.length > 0" …>…</Gripping>
 *     <PageComing v-else-if="isComing" state="loading" form="lead" :rows="[316]" />
 *
 * One that leads with words and draws nothing takes `words`: lines stand where the columns would.
 *
 * A page whose first piece is low says how low in `--coming-lead`. `form`, `wide`, `reach` and `rows` are those the page gives its first window (`Gripping`), so that nothing moves when the answer comes.
 */
import { computed, ref } from 'vue';
import Gripping from './Gripping.vue';
import Piece from './Piece.vue';
import TileGrid from './TileGrid.vue';
import StateBlock from '../StateBlock.vue';
import { useFillsDown } from '../../composables/useFillsDown.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    state: { type: String, required: true },
    /** What the server said instead, where it did: `{ title, body }`. */
    told: { type: Object, default: () => ({}) },
    form: { type: String, default: 'step' }, wide: { type: Number, default: (props) => (props.form === 'bay' ? 4 : 7) }, reach: { type: Number, default: undefined }, rows: { type: Array, default: undefined },
    /** The lead holds words and no drawing. */
    words: { type: Boolean, default: false },
});
defineEmits(['retry']);
const { t } = useI18n();
/** What stands under it waits for it. */
const coming = ref(null);
useFillsDown(coming);
/** Heights that go up and down like any year does. They measure nothing, and nothing in the piece says they do. */
const POSTS = [46, 64, 38, 34, 88, 40, 70, 84, 62, 52, 58, 44];
/** A first window of one row (`:rows="[430]"` or `[430, 0]`) has nothing under the piece beside its lead, and is as high as that row says. */
const isOneRow = computed(() => Boolean(props.rows) && !props.rows[1]);
/** What stands under the piece beside the lead, or under the lead itself. */
const others = computed(() => (isOneRow.value ? 0 : props.form === 'step' ? 1 : 2));
</script>

<template>
  <div v-if="state === 'loading' && form === 'whole'" ref="coming" class="coming state--loading" aria-busy="true" role="status" :aria-label="t('states.loading')">
    <Piece class="coming__wide coming__wide--rows" aria-hidden="true"><i class="coming__name" /><i v-for="n in 6" :key="n" class="coming__bar" :style="{ inlineSize: `${100 - (n % 3) * 12}%`, '--n': n }" /></Piece>
  </div>
  <div v-else-if="state === 'loading' && form === 'paper'" ref="coming" class="coming coming--paper state--loading" aria-busy="true" role="status" :aria-label="t('states.loading')">
    <Piece class="coming__sheet" aria-hidden="true">
      <i class="coming__name" /><i class="coming__figure coming__figure--small" />
      <div v-for="n in 4" :key="n" class="coming__ask" :style="{ '--n': n }"><i class="coming__line" /><i class="coming__bar" /></div>
    </Piece>
    <div class="coming__side" aria-hidden="true">
      <Piece hue="ink" class="coming__who">
        <div><i class="coming__face" /><p><i class="coming__bar" /><i class="coming__line" /></p></div>
        <i class="coming__line" /><i class="coming__bar" /><i class="coming__bar coming__bar--short" />
      </Piece>
      <Piece class="coming__small"><i class="coming__name" /><i class="coming__line" /><i class="coming__line" /></Piece>
    </div>
  </div>
  <div v-else-if="state === 'loading' && form === 'lead'" ref="coming" class="coming state--loading" aria-busy="true" role="status" :aria-label="t('states.loading')">
    <Piece hue="ink" class="coming__lead" aria-hidden="true" :style="{ minBlockSize: `${rows?.[0] ?? 320}px` }"><i class="coming__name" /><i class="coming__figure" /><i class="coming__line" /></Piece>
  </div>
  <div v-else-if="state === 'loading'" ref="coming" class="coming state--loading" aria-busy="true" role="status" :aria-label="t('states.loading')">
    <Gripping :form="form" :wide="wide" :reach="reach" :rows="rows">
      <template #lead="{ grips }">
        <Piece hue="ink" class="coming__lead" :grips="grips" aria-hidden="true" :style="isOneRow ? { minBlockSize: `var(--coming-lead, ${rows[0]}px)`, '--coming-posts': '96px' } : null">
          <i class="coming__name" /><i class="coming__figure" /><i class="coming__line" />
          <template v-if="words"><i v-for="n in 3" :key="n" class="coming__bar" :style="{ inlineSize: `${92 - n * 14}%`, '--n': n }" /></template>
          <div v-else class="coming__posts"><i v-for="(high, n) in POSTS" :key="n" :style="{ blockSize: `${high}%`, '--n': n }" /></div>
        </Piece>
      </template>
      <template #beside="{ grips }">
        <Piece class="coming__beside" :grips="grips" aria-hidden="true"><i class="coming__name" /><i class="coming__line" /><i class="coming__bar" /><i class="coming__bar coming__bar--short" /></Piece>
      </template>
      <Piece v-for="n in others" :key="n" class="coming__small" aria-hidden="true" :style="{ '--n': n * 3 }"><i class="coming__name" /><i class="coming__figure coming__figure--small" /><i class="coming__bar" /></Piece>
    </Gripping>
    <TileGrid>
      <Piece class="coming__wide" aria-hidden="true"><i class="coming__name" /><i v-for="n in 4" :key="n" class="coming__bar" :style="{ inlineSize: `${100 - n * 14}%`, '--n': n }" /></Piece>
    </TileGrid>
  </div>
  <Piece v-else hue="ink" class="coming__told"><StateBlock :state="state" page v-bind="told" @retry="$emit('retry')"><slot /></StateBlock></Piece>
</template>

<style scoped>
/* It is fetching and says so; nothing of it is an earlier answer that has to stand back. */
.coming[aria-busy='true'] { opacity: 1; }
.coming { display: grid; gap: var(--space-2); }
.coming i { display: block; border-radius: var(--corner-pill); background: color-mix(in srgb, var(--text) 15%, transparent); animation: coming 1.4s var(--spring) calc(var(--n, 0) * 70ms) infinite alternate; }
@keyframes coming { to { opacity: 0.42; } }
.coming__lead, .coming__beside, .coming__small, .coming__wide { display: flex; flex-direction: column; gap: var(--space-3); padding: var(--space-5); }
.coming__lead { min-block-size: var(--coming-lead, 420px); }
.coming__small, .coming__beside { min-block-size: 180px; }
.coming .coming__name { inline-size: 128px; block-size: 12px; }
.coming .coming__line { inline-size: 210px; max-inline-size: 70%; block-size: 12px; }
.coming .coming__figure { inline-size: min(56%, 420px); block-size: 52px; margin-block: var(--space-2); }
.coming .coming__figure--small { inline-size: 62%; block-size: 26px; }
.coming .coming__bar { inline-size: 100%; block-size: 22px; margin-block-start: auto; }
.coming .coming__bar + .coming__bar { margin-block-start: 0; }
.coming .coming__bar--short { inline-size: 58%; }
.coming__wide { grid-column: 1 / -1; }
.coming__wide .coming__bar { margin: 0; }
.coming__posts { display: flex; flex: 1 1 var(--coming-posts, 200px); align-items: end; gap: var(--space-2); margin-block-start: var(--space-4); }
.coming__posts i { flex: 1 1 0; border-radius: var(--corner-mark); }
/* What stands beside keeps clear of the lead under its tongue, and in a bay the lead of the piece that rises. */
.is-gripping.gripping--step .coming__beside > .coming__bar { inline-size: calc(100% - var(--reach)); margin-inline-start: auto; }
.is-gripping.gripping--step .coming__beside > .coming__bar--short { inline-size: calc((100% - var(--reach)) * 0.6); }
.is-gripping.gripping--bay .coming__posts { margin-inline-end: var(--clear); }
/* The paper on the wide side with its boxes one under the other, and who comes of it beside it. */
.coming--paper { grid-template-columns: minmax(0, 1fr) var(--coming-side, 340px); gap: var(--frame-gap); align-items: start; }
.coming__sheet, .coming__who { display: grid; grid-template-columns: minmax(0, 1fr); align-content: start; gap: var(--space-5); padding: var(--space-6); }
.coming__ask { display: grid; gap: var(--space-3); }
.coming .coming__ask > .coming__bar { block-size: 44px; border-radius: var(--corner-inner); }
.coming__side { display: grid; gap: var(--frame-gap); }
.coming__who { padding: var(--space-5); }
.coming__who > div { display: grid; grid-template-columns: 116px minmax(0, 1fr); align-items: center; gap: var(--space-5); }
.coming__who p { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); margin: 0; }
.coming .coming__face { block-size: 128px; border-radius: var(--corner-tile); }
@media (max-width: 1100px) { .coming--paper { grid-template-columns: minmax(0, 1fr); } }
.coming__told { padding: var(--space-5); }
@media (prefers-reduced-motion: reduce) { .coming i { animation: none; } }
</style>
