<script setup>
/* What a figure cannot say. */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import ToneMark from '../ToneMark.vue';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ block: { type: Object, required: true } });
const { locale } = useI18n();
/** Names of a word or three, and no sentences: they stand beside each other, and not one to a line across the page. */
const A_NAME = 28;
const isShort = computed(() => props.block.sentences.length > 3 && props.block.sentences.every(({ said }) => (sentenceOf(said, locale.value) ?? '').length <= A_NAME));
</script>

<template>
  <ul class="said" :class="{ 'said--short': isShort }">
    <li v-for="(one, at) in block.sentences" :key="at"><ToneMark :tone="one.tone" /><OpenableName :to="one.link" class="said__words">{{ isolateFigures(sentenceOf(one.said, locale)) }}</OpenableName></li>
  </ul>
</template>

<style scoped>
.said { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.said--short { grid-template-columns: repeat(auto-fill, minmax(min(100%, 200px), 1fr)); gap: var(--space-3) var(--space-5); }
.said li { display: flex; align-items: flex-start; gap: var(--space-2); }
.said__words { min-width: 0; max-width: 76ch; overflow-wrap: anywhere; }
</style>
