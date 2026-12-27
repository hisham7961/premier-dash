<script setup>
/*
 * An answer that is a word and not a figure, set where a page's figure would stand: how something
 * stands, why, and what qualifies it.
 */
import { isolateFigures } from '../figureText.js';

defineProps({
    label: { type: String, required: true },
    standing: { type: String, required: true },
    /** positive | warning | danger | neutral */
    tone: { type: String, default: 'neutral' },
    why: { type: String, default: null },
    /** Sentences that qualify the answer. */
    notes: { type: Array, default: () => [] },
});
</script>

<template>
  <section class="standing">
    <div class="standing__answer">
      <h2 class="standing__label">{{ label }}</h2>
      <p class="standing__word" :class="`standing__word--${tone}`">{{ standing }}</p>
      <p v-if="why" class="standing__why"><bdi>{{ isolateFigures(why) }}</bdi></p>
      <ul v-if="notes.length > 0" class="standing__notes">
        <li v-for="note in notes" :key="note">{{ isolateFigures(note) }}</li>
      </ul>
      <slot name="answer" />
    </div>
    <div v-if="$slots.default" class="standing__beside"><slot /></div>
  </section>
</template>

<style scoped>
.standing {
    display: grid;
    gap: var(--space-4) var(--space-6);
    padding: var(--space-5);
    background: var(--surface);
    border-radius: var(--radius-lg);
}
.standing__label { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); font-weight: 500; color: var(--text-muted); }
.standing__word {
    margin: var(--space-1) 0 0;
    font-size: var(--type-5);
    line-height: var(--leading-head);
    font-weight: 500;
    color: var(--text);
    text-wrap: balance;
}
/* A mark above an Arabic letter stands higher than any Latin capital, and would touch the label. */
[dir='rtl'] .standing__word { margin-block-start: var(--space-2); line-height: var(--leading-body); }
.standing__word--positive { color: var(--positive-text); }
.standing__word--warning { color: var(--warning-text); }
.standing__word--danger { color: var(--danger-text); }
.standing__why { margin: var(--space-2) 0 0; max-width: 44rem; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text); }
.standing__notes {
    display: grid;
    gap: var(--space-1);
    margin: var(--space-2) 0 0;
    padding: 0;
    list-style: none;
    max-width: 44rem;
    font-size: var(--type-1);
    line-height: var(--leading-body);
    color: var(--text-muted);
}
.standing__beside { min-width: 0; font-size: var(--type-1); }
@media (min-width: 900px) {
    .standing { grid-template-columns: minmax(0, 1fr) minmax(16rem, 22rem); }
    .standing__beside { padding-inline-start: var(--space-5); border-inline-start: 1px solid var(--border); }
}
</style>
