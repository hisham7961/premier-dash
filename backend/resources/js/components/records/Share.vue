<script setup>
/*
 * A figure of a cell with its bar under it: how much of the largest in view, or of what it is a part of.
 *
 *     <Share :of="0.42" hue="violet"><FigureText … /></Share>
 *
 * `of` runs from 0 to 1 and is measured by the page on the rows in front of the reader, which its heading or its caption says. The bar runs
 * from the side the figures stand on, so that the ends of a column can be compared by eye. Null draws no bar: what is not known has none.
 */
defineProps({
    of: { type: Number, default: null },
    hue: { type: String, default: 'violet' },
    /** What the bar shows is not whole, or only expected: hatched. */
    isOpen: { type: Boolean, default: false },
});
</script>

<template>
  <span class="share" :class="`hue-${hue}`">
    <slot />
    <i v-if="of !== null && of !== undefined" class="share__bed" aria-hidden="true"><i class="share__bar" :class="{ 'share__bar--open': isOpen }" :style="{ inlineSize: `${Math.min(100, Math.max(of > 0 ? 2 : 0, of * 100))}%` }" /></i>
  </span>
</template>

<style scoped>
.share { display: inline-grid; gap: var(--space-2); inline-size: 100%; min-inline-size: 104px; max-inline-size: 168px; font-size: var(--type-2); font-weight: var(--weight-name); }
/* A cell of figures keeps to the right in both languages, and so does its bar. */
.share__bed { display: block; direction: rtl; block-size: 7px; border-radius: var(--corner-pill); background: var(--ring-rest); }
.share__bar { display: block; block-size: 100%; border-radius: var(--corner-pill); background: linear-gradient(90deg, var(--hue), var(--hue-lit)); }
.share__bar--open { background: repeating-linear-gradient(135deg, var(--hue) 0 2px, transparent 2px 5px); box-shadow: inset 0 0 0 1px var(--hue); }
@media (max-width: 640px) { .share { justify-items: end; inline-size: auto; min-inline-size: 0; } .share__bed { inline-size: 96px; } }
</style>
