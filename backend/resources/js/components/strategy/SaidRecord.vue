<script setup>
/*
 * One record that says something: the sentence itself large on the leading piece, what it is and how much it presses at its head with the mark
 * of its hue, and in one quiet line under it where it comes from and how old it is. What it rests on stands beside it, and what else there is of it under it (`under`).
 *
 *     <SaidRecord :kind="…" hue="coral" :said="…" :line="[…]"><template #acts>…</template><template #beside>…</template></SaidRecord>
 *
 * `quoted` is for the words of somebody else: they keep their own direction and stand between marks of quotation. A sentence of ours runs with its reader, also where it begins with a name of the other script.
 */
import { computed, useSlots } from 'vue';
import Tile from '../layout/Tile.vue';
import { isolateFigures, sentenceIn } from '../figureText.js';
import { giveName } from '../../composables/useActedOn.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    kind: { type: String, required: true },
    hue: { type: String, default: 'graphite' },
    said: { type: String, required: true },
    quoted: { type: Boolean, default: false },
    /** What is known of it, each a short sentence: its nature, its source, its day, how it stands. */
    line: { type: Array, default: () => [] },
    /** It is dealt with or did not happen: its mark is open. */
    open: { type: Boolean, default: false },
});
const slots = useSlots();
giveName(() => props.said);
const { locale } = useI18n();
const quiet = computed(() => props.line.filter(Boolean).join('. '));
</script>

<template>
  <div class="record" :class="{ 'record--two': slots.beside }">
    <div class="record__side"><Tile rank="lead" :title="kind" :wide="12" class="record__lead">
      <div class="record__says" :class="`hue-${hue}`">
        <p class="record__said" :class="{ 'record__said--long': said.length > 90 }"><i :class="{ 'is-open': open }" aria-hidden="true" /><q v-if="quoted"><bdi dir="auto">{{ said }}</bdi></q><bdi v-else :dir="locale === 'ar' ? 'rtl' : 'ltr'">{{ sentenceIn(said, locale) }}</bdi></p>
        <p v-if="quiet" class="record__line">{{ isolateFigures(quiet) }}</p>
        <slot />
      </div>
      <template v-if="slots.acts" #foot><slot name="acts" /></template>
    </Tile><slot name="under" /></div>
    <div v-if="slots.beside" class="record__beside"><slot name="beside" /></div>
  </div>
</template>

<style scoped>
.record { display: grid; gap: var(--space-4); align-items: start; min-width: 0; }
.record__side { display: grid; gap: var(--space-4); min-width: 0; }
.record__side > .record__lead { grid-column: auto; }
.record__says { display: grid; align-content: center; justify-items: start; gap: var(--space-3); min-width: 0; margin-block: auto; }
.record__said { margin: 0; max-width: 46rem; font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.record__said--long { font-size: var(--type-3); }
.record__said i { display: inline-block; inline-size: 0.62em; block-size: 0.62em; margin-inline-end: 0.5em; border-radius: var(--corner-pill); background: var(--hue); }
.record__said i.is-open { background: none; box-shadow: inset 0 0 0 3px var(--hue); }
.record__line { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.record__beside { display: grid; gap: var(--space-4); align-content: stretch; min-width: 0; }
@media (min-width: 1080px) { .record--two { grid-template-columns: minmax(0, 7fr) minmax(0, 5fr); } }
/* The marks stand inside the words they hold, so they keep their sides where the line is of the other direction. */
.record__said q::before, .record__said q::after { content: none; }
.record__said q bdi::before { content: open-quote; }
.record__said q bdi::after { content: close-quote; }
.record__said q bdi:dir(ltr) { quotes: '“' '”'; }
.record__said q bdi:dir(rtl) { quotes: '«' '»'; }
</style>
