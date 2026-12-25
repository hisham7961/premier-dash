<script setup>
/* The data a guardian looked at: whether they were read, when last, and since when they are known where that is known of any. */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import StatusChip from '../../StatusChip.vue';
import { formatDate, formatDateTime } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { SOURCE_TONES } from '../../../lib/strategy/guard.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ sources: { type: Array, required: true } });
const { t, locale } = useI18n();
const word = (key) => t(`strategy.guard.guardians.${key}`);
/** The server's words for a source stand inside sentences too, so they begin small. Here they begin a cell. */
const opening = (said) => sentenceOf(said, locale.value).replace(/^\p{L}/u, (first) => first.toUpperCase());
const columns = computed(() => [
    { key: 'name', label: word('source'), primary: true }, { key: 'state', label: word('state') },
    { key: 'read', label: word('read') }, ...(props.sources.some((one) => one.read_back_to) ? [{ key: 'from', label: word('from') }] : []),
]);
const rows = computed(() => props.sources.map((one) => ({
    id: one.source, name: opening(one.name), state: opening(one.state_said), tone: SOURCE_TONES[one.state] ?? 'neutral',
    read: one.last_read ? formatDateTime(one.last_read, locale.value) : word('neverRead'), from: one.read_back_to ? formatDate(one.read_back_to, locale.value) : null,
})).map((row) => ({ ...row, from: row.from ?? t('strategy.parts.notKnown') })));
</script>

<template>
  <DataTable :columns="columns" :rows="rows" :state="rows.length === 0 ? 'empty' : 'ready'" :empty-text="word('noSources')">
    <template #cell-state="{ row }"><StatusChip :tone="row.tone" :label="row.state" /></template>
  </DataTable>
</template>
