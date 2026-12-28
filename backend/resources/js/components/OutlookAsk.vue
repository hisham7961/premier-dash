<script setup>
/* The question of the forecasts: which figure, in periods of what size, how far, and by which way. It asks nothing itself. */
import FilterBar from './legal/FilterBar.vue';
import UiField from './UiField.vue';
import UiSelect from './UiSelect.vue';
import { useI18n } from '../i18n/index.js';

defineProps({ metricOptions: { type: Array, required: true }, grainOptions: { type: Array, required: true }, horizonOptions: { type: Array, required: true }, methodOptions: { type: Array, required: true } });
const question = defineModel({ type: Object, required: true });
const { t } = useI18n();
</script>

<template>
    <FilterBar class="ask">
        <UiField :label="t('outlook.figure')" for-id="outlook-metric">
            <UiSelect id="outlook-metric" v-model="question.metric" :options="metricOptions" />
        </UiField>
        <UiField :label="t('outlook.bucket')" for-id="outlook-grain">
            <UiSelect id="outlook-grain" v-model="question.grain" :options="grainOptions" />
        </UiField>
        <UiField :label="t('outlook.horizon')" for-id="outlook-horizon">
            <UiSelect id="outlook-horizon" v-model="question.horizon" :options="horizonOptions" />
        </UiField>
        <UiField :label="t('outlook.method')" for-id="outlook-method">
            <UiSelect id="outlook-method" v-model="question.method" :options="methodOptions" />
        </UiField>
    </FilterBar>
</template>

<style scoped>
.ask { flex: 1 1 auto; flex-direction: column; flex-wrap: nowrap; align-items: stretch; gap: var(--space-3); margin: 0; }
.ask > :deep(.field) { flex: 1 1 56px; flex-wrap: nowrap; max-block-size: 76px; }
.ask > :deep(.field) > .select { max-inline-size: none; }
</style>
