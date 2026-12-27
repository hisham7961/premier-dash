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
    /** The layer the list is narrowed to, or an empty string. */
    modelValue: { type: String, default: '' },
});
defineEmits(['update:modelValue']);

const { t, tn, locale } = useI18n();
const word = (key) => t(`workforce.memory.layers.${key}`);
const counted = (key, n) => isolateFigures(tn(`workforce.memory.layers.${key}`, n, { n: formatNumber(n, { locale: locale.value }) }));
const own = computed(() => KEPT_LAYERS.map((key) => ({ key, holds: props.counts.holds[key], waiting: props.counts.waiting[key] })));
const elsewhere = [{ key: 'person', to: '/workforce/preferences' }, { key: 'public', to: '/workforce/public-knowledge' }];
</script>

<template>
  <ul class="layers" :aria-label="word('title')">
    <li v-for="one in own" :key="one.key" class="layer">
      <button type="button" class="layer__pick" :aria-pressed="modelValue === one.key ? 'true' : 'false'" @click="$emit('update:modelValue', modelValue === one.key ? '' : one.key)">
        <span class="layer__name">{{ word(`names.${one.key}`) }}</span>
        <span class="layer__count">{{ counted('holds', one.holds) }}</span>
        <span v-if="one.waiting > 0" class="layer__waits">{{ counted('waiting', one.waiting) }}</span>
        <span class="layer__says">{{ word(`says.${one.key}`) }}</span>
      </button>
    </li>
    <li v-for="one in elsewhere" :key="one.key" class="layer layer--else">
      <span class="layer__name">{{ word(`names.${one.key}`) }}</span>
      <span class="layer__says">{{ word(`says.${one.key}`) }}</span>
      <OpenableLink class="layer__open" :to="one.to" :aria-label="`${word('open')}: ${word(`names.${one.key}`)}`">{{ word('open') }}</OpenableLink>
    </li>
  </ul>
</template>

<style scoped>
.layers { list-style: none; margin: 0; padding: 0; display: grid; grid-template-columns: repeat(3, minmax(0, 1.15fr)) repeat(2, minmax(0, 1fr)); border-radius: var(--radius-md); background: var(--surface); overflow: hidden; }
.layer { min-width: 0; display: grid; }
.layer + .layer { border-inline-start: 1px solid var(--border); }
.layer__pick, .layer--else { display: flex; flex-direction: column; align-items: flex-start; gap: var(--space-1); width: 100%; padding: var(--space-4) var(--space-4); text-align: start; }
.layer__pick { font: inherit; color: inherit; background: none; border: 0; border-block-end: 3px solid transparent; cursor: pointer; }
.layer__pick:hover { background: var(--surface-sunken); }
.layer__pick:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: -2px; }
.layer__pick[aria-pressed='true'] { background: var(--brand-50); border-block-end-color: var(--brand-500); }
.layer--else { background: var(--surface-sunken); }
.layer__name { font-size: var(--type-1); font-weight: 500; color: var(--text-muted); }
.layer__count { font-size: var(--type-3); line-height: var(--leading-body); font-weight: 500; color: var(--text); font-variant-numeric: tabular-nums; }
.layer__waits { font-size: var(--type-1); font-weight: 500; color: var(--warning-text); }
.layer__says { font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
.layer__open { display: inline-flex; align-items: center; min-height: 32px; margin-block-start: auto; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
@media (max-width: 1000px) {
    .layers { grid-template-columns: minmax(0, 1fr); }
    .layer + .layer { border-inline-start: 0; border-block-start: 1px solid var(--border); }
    .layer__pick, .layer--else { display: grid; grid-template-columns: minmax(0, 1fr) auto; column-gap: var(--space-3); padding: var(--space-3) var(--space-4); }
    .layer__pick { border-block-end: 0; border-inline-start: 3px solid transparent; }
    .layer__pick[aria-pressed='true'] { border-inline-start-color: var(--brand-500); }
    .layer__pick .layer__says, .layer__waits { grid-column: 1 / -1; }
    .layer__open { grid-row: 1 / 3; grid-column: 2; align-self: center; min-height: 44px; margin: 0; }
}
</style>
