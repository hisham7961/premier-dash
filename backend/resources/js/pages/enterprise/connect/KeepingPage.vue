<script setup>
/*
 * How long what came from the providers is kept, kind by kind, and the forgetting of one person who asks for it.
 *
 * The page's question is answered before its register: thirty-two kinds of data were a table saying "Without an end, as
 * usual" thirty-two times, and the one reading that mattered — that nothing here is shortened — was nowhere in sight. The
 * usual length is now said once, large, and a row carries a length only where somebody set one. The forgetting of a
 * person is the second part of the same sheet, since a settings page is one sheet with sections.
 */
import { computed } from 'vue';
import DataTable from '../../../components/DataTable.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import LeadArea from '../../../components/layout/LeadArea.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import ResourceState from '../../../components/ResourceState.vue';
import Sheet from '../../../components/layout/Sheet.vue';
import SheetPart from '../../../components/layout/SheetPart.vue';
import UiButton from '../../../components/UiButton.vue';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { asWritten } from '../../../lib/bilingual.js';
import { inLanguage } from '../../../lib/legalWords.js';
import { isUsual, sameForAll } from '../../../lib/sameForAll.js';
import { isolateFigures } from '../../../components/figureText.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { useUiStore } from '../../../stores/ui.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.center.keeping.${key}`, values);
const api = useEnterpriseApi();
const keeping = useEnterpriseResource((ask) => ask('/keeping'));
const dialog = useDialog(keeping.load);
const named = (one) => inLanguage(locale.value, one.name, one.name_ar);
const n = (value) => formatNumber(value, { locale: locale.value });
const long = ({ days }) => (days === null ? word('forever') : tn('enterprise.center.keeping.daysN', days, { n: n(days) }));
const whose = (row) => (row.whose !== null && row.whose !== 'company' ? word('byRule') : row.chosen_by ? word('chosen', { name: asWritten(row.chosen_by), at: formatDateTime(row.chosen_at, locale.value) }) : word('usual'));
const rows = computed(() => (keeping.data.value?.data ?? []).map((one) => ({ ...one, id: one.dataset, kept: `${long(one)} · ${whose(one)}` })));

/*
 * The one column beside the name says the same thing on every kind of data until somebody shortens one. Said once over
 * the table it is the answer the page was asked; said thirty-two times it was the reason the answer could not be seen.
 */
const COLUMNS = [{ key: 'name', label: word('what') }, { key: 'kept', label: word('days') }, { key: 'act', label: '' }];
const grid = computed(() => sameForAll(COLUMNS, rows.value, {
    of: (row, key) => row[key] ?? null,
    said: (column, value, isUsualOne) => t(isUsualOne ? 'enterprise.ground.usualRow' : 'enterprise.ground.everyRow', { label: column.label, value }),
}));
const isQuiet = (row) => isUsual(row.kept, grid.value.usual.kept);
const hasKept = computed(() => grid.value.columns.some(({ key }) => key === 'kept'));
const forAll = computed(() => grid.value.forAll.map((one) => isolateFigures(one)));
/** Which kinds somebody set a length for: they are the news of this page, and the register is read for them. */
const theirs = computed(() => rows.value.filter((one) => one.chosen !== null));
/** The length that holds unless a row says otherwise; where every kind agrees, it is the whole answer. */
const usualLong = computed(() => (rows.value.length === 0 ? null : long(rows.value.find((one) => one.chosen === null) ?? rows.value[0])));
const finding = computed(() => (rows.value.length === 0 ? null
    : theirs.value.length === 0 ? word('allKept', { n: n(rows.value.length) })
        : word('someKept', { n: n(rows.value.length), differ: n(theirs.value.length) })));
const facts = computed(() => (theirs.value.length === 0 ? [] : [{ key: 'theirs', label: word('chosenFact'), metric: { state: 'ok', value: theirs.value.length }, kind: 'count' }]));

const columns = computed(() => [
    { key: 'name', width: '58%', label: word('what'), primary: true },
    ...(hasKept.value ? [{ key: 'kept', width: '28%', label: word('days'), nothing: (row) => isQuiet(row) }] : []),
    { key: 'act', width: '14%', label: '', align: 'end' },
]);
const why = () => ({ key: 'why', type: 'long', label: t('enterprise.center.whyLabel'), hint: t('enterprise.center.whyHint'), required: true, wide: true });
const change = (row) => dialog.ask({
    title: word('changeTitle', { what: named(row) }), body: word('shorter'), action: t('enterprise.center.steps.save'), said: word('changed'), danger: true,
    fields: [{ key: 'days', type: 'number', label: word('daysLabel'), hint: word('daysHint') }, why()], held: { days: row.chosen === null ? '' : String(row.chosen) },
    send: ({ days, ...body }) => api.put(`/keeping/${row.dataset}`, { days: days ? Number(days) : null, ...body }),
});
const forget = () => dialog.ask({
    title: word('forgetTitle'), body: `${word('forgetSays')} ${word('forgetWarns')}`, action: word('forget'), danger: true,
    fields: [
        { key: 'kind', type: 'choice', label: word('kind'), required: true, options: ['email', 'phone', 'account', 'number'].map((value) => ({ value, label: word(`kinds.${value}`) })) },
        { key: 'value', type: 'text', label: word('value'), required: true, wide: true },
    ],
    send: async (body) => { const { data } = await api.post('/forget', body); useUiStore().toast(word('forgotten', { n: n(data.rows) }), 'success'); return data; },
});
</script>

<template>
  <EnterprisePage :title="t('enterprise.center.pages.keeping')" :subtitle="word('subtitle')">
    <ResourceState :resource="keeping" :rows="10">
      <LeadArea v-if="rows.length > 0" :label="word('days')" :statement="usualLong" :facts="facts">
        <template #change><p class="reads">{{ finding }}</p></template>
      </LeadArea>
      <Sheet :title="word('what')" :notes="forAll">
        <SheetPart flush>
          <DataTable :columns="columns" :rows="rows">
            <template #cell-name="{ row }"><span class="name">{{ named(row) }}</span></template>
            <!--
                Where a kind is kept the usual length, the line over the table has already said so. It is still read out,
                so that whoever hears the page hears every row whole and never an empty cell.
            -->
            <template #cell-kept="{ row }"><span :class="isQuiet(row) ? 'asUsual' : 'figures'">{{ isolateFigures(row.kept) }}</span></template>
            <template #cell-act="{ row }"><UiButton size="sm" variant="ghost" :aria-label="`${word('change')}: ${named(row)}`" @click="change(row)">{{ word('change') }}</UiButton></template>
          </DataTable>
        </SheetPart>
        <SheetPart :title="word('forgetTitle')" :note="word('forgetSays')">
          <UiButton size="sm" variant="danger" @click="forget">{{ word('forget') }}</UiButton>
        </SheetPart>
      </Sheet>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
/* The sentence that explains the figure stands under it as a reading, never as the heading (SYSTEM, 28 December). */
.reads { margin: 0; max-inline-size: 60ch; color: var(--text-3); font-size: var(--type-1); line-height: var(--leading-body); }
.name { font-weight: 500; }
/* Said once over the table, so here it is for the ear alone. */
.asUsual { position: absolute; overflow: hidden; width: 1px; height: 1px; clip-path: inset(50%); }
</style>
