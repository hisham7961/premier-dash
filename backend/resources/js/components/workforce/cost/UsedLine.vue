<script setup>
/* What was taken beside money: calls, tokens, pages, searches, runs and time. What was not used is left out. */
import { computed } from 'vue';
import FactList from '../../legal/FactList.vue';
import { asLength } from '../../../lib/workforce/cost.js';
import { formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ used: { type: Object, required: true } });
const { t, tn, locale } = useI18n();
const facts = computed(() => ['calls', 'tokens', 'pages', 'searches', 'runs', 'seconds'].filter((key) => props.used[key] > 0).map((key) => ({
    key, label: t(`workforce.cost.used.${key}`), sentence: key === 'seconds', value: key === 'seconds' ? asLength(props.used[key], tn) : formatNumber(props.used[key], { locale: locale.value }),
})));
</script>

<template><FactList v-if="facts.length > 0" :facts="facts" /></template>
