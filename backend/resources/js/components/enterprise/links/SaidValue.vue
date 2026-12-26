<script setup>
/* One thing a source says, as what it is: an amount, a code, a day, a word. */
import { computed } from 'vue';
import ViewFigure from '../ViewFigure.vue';
import { formatDate, formatDateTime, formatNumber } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ value: { type: Object, required: true } });
const { locale } = useI18n();

const words = computed(() => {
    const { type, value } = props.value;
    if (type === 'said') return sentenceOf(value, locale.value);
    if (type === 'day') return formatDate(value, { locale: locale.value });
    if (type === 'moment') return formatDateTime(value, { locale: locale.value });

    return type === 'number' ? formatNumber(value, { locale: locale.value }) : String(value);
});
</script>

<template>
  <ViewFigure v-if="value.type === 'figure'" :metric="value.value" />
  <bdi v-else-if="value.type === 'code'" class="code" dir="ltr">{{ words }}</bdi>
  <bdi v-else>{{ words }}</bdi>
</template>

<style scoped>
.code { font-family: var(--font-mono, ui-monospace, monospace); font-size: 0.95em; overflow-wrap: anywhere; }
</style>
