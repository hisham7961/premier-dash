<script setup>
/*
 * A list whose rows each say how one thing stands, and open on what that rests on.
 *
 * A row that needs somebody is given `open`, so that what there is to do is on the page and the rest
 * waits behind its name.
 */
import StatusChip from '../StatusChip.vue';
import { isolateFigures } from '../figureText.js';

defineProps({
    /**
     * `{ key, id?, name, about?, state?, tone?, aside?, open? }`: `state` is the word on the chip, and
     * `id` lets a link name the row (`useNamedRow`).
     */
    rows: { type: Array, required: true },
});
/** The row, each time it is opened: for one whose content is worth asking for only then. */
defineEmits(['opened']);
</script>

<template>
  <ul class="opening">
    <!-- A record's own number is no name for a link: two lists on one page would both have a 1. -->
    <li v-for="row in rows" :id="typeof row.id === 'string' ? row.id : undefined" :key="row.key">
      <details :open="row.open || undefined" @toggle="$event.target.open && $emit('opened', row)">
        <summary>
          <span class="opening__what">
            <span class="opening__name"><bdi>{{ row.name }}</bdi></span>
            <span v-if="row.about" class="opening__about">{{ isolateFigures(row.about) }}</span>
          </span>
          <span v-if="row.aside" class="opening__aside">{{ isolateFigures(row.aside) }}</span>
          <StatusChip v-if="row.state" class="opening__state" :tone="row.tone" :label="row.state" />
        </summary>
        <div class="opening__within"><slot :row="row" /></div>
      </details>
    </li>
  </ul>
</template>

<style scoped>
.opening {
    container-type: inline-size;
    margin: 0;
    padding: 0;
    list-style: none;
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
}
.opening > li + li { border-block-start: 1px solid var(--border); }
.opening > li[id] { scroll-margin-block: 80px; }
.opening summary {
    position: relative;
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    align-items: center;
    gap: 4px 14px;
    padding: 12px 16px;
    padding-inline-start: 36px;
    cursor: pointer;
    list-style: none;
}
.opening summary::-webkit-details-marker { display: none; }
/* A chevron drawn from two borders: down when closed, up when open, the same in both directions. */
.opening summary::before {
    content: '';
    position: absolute;
    inset-inline-start: 17px;
    inset-block-start: 19px;
    width: 7px;
    height: 7px;
    border-block-end: 1.75px solid var(--text-muted);
    border-inline-end: 1.75px solid var(--text-muted);
    transform: rotate(45deg);
}
[dir='rtl'] .opening summary::before { transform: rotate(-45deg); }
.opening details[open] > summary::before { transform: translateY(4px) rotate(225deg); }
[dir='rtl'] .opening details[open] > summary::before { transform: translateY(4px) rotate(-225deg); }
.opening summary:hover .opening__name { color: var(--brand-ink); }
.opening summary:focus-visible { outline: 2px solid var(--brand-ink); outline-offset: -2px; border-radius: var(--radius-lg); }
.opening__name { font-size: 14px; font-weight: 600; line-height: 1.6; color: var(--text); }
.opening__about { display: block; font-size: 13px; line-height: 1.65; color: var(--text-muted); }
.opening__aside { grid-column: 1; font-size: 13px; color: var(--text-muted); }
.opening__state { grid-column: 2; grid-row: 1; justify-self: end; }
.opening__within { padding: 0 16px 14px 16px; padding-inline-start: 36px; }
@container (min-width: 40rem) {
    .opening summary { grid-template-columns: minmax(0, 1fr) auto auto; }
    .opening__aside { grid-column: 2; }
    .opening__state { grid-column: 3; }
}
</style>
