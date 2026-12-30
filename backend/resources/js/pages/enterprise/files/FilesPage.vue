<script setup>
/* Statements and tables brought by hand: what came, what it is about, which tables are understood, and empty ones to fill in. */
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import DataTable from '../../../components/DataTable.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import KnownShapes from '../../../components/enterprise/files/KnownShapes.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import PageSection from '../../../components/PageSection.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StateBlock from '../../../components/StateBlock.vue';
import StatusChip from '../../../components/StatusChip.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { enterprise } from '../../../api/enterprise.js';
import { TONES } from '../../../lib/enterprise/files.js';
import { formatDate, formatDateRange, formatDateTime, formatNumber } from '../../../lib/format.js';
import { inLanguage } from '../../../lib/legalWords.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useDownload } from '../../../composables/useDownload.js';
import { useEnterpriseApi, useEnterpriseResource, useEnterpriseView } from '../../../composables/useEnterpriseView.js';
import { useWhileUnderWay } from '../../../composables/useWhileUnderWay.js';
import { useI18n } from '../../../i18n/index.js';

const { t, tn, locale } = useI18n();
const word = (key, more) => t(`enterprise.files.${key}`, more);
const named = (one) => (one ? inLanguage(locale.value, one.name, one.name_ar) : null);
const router = useRouter();
const center = useEnterpriseApi();
const { scope } = useEnterpriseView();

const older = ref([]);
const next = ref(null);
const files = useEnterpriseResource(async (ask) => { const answer = await ask('/files'); older.value = []; next.value = answer.data.next; return answer; });
const now = computed(() => files.data.value?.data ?? null);
const rows = computed(() => [...(now.value?.files ?? []), ...older.value]);
const isLoadingMore = ref(false);

async function more() {
    const whose = scope.value.id;
    isLoadingMore.value = true;
    try {
        const { data } = await enterprise.get(scope.value, '/files', { before: next.value });
        // Another company was chosen in the meantime.
        if (scope.value?.id === whose) { older.value = [...older.value, ...data.files]; next.value = data.next; }
    } finally {
        isLoadingMore.value = false;
    }
}

useWhileUnderWay(() => older.value.length === 0 && rows.value.some(({ state }) => ['looking', 'taking', 'undoing'].includes(state.key)), () => files.load());

const open = (id) => ({ path: `/enterprise/integrations/files/${id}`, query: { entity: scope.value?.id } });
const dialog = useDialog();
const options = (list) => list.map((one) => ({ value: one.key ?? String(one.id), label: named(one) }));
const LETTERS = ['utf_8', 'windows_1256', 'iso_8859_6', 'windows_1252'];
const zones = () => Intl.supportedValuesOf('timeZone').map((zone) => ({ value: zone, label: zone }));

const nameOne = () => dialog.ask({
    title: word('source.open'), action: word('source.act'), said: word('source.done'), body: now.value.sources.length === 0 ? word('bring.first') : null,
    held: { zone: 'Asia/Kuwait' },
    fields: [
        { key: 'name', type: 'text', required: true, label: word('source.name'), hint: word('source.nameHint') },
        { key: 'kind', type: 'choice', required: true, label: word('source.kind'), options: options(now.value.source_kinds) },
        { key: 'currency', type: 'text', label: word('source.currency'), hint: word('source.currencyHint') },
        { key: 'zone', type: 'choice', required: true, label: word('source.zone'), options: zones() },
    ],
    send: (body) => center.post('/files/sources', body),
    after: () => files.load(),
}, 'source');

const bring = (source = null) => dialog.ask({
    title: word('bring.title'), action: word('bring.look'), said: null,
    body: word('bring.accepts', { size: formatNumber(Math.floor(now.value.most_bytes / 1048576), { locale: locale.value }), rows: formatNumber(now.value.most_rows, { locale: locale.value }) }),
    held: { source: source ?? (now.value.sources.length === 1 ? String(now.value.sources[0].id) : '') },
    fields: [
        { key: 'source', type: 'choice', required: true, label: word('bring.source'), options: options(now.value.sources) },
        { key: 'kind', type: 'choice', label: word('bring.kind'), placeholder: word('bring.kindSelf'), options: options(now.value.kinds) },
        { key: 'file', type: 'file', required: true, label: word('bring.file'), accept: now.value.accepts.join(',') },
        { key: 'letters', type: 'choice', label: word('bring.letters'), placeholder: word('bring.lettersSelf'), options: LETTERS.map((value) => ({ value, label: word(`bring.letterKinds.${value}`) })) },
    ],
    send: (body) => {
        const form = new FormData();
        Object.entries(body).forEach(([key, value]) => { if (value !== null && value !== '') form.append(key, value); });

        return center.post('/files', form);
    },
    after: (answer) => router.push(open(answer.data.id)),
}, 'bring');

