<script setup>
/* The three cases of an answer as one drawing: every line of the unit that decides, from the careful case to the hopeful one, and a full dot where what came is known. */
import { computed } from 'vue';
import Range from '../../charts/Range.vue';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ drawn: { type: Object, required: true }, hue: { type: String, default: null } });
const { t, locale } = useI18n();
const word = (key) => t(`enterprise.whatif.${key}`);
const rows = computed(() => props.drawn.rows.map((row) => ({ ...row, name: sentenceOf(row.title, locale.value) })));
const hasCome = computed(() => rows.value.some(({ actual }) => actual !== null));
</script>

<template>
  <Range v-if="rows.length > 0" :rows="rows" from-nought :hue="hue" :currency="drawn.middle.currency ?? null" :decimals="drawn.middle.decimals ?? null" :label="word('cases')" :height="Math.max(110, rows.length * 78)" :notes="[word('drawn'), ...(hasCome ? [word('drawnCame')] : [])]" />
</template>
