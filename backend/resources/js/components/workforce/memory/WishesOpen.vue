<script setup>
/* What the reader has said nothing about yet, each with an example of what others ask for: a press begins it. Where all was said once, what may be said several times. */
import Tile from '../../layout/Tile.vue';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** Kinds of a wish, by their codes. */
    kinds: { type: Array, required: true },
    /** None of them was said yet; otherwise each was, and another may be added. */
    isOpen: { type: Boolean, default: true },
    grips: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['say']);
const { t } = useI18n();
const word = (key) => t(`workforce.memory.preferences.${key}`);
</script>

<template>
  <Tile hue="orchid" :title="word(isOpen ? 'notSaid' : 'sayMore')" :grips="grips">
    <ul class="open">
      <li v-for="kind in kinds" :key="kind"><button type="button" @click="emit('say', kind)"><b>{{ word(`kinds.${kind}`) }}</b><span>{{ word(kind === 'language' ? 'languageHint' : `hints.${kind}`) }}</span></button></li>
    </ul>
  </Tile>
</template>

<style scoped>
.open { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 320px), 1fr)); gap: var(--space-1); margin: 0 calc(-1 * var(--space-3)); padding: 0; list-style: none; }
.open button { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: 0 var(--space-3); inline-size: 100%; padding: var(--space-2) var(--space-3); border: 0; border-radius: var(--corner-inner); font: inherit; text-align: start; color: inherit; background: none; cursor: pointer; }
.open button::before { content: ''; grid-row: 1 / span 2; align-self: start; inline-size: 14px; block-size: 14px; margin-block-start: var(--space-1); box-sizing: border-box; border: 2px dashed currentcolor; border-radius: var(--corner-pill); }
.open button:hover { background: rgb(0 0 0 / 0.1); }
.open button:hover::before { border-style: solid; }
.open button:focus-visible { outline: 2px solid currentcolor; outline-offset: -2px; }
.open b { font-size: var(--type-2); line-height: var(--leading-body); font-weight: var(--weight-name); }
.open span { grid-column: 2; font-size: var(--type-1); line-height: var(--leading-body); }
</style>
