<script setup>
/*
 * How a skill was used in this office lately: when, by whom, how it ended and how much of what it looked for was
 * there. What a use found is not told here; it stands with the work it was for.
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import StateMark from '../shared/StateMark.vue';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ of: 'yours'|'everybody', days, count, recent }` */
    uses: { type: Object, required: true },
});

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.skills.uses.${key}`, values);
const rows = computed(() => props.uses.recent.map((one, at) => ({ ...one, id: at, said: one.said === null ? null : saidIn(one.said, locale.value) })));
const columns = computed(() => [
    { key: 'when', label: word('when'), primary: true }, { key: 'who', label: word('who') }, { key: 'ended', label: word('ended'), prose: true },
    { key: 'took', label: word('took'), numeric: true, sentence: true }, { key: 'version', label: word('version'), numeric: true },
]);
const seconds = (ms) => word('seconds', { n: formatNumber(ms / 1000, { locale: locale.value, decimals: ms < 10_000 ? 1 : 0 }) });
</script>

<template>
  <p class="count">{{ uses.count === 0 ? word(`none.${uses.of}`, { days: uses.days }) : tn(`workforce.skills.uses.count.${uses.of}`, uses.count, { days: uses.days }) }}</p>
  <DataTable v-if="rows.length > 0" framed :columns="columns" :rows="rows" :most="8">
    <template #cell-when="{ row }">{{ formatDateTime(row.used_at, locale) }}</template>
    <template #cell-who="{ row }"><bdi v-if="row.employee">{{ inLocale(row.employee, 'name', locale) }}</bdi><template v-else>{{ word('byThemselves') }}</template></template>
    <template #cell-ended="{ row }"><StateMark of="use" :state="row.state" :why="row.said" /></template>
    <template #cell-took="{ row }">{{ row.took_ms === null ? word('notKnown') : seconds(row.took_ms) }}</template>
  </DataTable>
</template>

<style scoped>
.count { margin: 0 0 var(--space-2); }
</style>
