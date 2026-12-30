<script setup>
/* The two that are not the office's: what the reader wishes for themselves, and what every office may know. Each says what it is and opens its own page. */
import OpenableName from '../../OpenableName.vue';
import Tile from '../../layout/Tile.vue';
import { useI18n } from '../../../i18n/index.js';

defineProps({ grips: { type: Object, default: () => ({}) } });
const { t } = useI18n();
const word = (key) => t(`workforce.memory.layers.${key}`);
const others = [{ key: 'person', to: '/workforce/preferences' }, { key: 'public', to: '/workforce/public-knowledge' }];
</script>

<template>
  <Tile :title="word('elsewhere')" :grips="grips">
    <ul class="else"><li v-for="one in others" :key="one.key"><OpenableName :to="one.to">{{ word(`names.${one.key}`) }}</OpenableName><p>{{ word(`says.${one.key}`) }}</p></li></ul>
  </Tile>
</template>

<style scoped>
.else { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; font-size: var(--type-2); font-weight: var(--weight-name); }
.else p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); font-weight: 400; color: var(--text-2); }
</style>
