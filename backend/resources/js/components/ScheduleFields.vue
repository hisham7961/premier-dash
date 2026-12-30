<script setup>
/* When a file is made by itself: its name, its kind, how often, and at which hour of the business day. */
import { computed } from 'vue';
import UiField from './UiField.vue';
import UiInput from './UiInput.vue';
import UiSelect from './UiSelect.vue';
import { CADENCES, ON_A_DAY_OF_THE_MONTH } from '../lib/reportSchedule.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    /** As `planFrom` makes it. */
    modelValue: { type: Object, required: true },
    formats: { type: Array, required: true },
});
const emit = defineEmits(['update:modelValue']);
const { t } = useI18n();
const field = (name) => computed({ get: () => props.modelValue[name], set: (value) => emit('update:modelValue', { ...props.modelValue, [name]: value }) });
const [name, format, cadence, hour, weekday, day] = ['name', 'format', 'cadence', 'hour', 'weekday', 'day_of_month'].map(field);

const formatOptions = computed(() => props.formats.map((id) => ({ value: id, label: id.toUpperCase() })));
const cadenceOptions = computed(() => CADENCES.map((id) => ({ value: id, label: t(`reports.cadence.${id}`) })));
/* Business time, not the reader's own clock: the server delivers on Kuwait hours. */
const hourOptions = Array.from({ length: 24 }, (_, at) => ({ value: at, label: `${String(at).padStart(2, '0')}:00` }));
const weekdayOptions = computed(() => [0, 1, 2, 3, 4, 5, 6].map((one) => ({ value: one, label: t(`weekday.${one}`) })));
/* Capped at the 28th, because a schedule set for the 31st would skip February in silence. */
const dayOptions = Array.from({ length: 28 }, (_, index) => ({ value: index + 1, label: String(index + 1) }));
</script>

<template>
  <div>
    <UiField :label="t('reports.saveName')" for-id="schedule-name"><UiInput id="schedule-name" v-model="name" maxlength="120" /></UiField>
    <div class="when">
      <UiField :label="t('reports.format')" for-id="schedule-format"><UiSelect id="schedule-format" v-model="format" :options="formatOptions" /></UiField>
      <UiField :label="t('reports.cadenceLabel')" for-id="schedule-cadence"><UiSelect id="schedule-cadence" v-model="cadence" :options="cadenceOptions" /></UiField>
      <UiField v-if="cadence === 'weekly'" :label="t('reports.weekdayLabel')" for-id="schedule-weekday"><UiSelect id="schedule-weekday" v-model="weekday" :options="weekdayOptions" /></UiField>
      <UiField v-if="ON_A_DAY_OF_THE_MONTH.includes(cadence)" :label="t('reports.dayLabel')" for-id="schedule-day"><UiSelect id="schedule-day" v-model="day" :options="dayOptions" /></UiField>
      <UiField :label="t('reports.hourLabel')" for-id="schedule-hour"><UiSelect id="schedule-hour" v-model="hour" :options="hourOptions" /></UiField>
    </div>
    <p class="t-body-sm when__note">{{ t('reports.scheduleTimezone') }}</p>
  </div>
</template>

<style scoped>
/* Which file and how often, and under them on which day and at which hour. Of three, the hour has a line of its own. */
.when { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-3); margin-block-start: var(--space-3); }
.when > :last-child:nth-child(odd) { grid-column: 1 / -1; }
.when__note { margin: var(--space-3) 0 0; color: var(--text-muted); }
</style>
