<script setup>
/* How long what came from the providers is kept, kind by kind, and the forgetting of one person who asks for it. */
import { computed } from 'vue';
import DataTable from '../../../components/DataTable.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import PageSection from '../../../components/PageSection.vue';
import ResourceState from '../../../components/ResourceState.vue';
import UiButton from '../../../components/UiButton.vue';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { asWritten } from '../../../lib/bilingual.js';
import { inLanguage } from '../../../lib/legalWords.js';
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
const rows = computed(() => keeping.data.value.data.map((one) => ({ ...one, id: one.dataset })));
const long = ({ days }) => (days === null ? word('forever') : tn('enterprise.center.keeping.daysN', days, { n: n(days) }));
const whose = (row) => (row.whose !== null && row.whose !== 'company' ? word('byRule') : row.chosen_by ? word('chosen', { name: asWritten(row.chosen_by), at: formatDateTime(row.chosen_at, locale.value) }) : word('usual'));
const columns = computed(() => [{ key: 'name', label: word('what'), primary: true }, { key: 'days', label: word('days') }, { key: 'act', label: '' }]);
const why = () => ({ key: 'why', type: 'long', label: t('enterprise.center.whyLabel'), hint: t('enterprise.center.whyHint'), required: true, wide: true });
const change = (row) => dialog.ask({
    title: word('changeTitle', { what: named(row) }), body: word('shorter'), action: t('enterprise.center.steps.save'), said: word('changed'), danger: true,
    fields: [{ key: 'days', type: 'number', label: word('daysLabel'), hint: word('daysHint') }, why()], held: { days: row.chosen === null ? '' : String(row.chosen) },
    // What is no number goes as it was typed: the server says so, and nobody reads that it is kept that long.
    send: ({ days, ...body }) => api.put(`/keeping/${row.dataset}`, { days: days ? (Number.isNaN(Number(days)) ? days : Number(days)) : null, ...body }),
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
      <PageSection :title="word('what')" quiet framed>
        <DataTable :columns="columns" :rows="rows">
          <template #cell-name="{ row }"><span class="name">{{ named(row) }}</span></template>
          <template #cell-days="{ row }">{{ isolateFigures(long(row)) }}<span class="quiet">{{ isolateFigures(whose(row)) }}</span></template>
          <template #cell-act="{ row }"><UiButton size="sm" variant="ghost" :aria-label="`${word('change')}: ${named(row)}`" @click="change(row)">{{ word('change') }}</UiButton></template>
        </DataTable>
      </PageSection>
      <PageSection :title="word('forgetTitle')" :subtitle="word('forgetSays')"><UiButton size="sm" variant="danger" @click="forget">{{ word('forget') }}</UiButton></PageSection>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.name { font-weight: 600; }
.quiet { display: block; font-size: 14px; color: var(--text-muted); }
</style>
