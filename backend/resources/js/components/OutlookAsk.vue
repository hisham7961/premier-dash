<script setup>
/* The question of the forecasts: which figure, in periods of what size, how far, and by which way. It asks nothing itself. */
import UiField from './UiField.vue';
import UiSelect from './UiSelect.vue';
import { useI18n } from '../i18n/index.js';

defineProps({ metricOptions: { type: Array, required: true }, grainOptions: { type: Array, required: true }, horizonOptions: { type: Array, required: true }, methodOptions: { type: Array, required: true } });
const question = defineModel({ type: Object, required: true });
const { t } = useI18n();
</script>

<template>
    <!-- Four choices make the whole question, so all of them stand open beside the answer they change. -->
    <div class="ask" role="group" :aria-label="t('outlook.ask')">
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
    </div>
</template>

<style scoped>
.ask { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-3); }
.ask > :deep(.field:first-child), .ask > :deep(.field:last-child) { grid-column: 1 / -1; }
</style>
