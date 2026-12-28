<script setup>
/*
 * What is asked, by kind: a field each, as wide as it has questions, so that the whole set of them is read at once. The words of a
 * kind stand on its field, never beside it.
 *
 *     <QuestionField :kinds="[{ key, name, held }]" />
 */
import { computed } from 'vue';
import { formatNumber } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({ kinds: { type: Array, required: true } });
const { locale } = useI18n();
const HUES = ['teal', 'azure', 'petrol', 'sky', 'aqua', 'graphite'];
const fields = computed(() => [...props.kinds].sort((a, b) => b.held - a.held).map((one, i) => ({ ...one, hue: HUES[i % HUES.length] })));
</script>

<template>
  <ul class="field">
    <li v-for="one in fields" :key="one.key" :class="`block block--${one.hue}`" :style="{ '--held': one.held }"><b><bdi>{{ formatNumber(one.held, { locale }) }}</bdi></b><span>{{ one.name }}</span></li>
  </ul>
</template>

<style scoped>
.field { display: flex; flex-wrap: wrap; gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
.field li { display: grid; flex: var(--held) 1 calc(var(--held) * 2.4px + 76px); align-content: space-between; gap: var(--space-2); min-block-size: 84px; padding: var(--space-3); border-radius: var(--corner-inner); background: linear-gradient(165deg, var(--fill-a), var(--fill-b)); color: var(--text); }
.field b { font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.field span { font-size: var(--type-1); line-height: var(--leading-head); overflow-wrap: break-word; }
</style>
