<script setup>
/* One version of what is agreed on a process in words: what it says, why, who proposed it and who else approved it. */
import FactList from '../../legal/FactList.vue';
import { computed } from 'vue';
import { inOneLine } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useProcessWords } from '../../../lib/enterprise/processes.js';

const props = defineProps({ version: { type: Object, required: true }, /** Why and by whom stands beside it already. */ brief: { type: Boolean, default: false } });
const { word, lineNamed, signedAs, locale } = useProcessWords();
const facts = computed(() => props.version.said.map(({ label, lines }) => ({ key: label, label: lineNamed(label), value: inOneLine(lines, locale.value), sentence: true })));
</script>

<template>
  <div class="version">
    <FactList :facts="brief ? facts : [...facts, { key: 'why', label: word('why'), value: version.why }]" />
    <p v-if="!brief" class="version__who">{{ isolateFigures(signedAs(version)) }}</p>
  </div>
</template>

<style scoped>
.version { display: grid; gap: var(--space-4); }
.version__who { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
</style>
