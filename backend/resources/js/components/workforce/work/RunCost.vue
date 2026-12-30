<script setup>
/* What one attempt cost. Not known is said, and is not nought. */
import MoneyText from '../../MoneyText.vue';
import { useI18n } from '../../../i18n/index.js';

defineProps({ cost: { type: Object, default: null } });
const { t } = useI18n();
</script>

<template>
  <MoneyText v-if="cost?.amount != null && cost.currency" :value="cost.amount" :currency="cost.currency" :decimals="Number(cost.amount) === 0 ? 0 : null" />
  <span v-else>{{ t('workforce.work.runs.costUnknown') }}</span>
</template>
