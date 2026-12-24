<script setup>
/* Work that was given out, a line each: for whom, until when, and whether it is done. */
import { computed } from 'vue';
import NothingYet from '../../legal/NothingYet.vue';
import RowList from '../../legal/RowList.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** What the tasks of the center answer with: `{ id, title, state, assigned_to, target_on }`. */
    tasks: { type: Array, required: true },
    empty: { type: String, required: true },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.board.work.${key}`, values);
const rows = computed(() => props.tasks.map((one) => ({
    key: one.id, name: one.title, done: ['done', 'cancelled'].includes(one.state),
    about: [one.assigned_to ? word('forWhom', { name: asWritten(one.assigned_to) }) : word('forNobody'), one.target_on ? word('due', { day: formatDate(one.target_on, locale.value) }) : null],
})));
</script>

<template>
  <RowList v-if="rows.length > 0" :rows="rows" />
  <NothingYet v-else :text="empty" />
</template>
