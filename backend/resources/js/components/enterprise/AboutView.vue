<script setup>
/*
 * What a page is asked, behind one mark at the end of the row of its pages: whoever knows the page is not told again every morning,
 * and whoever does not asks. It floats, so that nothing under it moves; Escape and a press beside it close it.
 */
import { onBeforeUnmount, onMounted, ref } from 'vue';
import UiIcon from '../UiIcon.vue';
import { useI18n } from '../../i18n/index.js';

defineProps({
    /** Sentences. What is missing is skipped. */
    notes: { type: Array, required: true },
});
const { t } = useI18n();
const box = ref(null);
const away = (event) => { if (box.value?.open && !box.value.contains(event.target)) box.value.open = false; };
function onEscape() { box.value.open = false; box.value.querySelector('summary')?.focus(); }
onMounted(() => document.addEventListener?.('pointerdown', away));
onBeforeUnmount(() => document.removeEventListener?.('pointerdown', away));
</script>

<template>
  <details ref="box" class="about" @keydown.esc.stop="onEscape">
    <summary :aria-label="t('enterprise.ground.answers')" :title="t('enterprise.ground.answers')"><UiIcon name="info" :size="18" /></summary>
    <div class="about__said"><p v-for="note in new Set(notes.filter(Boolean))" :key="note">{{ note }}</p></div>
  </details>
</template>

<style scoped>
.about { position: relative; }
.about summary { display: grid; place-items: center; inline-size: 40px; block-size: 40px; border-radius: var(--corner-pill); color: var(--text-2); cursor: pointer; list-style: none; }
.about summary::before { content: none; }
.about summary:hover, .about[open] summary { background: var(--up); color: var(--text); }
.about__said { position: absolute; inset-block-start: calc(100% + var(--space-2)); inset-inline-end: 0; z-index: 25; inline-size: min(360px, 80vw); padding: var(--space-4) var(--space-5); border-radius: var(--corner-tile); background: var(--float); box-shadow: var(--e3); color: var(--text); font-size: var(--type-1); line-height: var(--leading-read); white-space: normal; }
.about__said p { margin: 0; }
.about__said p + p { margin-block-start: var(--space-3); color: var(--text-2); }
</style>
