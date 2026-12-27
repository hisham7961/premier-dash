<script setup>
/*
 * Things that are asked for, one to a row: what it is, how it stands, and what was found.
 *
 * A list and not a table, because the third part is a sentence: on a phone it goes under the other
 * two, and nothing needs a label to be understood.
 */
import StatusChip from '../StatusChip.vue';
import { isolateFigures } from '../figureText.js';

defineProps({
    /** `{ key, name, about?, state, tone, says?, to? }`: `state` is the word on the chip. */
    rows: { type: Array, required: true },
});
</script>

<template>
  <ul class="findings">
    <li v-for="row in rows" :key="row.key">
      <div class="findings__what">
        <router-link v-if="row.to" :to="row.to" class="findings__name"><bdi>{{ row.name }}</bdi></router-link>
        <span v-else class="findings__name"><bdi>{{ row.name }}</bdi></span>
        <span v-if="row.about" class="findings__about">{{ isolateFigures(row.about) }}</span>
      </div>
      <StatusChip class="findings__state" :tone="row.tone" :label="row.state" />
      <p v-if="row.says" class="findings__says"><bdi>{{ isolateFigures(row.says) }}</bdi></p>
      <div v-if="$slots.act" class="findings__act"><slot name="act" :row="row" /></div>
    </li>
  </ul>
</template>

<style scoped>
.findings {
    container-type: inline-size;
    margin: 0;
    padding: 0;
    list-style: none;
    background: var(--surface);
    border-radius: var(--radius-lg);
}
.findings > li {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    align-items: baseline;
    gap: var(--space-1) var(--space-3);
    padding: var(--space-3) var(--space-4);
}
.findings > li + li { border-block-start: 1px solid var(--border); }
.findings__name { font-size: var(--type-1); font-weight: 500; line-height: var(--leading-body); color: var(--text); text-decoration: none; }
a.findings__name:hover { color: var(--brand-ink); text-decoration: underline; }
.findings__about { display: block; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
.findings__says { grid-column: 1 / -1; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.findings__act { grid-column: 1 / -1; margin-inline-start: calc(-1 * var(--space-3)); }
.findings__act:empty { display: none; }
@container (min-width: 44rem) {
    .findings > li { grid-template-columns: minmax(0, 5fr) 10.5rem minmax(0, 6fr) auto; align-items: center; }
    .findings__state { justify-self: start; }
    .findings__says { grid-column: 3; }
    .findings__act { grid-column: 4; margin: 0; }
}
</style>
