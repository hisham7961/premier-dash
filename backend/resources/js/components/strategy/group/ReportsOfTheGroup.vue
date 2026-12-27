<script setup>
/*
 * What companies come to together, out of finished reports of a group and out of nothing else. Whether one is a
 * consolidation by the accounting standard or books laid together for management stands beside its name.
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import FactList from '../../legal/FactList.vue';
import FigureValue from '../../FigureValue.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import ListNotes from '../../legal/ListNotes.vue';
import NothingYet from '../../legal/NothingYet.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import SaidLines from '../SaidLines.vue';
import StatusChip from '../../StatusChip.vue';
import { asWritten, inLocale, saidIn } from '../../../lib/bilingual.js';
import { callsBy } from '../../../lib/strategy/group.js';
import { formatDate, formatDateRange, formatList } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ state, said?, needs?, reports }` */
    told: { type: Object, required: true },
    scope: { type: Object, required: true },
});

const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.group.reports.${key}`, values);
const called = computed(() => callsBy(props.scope, locale.value));
const all = (ids) => (ids.length > 0 ? formatList(ids.map((id) => asWritten(called.value(id))), locale.value) : null);
const columns = computed(() => [
    { key: 'what', label: word('what'), primary: true },
    ...['companies', 'eliminations', 'adjustments', 'all'].map((key) => ({ key, label: word(key), numeric: true, align: 'end' })),
]);
const reports = computed(() => props.told.reports.map((one) => ({
    ...one, name: inLocale(one.group, 'name', locale.value), days: formatDateRange(one.period.from, one.period.to, locale.value), isFormal: one.kind.code === 'formal',
    rows: one.totals.map((row) => ({ ...row, id: row.what.code, what: saidIn(row.what, locale.value) })),
    facts: [
        { key: 'in', label: word('holds'), value: all(one.company_ids), sentence: true }, { key: 'part', label: word('inPart'), value: all(one.in_part_ids), sentence: true },
        { key: 'out', label: word('notInIt'), value: all(one.not_in_it_ids), sentence: true }, { key: 'done', label: word('finished'), value: formatDate(one.finished_at, locale.value) },
    ],
    notes: [one.is_complete ? null : word('incomplete'), one.is_reconciled ? null : word('unreconciled')].filter(Boolean),
    outside: Object.entries(one.owners ?? {}).map(([what, { outside }]) => ({ what, outside })),
})));
</script>

<template>
  <div class="reports">
    <NothingYet v-if="told.state === 'not_permitted'" :text="saidIn(told.needs, locale)" />
    <NothingYet v-else-if="reports.length === 0" :text="sentenceOf(told.said, locale)"><OpenableLink class="reports__way" to="/finance/consolidation">{{ word('toGroups') }}</OpenableLink></NothingYet>
    <template v-else>
      <SaidLines :said="told.said" />
      <article v-for="(one, at) in reports" :key="one.id">
        <header>
          <h3><bdi>{{ one.name }}</bdi></h3>
          <StatusChip :tone="one.isFormal ? 'info' : 'neutral'" :label="saidIn(one.kind, locale)" />
          <span>{{ one.days }}</span>
        </header>
        <SaidLines :said="one.said" />
        <FactList :facts="one.facts" />
        <!-- The newest is read here, and what older ones came to is behind a line. -->
        <FoldedPart :label="word('figures')" :open="at === 0">
          <DataTable :columns="columns" :rows="one.rows">
            <template v-for="column in columns.slice(1)" :key="column.key" #[`cell-${column.key}`]="{ row }"><FigureValue :metric="row[column.key]" /></template>
          </DataTable>
        </FoldedPart>
        <p v-for="share in one.outside" :key="share.what" class="reports__outside">{{ word(`outside.${share.what}`) }} <strong><FigureValue :metric="share.outside" /></strong></p>
        <ListNotes :notes="one.notes" />
        <OpenableLink class="reports__way" :to="`/finance/consolidation/${one.group.id}/reports/${one.id}`">{{ word('open') }}</OpenableLink>
      </article>
    </template>
  </div>
</template>

<style scoped>
.reports { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
.reports article { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); padding: var(--space-4); background: var(--surface); border-radius: var(--radius-lg); }
.reports header { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); font-size: var(--type-1); color: var(--text-muted); }
.reports h3 { margin: 0; font-size: var(--type-2); font-weight: 500; color: var(--text); }
.reports__outside { margin: 0; font-size: var(--type-1); color: var(--text-muted); }
.reports__outside strong { color: var(--text); }
.reports__way { display: inline-flex; align-items: center; justify-self: start; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
</style>
