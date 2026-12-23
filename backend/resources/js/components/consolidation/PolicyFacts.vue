<script setup>
/* What a policy says: the currency of the group, the rate each kind of figure takes, whose rates, and how years and other owners are treated. */
import { computed } from 'vue';
import FactList from '../legal/FactList.vue';
import { asCell } from '../../lib/consolidation.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({ policy: { type: Object, required: true } });

const { t, locale } = useI18n();

const facts = computed(() => [
    { key: 'currency', label: t('consolidation.policy.currency'), value: props.policy.currency },
    ...['balances_rate', 'flows_rate', 'equity_rate', 'rate_source', 'period_alignment', 'minority_method'].map((key) => ({
        key,
        label: t(`consolidation.policy.${key}`),
        value: asCell(props.policy[key], locale.value) ?? t('consolidation.policy.notSaid'),
        sentence: true,
        note: key === 'rate_source' ? props.policy.rate_company?.name : null,
    })),
]);
</script>

<template><FactList :facts="facts" /></template>
