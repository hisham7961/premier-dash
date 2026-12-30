<script setup>
/*
 * What is asked, by kind: a field each, as wide as it has questions, filled from below as far as they were answered right, so that the whole
 * set of them and where a model is weak are read at once. A kind nobody has asked yet is hatched. The words of a kind stand on its field.
 *
 *     <QuestionField :kinds="[{ key, name, held: 94, right: 80 | null }]" :says="(right, held) => …" />
 */
import { computed } from 'vue';
import { formatNumber } from '../../lib/format.js';
import { inOneLine } from '../../lib/bilingual.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({ kinds: { type: Array, required: true }, says: { type: Function, required: true } });
const { locale } = useI18n();
const fields = computed(() => [...props.kinds].sort((a, b) => b.held - a.held));
</script>

<template>
  <ul class="field">
    <li v-for="one in fields" :key="one.key" :class="{ 'is-open': one.right == null }" :style="{ '--held': one.held, '--right': one.right == null ? 0 : one.right / one.held }" :title="inOneLine([one.name, one.right == null ? null : says(one.right, one.held)], locale)">
      <b><bdi>{{ formatNumber(one.right ?? one.held, { locale }) }}</bdi><small v-if="one.right != null">/{{ formatNumber(one.held, { locale }) }}</small></b><span>{{ one.name }}</span>
    </li>
  </ul>
</template>

<style scoped>
.field { display: flex; flex: 1; flex-wrap: wrap; gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
.field li { position: relative; isolation: isolate; overflow: hidden; display: grid; flex: var(--held) 1 calc(var(--held) * 2.4px + 76px); align-content: space-between; gap: var(--space-2); min-block-size: 88px; padding: var(--space-3); border-radius: var(--corner-small); background: linear-gradient(120deg, var(--petrol-from), var(--petrol-to)); color: var(--petrol-on); }
.field li::before { content: ''; position: absolute; z-index: -1; inset: auto 0 0; block-size: calc(var(--right) * 100%); background: color-mix(in srgb, var(--teal-hue) 55%, transparent); }
.field .is-open { background: var(--hatched); color: var(--text); box-shadow: inset 0 0 0 1px var(--edge); }
.field b { font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.field small { font-size: var(--type-1); font-weight: var(--weight-text); }
.field span { font-size: var(--type-1); line-height: var(--leading-head); overflow-wrap: break-word; }
@media (max-width: 640px) { .field li { flex-basis: calc(var(--held) * 1px + 76px); min-block-size: 66px; padding: var(--space-2) var(--space-3); } }
</style>
