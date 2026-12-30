<script setup>
/* What the lines under the words mean, each once: only those that are met in these searches. */
import { computed } from 'vue';
import { said } from '../../../lib/legalDuty.js';
import { useI18n } from '../../../i18n/index.js';

/** `searches` are what the server sent: each with its `origin`. */
const props = defineProps({ searches: { type: Array, required: true } });
const { locale } = useI18n();
const key = computed(() => [...new Map(props.searches.flatMap(({ origin }) => origin ?? []).map(({ from }) => [from.code, from])).values()]);
</script>

<template>
  <ul v-if="key.length > 0" class="key"><li v-for="from in key" :key="from.code"><i :class="`from-${from.code}`" aria-hidden="true" />{{ said(from, locale) }}</li></ul>
</template>

<style scoped>
.key { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.key li { display: inline-flex; align-items: center; gap: var(--space-2); }
.key i { inline-size: 22px; block-size: 0; border-block-end: 3px solid var(--teal-hue); }
.key .from-vocabulary { border-block-end: 3px dashed var(--amber-hue); }
.key .from-place { border-block-end: 3px dotted var(--azure-hue); }
.key .from-typed { border-block-end: 5px double var(--violet-hue); }
</style>
