<script setup>
/* What was taken beside money: calls, tokens, pages, searches, runs and time. What was not used is left out. */
import { computed } from 'vue';
import { asLength } from '../../../lib/workforce/cost.js';
import { formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ used: { type: Object, required: true } });
const { t, tn, locale } = useI18n();
const facts = computed(() => ['calls', 'tokens', 'pages', 'searches', 'runs', 'seconds'].filter((key) => props.used[key] > 0).map((key) => ({
    key, label: t(`workforce.cost.used.${key}`), value: key === 'seconds' ? asLength(props.used[key], tn) : formatNumber(props.used[key], { locale: locale.value }),
})));
</script>

<template>
  <dl v-if="facts.length > 0" class="used"><div v-for="fact in facts" :key="fact.key"><dt>{{ fact.label }}</dt><dd>{{ fact.value }}</dd></div></dl>
</template>

<style scoped>
.used { display: flex; flex-wrap: wrap; gap: var(--space-3) var(--space-6); margin: 0; font-size: var(--type-1); }
.used dt { color: var(--text-3); }
.used dd { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); font-variant-numeric: tabular-nums; }
</style>
