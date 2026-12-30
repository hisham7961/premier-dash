<script setup>
/*
 * The five layers beside one another: how much an office keeps in each of its own, how much of it waits for
 * somebody, and the way to the two that are not the office's. Choosing one narrows the list beneath.
 */
import { computed } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import { KEPT_LAYERS } from '../../../lib/workforce/memory.js';
import { formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ holds: { company, work, employee }, waiting: { … } }` of the server. */
    counts: { type: Object, required: true },
    /** Only the way to the two that are not the office's: where it keeps nothing itself yet. */
    elsewhere: { type: Boolean, default: false },
    /** The layer the list is narrowed to, or an empty string. */
    modelValue: { type: String, default: '' },
});
defineEmits(['update:modelValue']);

const { t, tn, locale } = useI18n();
const word = (key) => t(`workforce.memory.layers.${key}`);
const counted = (key, n) => isolateFigures(tn(`workforce.memory.layers.${key}`, n, { n: formatNumber(n, { locale: locale.value }) }));
const own = computed(() => (props.elsewhere ? [] : KEPT_LAYERS).map((key) => ({ key, holds: props.counts.holds[key], waiting: props.counts.waiting[key] })));
const others = [{ key: 'person', to: '/workforce/preferences' }, { key: 'public', to: '/workforce/public-knowledge' }];
</script>

<template>
  <ul class="layers" :class="{ 'layers--else': elsewhere }" :aria-label="word('title')">
    <li v-for="one in own" :key="one.key" class="layer">
      <button type="button" class="layer__pick" :aria-pressed="modelValue === one.key ? 'true' : 'false'" @click="$emit('update:modelValue', modelValue === one.key ? '' : one.key)">
        <span class="layer__name">{{ word(`names.${one.key}`) }}</span>
        <span class="layer__count">{{ counted('holds', one.holds) }}</span>
        <span v-if="one.waiting > 0" class="layer__waits">{{ counted('waiting', one.waiting) }}</span>
        <span class="layer__says">{{ word(`says.${one.key}`) }}</span>
      </button>
    </li>
    <li v-for="one in others" :key="one.key" class="layer layer--else">
      <span class="layer__name">{{ word(`names.${one.key}`) }}</span>
      <span class="layer__says">{{ word(`says.${one.key}`) }}</span>
      <OpenableLink class="layer__open" :to="one.to" :aria-label="`${word('open')}: ${word(`names.${one.key}`)}`">{{ word('open') }}</OpenableLink>
    </li>
  </ul>
</template>

<style scoped>
/* The layers a memory is made of: two or three of this center to choose between, and two that live elsewhere. The chosen one is bone. */
.layers { list-style: none; margin: 0; padding: 0; display: grid; gap: var(--space-2); }
.layer { min-width: 0; display: grid; }
.layer__pick, .layer--else { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-content: start; gap: var(--space-1) var(--space-3); width: 100%; padding: var(--space-4); text-align: start; border-radius: var(--corner-tile); }
.layer__pick { font: inherit; color: var(--text); background: var(--tile); border: 0; cursor: pointer; }
.layer__pick:hover { background: var(--up); }
.layer__pick:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 2px; }
.layer__name { font-size: var(--type-1); font-weight: 500; }
.layer__count { grid-column: 1 / -1; font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-figure); font-variant-numeric: tabular-nums; }
.layer__waits { grid-column: 1 / -1; font-size: var(--type-1); font-weight: 500; color: var(--watch); }
.layer__says { grid-column: 1 / -1; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-2); }
.layer__pick[aria-pressed='true'] { color: var(--on-bone); background: var(--bone); }
.layer__pick[aria-pressed='true'] :is(.layer__says, .layer__waits) { color: inherit; }
.layer--else { padding-inline: var(--space-3); }
.layer__open { grid-area: 1 / 2; display: inline-flex; align-items: center; min-height: 24px; font-size: var(--type-1); font-weight: 500; color: var(--text); }
.layers--else .layer--else { background: none; box-shadow: inset 0 0 0 1px var(--line); }
.layers--else { grid-template-columns: repeat(2, minmax(0, 1fr)); }
@media (min-width: 1000px) { .layers:not(.layers--else) { grid-template-columns: repeat(3, minmax(0, 1.15fr)) repeat(2, minmax(0, 1fr)); } }
</style>