const template = ref('');
const { fetching, download } = useDownload();
const fetchTemplate = () => download(() => center.raw(`/files/kinds/${template.value}/template`, { language: locale.value }), `${template.value}.csv`);

const columns = computed(() => [
    { key: 'name', label: word('history.name'), primary: true }, { key: 'source', label: word('history.about') }, { key: 'kind', label: word('history.holds') },
    { key: 'days', label: word('history.days'), nowrap: true }, { key: 'rows', label: word('history.rows') }, { key: 'state', label: word('history.state') }, { key: 'at', label: word('history.when'), nowrap: true },
]);
const about = computed(() => [
    { key: 'name', label: word('source.name'), primary: true }, { key: 'kind', label: word('source.kind') }, { key: 'currency', label: word('source.currency') }, { key: 'covered', label: word('history.days') }, { key: 'act', label: '' },
]);
const daysOf = ({ from, to }) => (from === null ? null : from === to ? formatDate(from, locale.value) : formatDateRange(from, to, locale.value));
const inFile = ({ fresh, refused }) => [fresh > 0 ? tn('enterprise.files.history.fresh', fresh) : null, refused > 0 ? tn('enterprise.files.history.refused', refused) : null].filter(Boolean);
</script>

<template>
  <EnterprisePage :title="word('pages.files')" :subtitle="word('subtitle')">
    <template #actions>
      <template v-if="now !== null">
        <UiButton :loading="dialog.opening.value === 'source'" :variant="now.sources.length === 0 ? 'primary' : 'secondary'" @click="nameOne">{{ word('source.open') }}</UiButton>
        <UiButton v-if="now.sources.length > 0" variant="primary" @click="bring()">{{ word('bring.title') }}</UiButton>
      </template>
    </template>

    <ResourceState :resource="files">
      <PageSection :title="word('history.title')" :quiet="rows.length === 0">
        <StateBlock v-if="rows.length === 0" state="empty" :title="word('history.none')" :body="now.sources.length === 0 ? word('bring.first') : null" />
        <template v-else>
          <DataTable :columns="columns" :rows="rows" :row-to="(row) => open(row.id)" framed>
            <template #cell-name="{ row }"><router-link class="name" :to="open(row.id)" @click.stop><bdi>{{ row.name }}</bdi></router-link></template>
            <template #cell-source="{ row }"><bdi>{{ row.source?.name }}</bdi></template>
            <template #cell-kind="{ row }">{{ named(row.kind) }}</template>
            <template #cell-days="{ row }">{{ daysOf(row) }}</template>
            <template #cell-rows="{ row }"><span v-for="said in inFile(row.rows)" :key="said" class="said">{{ said }}</span></template>
            <template #cell-state="{ row }"><StatusChip :tone="TONES[row.state.key] ?? 'neutral'" :label="named(row.state)" /></template>
            <template #cell-at="{ row }">{{ formatDateTime(row.looked?.at, locale) }}</template>
          </DataTable>
          <UiButton v-if="next !== null" class="more" size="sm" :loading="isLoadingMore" @click="more">{{ word('history.more') }}</UiButton>
        </template>
      </PageSection>

      <PageSection v-if="now.sources.length > 0" :title="word('sources.title')">
        <DataTable :columns="about" :rows="now.sources" framed>
          <template #cell-name="{ row }"><bdi>{{ row.name }}</bdi></template>
          <template #cell-kind="{ row }">{{ named(row.kind) }}</template>
          <template #cell-covered="{ row }">{{ row.covered_to ? word('source.covered', { day: formatDate(row.covered_to, locale) }) : row.has_files ? '' : word('source.none') }}</template>
          <template #cell-act="{ row }"><UiButton size="sm" variant="ghost" :aria-label="`${word('bring.title')}: ${row.name}`" @click="bring(String(row.id))">{{ word('bring.title') }}</UiButton></template>
        </DataTable>
      </PageSection>

      <KnownShapes :is-quiet="rows.length === 0" />

      <PageSection :title="word('templates.title')" :subtitle="word('templates.note')">
        <div class="template">
          <UiField :label="word('templates.kind')" for-id="template"><UiSelect id="template" v-model="template" :placeholder="word('shape.choose')" :options="options(now.kinds)" /></UiField>
          <UiButton :disabled="template === ''" :loading="fetching !== null" @click="fetchTemplate">{{ word('templates.get') }}</UiButton>
        </div>
      </PageSection>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.name { font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
.said { display: block; font-variant-numeric: tabular-nums; }
.more { margin-block-start: var(--space-3); }
.template { display: flex; flex-wrap: wrap; align-items: end; gap: var(--space-3); }
.template > :first-child { flex: 1 1 240px; max-inline-size: 420px; }
</style>
