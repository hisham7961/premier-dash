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
    <ul class="else" :class="{ 'is-beside': Object.keys(grips).length > 0 }"><li v-for="one in others" :key="one.key"><OpenableName :to="one.to">{{ word(`names.${one.key}`) }}</OpenableName><p>{{ word(`says.${one.key}`) }}</p></li></ul>
  </Tile>
</template>

<style scoped>
.else { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 300px), 1fr)); gap: var(--space-3) var(--space-6); margin: 0; padding: 0; list-style: none; font-size: var(--type-2); font-weight: var(--weight-name); }
.else p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); font-weight: 400; color: var(--text-2); }
/* Where nothing waits the two ways are all that stands beside the arches, and have the height of it. */
.else.is-beside { grid-template-columns: minmax(0, 1fr); flex: 1 1 auto; align-content: space-evenly; gap: var(--space-5); font-size: var(--type-5); line-height: var(--leading-head); }
.else.is-beside p { margin-block-start: var(--space-2); font-size: var(--type-2); }
.else.is-beside li + li { padding-block-start: var(--space-5); border-block-start: 1px solid var(--line); }
@media (max-width: 1240px) { .else.is-beside { font-size: var(--type-3); } }
</style>
