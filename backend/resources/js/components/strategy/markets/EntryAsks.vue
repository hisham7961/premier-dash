<script setup>
/* What going in takes, point by point: settled, open or not needed, and the work that was given out for it on the one task board. */
import { computed } from 'vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import RowList from '../../legal/RowList.vue';
import UiButton from '../../UiButton.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate, formatFacts } from '../../../lib/format.js';
import { labelOf, STATE_TONES } from '../../../lib/strategy/markets.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';

const props = defineProps({
    entry: { type: Object, required: true },
    mayPrepare: { type: Boolean, default: false },
});
const emit = defineEmits(['done']);
const { t, locale } = useI18n();
const center = useStrategyApi();
const word = (key, values) => t(`strategy.markets.entry.${key}`, values);
const dialog = useDialog(() => emit('done'));

const rows = computed(() => props.entry.newest.asks.map((ask) => ({ key: ask.key, ask, name: labelOf(ask, locale.value), quote: ask.note, state: labelOf(ask.state, locale.value), tone: STATE_TONES[ask.state.value] })));
const tasks = computed(() => props.entry.tasks.map((task) => ({
    key: task.id, name: task.title, to: `/legal/inbox?task=${task.id}`, about: [formatFacts([task.assigned_to ? word('taskOf', { name: asWritten(task.assigned_to) }) : word('taskOfNobody'), task.target_on ? word('taskBy', { day: formatDate(task.target_on, locale.value) }) : null], locale.value)],
})));
const give = (ask) => dialog.ask({
    title: word('giveTitle', { ask: labelOf(ask, locale.value) }), body: word('giveBody'), action: word('giveDo'), said: word('given'),
    fields: [{ key: 'detail', type: 'long', label: word('detail') }, { key: 'target_on', type: 'date', label: word('until') }],
    send: (body) => center.post(`/market-entries/${props.entry.id}/tasks`, { ...body, ask: ask.key }),
});
</script>

<template>
  <div class="asks">
    <RowList v-if="rows.length > 0" :rows="rows">
      <template v-if="mayPrepare" #acts="{ row }"><UiButton v-if="row.ask.state.value === 'open'" size="sm" variant="ghost" :aria-label="`${word('give')}: ${row.name}`" @click="give(row.ask)">{{ word('give') }}</UiButton></template>
    </RowList>
    <p v-else>{{ word('noAsks') }}</p>
    <section v-if="tasks.length > 0"><h3>{{ word('tasks') }}</h3><RowList :rows="tasks" /></section>
    <LegalDialog :dialog="dialog" />
  </div>
</template>

<style scoped>
.asks { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
.asks p { margin: 0; font-size: var(--type-1); color: var(--text-muted); }
.asks h3 { margin: 0 0 var(--space-2); font-size: var(--type-2); font-weight: 500; }
</style>
