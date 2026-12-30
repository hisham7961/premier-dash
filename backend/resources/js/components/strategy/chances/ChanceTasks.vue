<script setup>
/* The tasks an opportunity gave: what is to be done, by whom and until when. A task is work inside the company. */
import { computed } from 'vue';
import RowList from '../../legal/RowList.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ one: { type: Object, required: true }, grips: { type: Object, default: () => ({}) } });
const emit = defineEmits(['ask']);
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.chances.work.${key}`, values);
const day = (value) => (value ? formatDate(value, locale.value) : null);
const tasks = computed(() => props.one.tasks.map((task) => ({
    key: task.id, name: task.title, to: task.is_mine ? `/legal/inbox?task=${task.id}` : null,
    about: [task.assigned_to ? word('forWhom', { name: asWritten(task.assigned_to) }) : word('forNobody'), task.target_on ? word('due', { day: day(task.target_on) }) : null], done: task.state === 'done',
})));
</script>

<template>
  <Tile :title="word('tasks')" :wide="12" :grips="grips">
    <RowList v-if="tasks.length > 0" bare :rows="tasks" />
    <p v-else class="note">{{ word('noTasks') }}</p>
    <p class="note">{{ word('tasksNote') }}</p>
    <template v-if="one.may.prepare && !one.is_settled" #foot><UiButton size="sm" @click="emit('ask', 'task')">{{ t('strategy.chances.form.task') }}</UiButton></template>
  </Tile>
</template>

<style scoped>
.note { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
