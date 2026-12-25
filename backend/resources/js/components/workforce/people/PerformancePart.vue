<script setup>
/*
 * How good the work of an employee was where somebody checked it. It is told by the quality center of the workforce:
 * where that is not there yet, or not open to this reader, there is nothing here and nothing said about it.
 */
import { computed } from 'vue';
import FactList from '../../legal/FactList.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const props = defineProps({ one: { type: Object, required: true } });

const { t, locale } = useI18n();
const word = (key) => t(`workforce.people.employee.${key}`);
const read = useWorkforceResource((ask) => ask(`/performance/${props.one.id}`));
const isThere = computed(() => !(read.state.value === 'forbidden' || read.error.value?.status === 404));
const facts = computed(() => (read.data.value?.data.measures ?? []).map((one) => ({
    key: one.key, label: inLocale(one, 'name', locale.value), sentence: true, note: inLocale(one.why, 'text', locale.value) ?? inLocale(one.why, 'name', locale.value),
    value: one.value === null || one.value === undefined ? word('unknown') : formatNumber(one.value, { style: one.unit === 'share' ? 'percent' : 'decimal', maximumFractionDigits: 1 }),
})));
</script>

<template>
  <WorkforceRegion v-if="isThere" :title="word('performance')" :resource="read" :is-empty="(answer) => answer.data.measures.length === 0" :empty="word('performanceNone')">
    <FactList :facts="facts" />
    <OpenableLink class="way" :to="`/workforce/performance/${one.id}`">{{ word('performanceAll') }}</OpenableLink>
  </WorkforceRegion>
</template>

<style scoped>
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: 13.5px; font-weight: 600; color: var(--brand-ink); }
</style>
