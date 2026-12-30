<script setup>
/*
 * What opens the views somebody kept for themselves: one mark at the end of the row of the pages. In a small window it stands at the end
 * of the choices of the page, and stays there while they are moved along.
 */
import InBar from './InBar.vue';
import UiIcon from '../UiIcon.vue';
import { useNarrow } from '../../composables/useNarrow.js';

defineProps({ says: { type: String, required: true } });
defineEmits(['open']);

const narrow = useNarrow();
</script>

<template>
  <InBar place="kept">
    <button type="button" class="kept" :class="{ 'kept--along': narrow }" aria-haspopup="dialog" :aria-label="says" :title="says" @click="$emit('open')"><UiIcon name="kept" :size="18" /></button>
  </InBar>
</template>

<style scoped>
.kept { display: grid; place-items: center; inline-size: 40px; block-size: 40px; padding: 0; border: 0; border-radius: var(--corner-pill); background: transparent; color: var(--text-3); cursor: pointer; }
.kept:hover { background: var(--up); color: var(--text); }
@media (pointer: coarse) { .kept { inline-size: 44px; block-size: 44px; } }
.kept--along { position: sticky; inset-inline-end: 0; flex: none; align-self: center; inline-size: 44px; block-size: 44px; background: none; color: var(--text); }
/* What is moved along ends before it, and nothing of it shows on its other side. */
.kept--along::before { --way: 90deg; content: ''; position: absolute; z-index: -1; inset-block: calc(-1 * var(--space-1)); inset-inline: calc(-1 * var(--space-2)) calc(-1 * var(--space-3)); background: linear-gradient(var(--way), transparent, var(--ground) var(--space-2)); }
.kept--along:dir(rtl)::before { --way: 270deg; }
.kept--along::after { content: ''; position: absolute; z-index: -1; inset: 0; border-radius: inherit; background: var(--tile-b); box-shadow: inset 0 0 0 1px var(--rim-b), inset 0 1px 0 var(--rim-a); }
.kept--along:hover { background: none; }
.kept--along:hover::after { background: var(--up); }
</style>
