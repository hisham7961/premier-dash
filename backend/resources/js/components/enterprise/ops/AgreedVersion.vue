<script setup>
/*
 * One version of what is agreed on a process, as a piece of its own: what it says, why, who proposed it and who else approved it. What can be
 * done about it stands at its name.
 */
import FactList from '../../legal/FactList.vue';
import Tile from '../../layout/Tile.vue';
import { computed } from 'vue';
import { asWritten, inOneLine } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useProcessWords } from '../../../lib/enterprise/processes.js';

const props = defineProps({
    version: { type: Object, required: true },
    title: { type: String, required: true },
    level: { type: Number, default: 2 },
    wide: { type: Number, default: 12 },
    /** What holds for every agreement of this kind, over what this one says. */
    means: { type: String, default: null },
    /** Why and by whom stands beside it already. */
    brief: { type: Boolean, default: false },
});
const { word, lineNamed, signedAs, locale } = useProcessWords();
const facts = computed(() => props.version.said.map(({ label, lines }) => ({ key: label, label: lineNamed(label), value: inOneLine(lines.map(asWritten), locale.value), sentence: true })));
</script>

<template>
  <Tile :title="title" :level="level" :wide="wide">
    <template v-if="$slots.acts" #acts><slot name="acts" /></template>
    <p v-if="means" class="says">{{ means }}</p>
    <FactList class="facts-of" :facts="brief ? facts : [...facts, { key: 'why', label: word('why'), value: version.why }]" />
    <p v-if="!brief" class="says says--last">{{ isolateFigures(signedAs(version)) }}</p>
  </Tile>
</template>

<style scoped>
.says { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.facts-of, .says--last { margin-block-start: var(--space-4); }
</style>
