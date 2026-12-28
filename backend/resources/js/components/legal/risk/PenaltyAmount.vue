<script setup>
/*
 * What one risk costs, and what that figure rests on. An amount this reader may not see is withheld
 * by name: a blank would read as nothing to pay.
 */
import { computed } from 'vue';
import FigureValue from '../../FigureValue.vue';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    risk: { type: Object, required: true },
    /** Off where the label over the figure says already what it rests on. */
    saysBasis: { type: Boolean, default: true },
});

const { t } = useI18n();

/** One worked out from a rule carries the mark of an estimate already. The others need a word. */
const basis = computed(() => (!props.saysBasis || props.risk.penalty?.basis === 'expected' ? null : props.risk.penalty?.basis));
</script>

<template>
  <span v-if="risk.exposure_withheld" class="amount__quiet">{{ t('legal.risk.withheld') }}</span>
  <span v-else-if="risk.penalty?.currency == null" class="amount__quiet">{{ t('legal.risk.noAmount') }}</span>
  <span v-else class="amount">
    <FigureValue :metric="risk.penalty.figure" />
    <span v-if="basis" class="amount__basis">{{ t(`legal.risk.penaltyBasis.${basis}`) }}</span>
  </span>
</template>

<style scoped>
.amount { display: inline-grid; gap: 0; }
.amount__basis { font-size: var(--type-0); line-height: var(--leading-body); font-weight: 400; color: var(--text-3); }
.amount__quiet { color: var(--text-3); font-weight: 400; }
</style>
