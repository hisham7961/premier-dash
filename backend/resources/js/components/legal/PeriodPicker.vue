<script setup>
/*
 * Which filing period is being read: a calendar quarter or a calendar year, never "the last 30
 * days", which nobody files.
 */
import { computed, useId } from 'vue';
import BarField from '../frame/BarField.vue';
import UiField from '../UiField.vue';
import UiSelect from '../UiSelect.vue';
import { useFilingPeriod } from '../../composables/useLegalScope.js';
import { filingPeriodLabel } from '../../lib/filingPeriods.js';
import { useI18n } from '../../i18n/index.js';

defineProps({
    /** It narrows one part of a page, and stands in it. */
    inPlace: { type: Boolean, default: false },
});

const { periods, period, choose } = useFilingPeriod();
const { t } = useI18n();
const id = useId();

const options = computed(() => periods.map((row) => ({ value: row.key, label: filingPeriodLabel(row, t) })));
</script>

<template>
  <component :is="inPlace ? UiField : BarField" :label="t('legal.frame.period')" :for-id="id">
    <UiSelect :id="id" :model-value="period.key" :options="options" @update:model-value="choose" />
  </component>
</template>
