<script setup>
/* What a figure cannot say. */
import OpenableName from '../../OpenableName.vue';
import ToneMark from '../ToneMark.vue';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ block: { type: Object, required: true } });
const { locale } = useI18n();
</script>

<template>
  <ul class="said">
    <li v-for="(one, at) in block.sentences" :key="at"><ToneMark :tone="one.tone" /><OpenableName :to="one.link" class="said__words">{{ isolateFigures(sentenceOf(one.said, locale)) }}</OpenableName></li>
  </ul>
</template>

<style scoped>
.said { display: grid; gap: var(--space-2); margin: 0; padding: var(--space-4) var(--space-4); list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); background: var(--surface); border-radius: var(--radius-lg); }
.said li { display: flex; align-items: flex-start; gap: var(--space-2); }
.said__words { min-width: 0; max-width: 68ch; overflow-wrap: anywhere; }
</style>
