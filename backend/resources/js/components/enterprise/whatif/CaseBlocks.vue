<script setup>
/*
 * What the server says beside the figure of a question: the tables first, each on the whole width, then the sentences, two pieces beside each
 * other where there are two, and last every value it rests on, which is looked up and not read: it is folded and says so.
 */
import { computed } from 'vue';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { sayFiguresAreSupposed } from '../../../composables/useEstimates.js';
import { useI18n } from '../../../i18n/index.js';
import ViewBlock from '../ViewBlock.vue';

const props = defineProps({
    blocks: { type: Array, required: true },
    /** All of it is worked out from what was tried: the head and the foot say so, and no cell says it again. */
    isTried: { type: Boolean, default: false },
});
if (props.isTried) sayFiguresAreSupposed();
const { locale } = useI18n();
const rests = computed(() => props.blocks.find(({ key }) => key === 'assumed') ?? null);
const parts = computed(() => {
    const said = props.blocks.filter(({ kind }) => kind === 'said');

    return [...props.blocks.filter(({ kind }) => kind !== 'said').filter((block) => block !== rests.value).map((block) => ({ block, wide: 12 })), ...said.map((block, at) => ({ block, wide: at === said.length - 1 && said.length % 2 === 1 ? 12 : 6 }))];
});
</script>

<template>
  <div v-if="blocks.length > 0" class="blocks">
    <ViewBlock v-for="{ block, wide } in parts" :key="block.key" :block="block" :wide="wide" />
    <details v-if="rests" class="blocks__rests">
      <summary>{{ sentenceOf(rests.title, locale) }}</summary>
      <ViewBlock :block="rests" quiet />
    </details>
  </div>
</template>

<style scoped>
.blocks { display: flex; flex-direction: column; gap: var(--frame-gap); min-inline-size: 0; }
.blocks__rests { grid-column: 1 / -1; padding: var(--space-3) var(--space-5); border-radius: var(--corner-tile); background: var(--tile); }
.blocks__rests summary { min-block-size: var(--frame-touch); align-content: center; font-size: var(--type-2); font-weight: var(--weight-name); cursor: pointer; }
@media (min-width: 1100px) { .blocks { display: grid; grid-template-columns: repeat(12, minmax(0, 1fr)); } }
</style>
