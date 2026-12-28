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
.said { display: grid; gap: 8px; margin: 0; padding: 14px 16px; list-style: none; font-size: 0.875rem; line-height: 1.7; color: var(--text); background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
.said li { display: flex; align-items: flex-start; gap: 10px; }
.said__words { min-width: 0; max-width: 68ch; overflow-wrap: anywhere; }
</style>
