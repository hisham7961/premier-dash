<script setup>
/*
 * What opens the views somebody kept for themselves: one mark at the end of the row of the pages. In a small window it says its name among
 * the choices of the page.
 */
import InBar from './InBar.vue';
import UiButton from '../UiButton.vue';
import UiIcon from '../UiIcon.vue';
import { useNarrow } from '../../composables/useNarrow.js';

defineProps({ says: { type: String, required: true } });
defineEmits(['open']);

const narrow = useNarrow();
</script>

<template>
  <InBar place="kept">
    <UiButton v-if="narrow" aria-haspopup="dialog" @click="$emit('open')">{{ says }}</UiButton>
    <button v-else type="button" class="kept" aria-haspopup="dialog" :aria-label="says" :title="says" @click="$emit('open')"><UiIcon name="kept" :size="18" /></button>
  </InBar>
</template>

<style scoped>
.kept { display: grid; place-items: center; inline-size: 40px; block-size: 40px; padding: 0; border: 0; border-radius: var(--corner-pill); background: transparent; color: var(--text-3); cursor: pointer; }
.kept:hover { background: var(--up); color: var(--text); }
@media (pointer: coarse) { .kept { inline-size: 44px; block-size: 44px; } }
</style>
