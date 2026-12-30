<script setup>
/* The tables whose columns somebody explained once. To have one asked about again is a decision with a name under it. */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import PageSection from '../../PageSection.vue';
import ResourceState from '../../ResourceState.vue';
import UiButton from '../../UiButton.vue';
import { formatDate, formatList } from '../../../lib/format.js';
import { inLanguage } from '../../../lib/legalWords.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

/** `isQuiet`: no file was brought yet, so none is known, and the page has said so. */
defineProps({ isQuiet: Boolean });
const { t, locale } = useI18n();
const word = (key, more) => t(`enterprise.files.shapes.${key}`, more);
const center = useEnterpriseApi();
const shapes = useEnterpriseResource((ask) => ask('/files/shapes'));
const rows = computed(() => shapes.data.value?.data ?? []);
const dialog = useDialog(() => shapes.load());

const end = (row) => dialog.ask({
    title: word('endTitle', { name: row.name }), body: word('endBody'), action: word('end'), said: word('ended'), send: () => center.delete(`/files/shapes/${row.id}`),
});
const columns = () => [{ key: 'name', label: t('enterprise.files.shape.name'), primary: true }, { key: 'kind', label: t('enterprise.files.shape.kind') }, { key: 'columns', label: t('enterprise.files.shape.title') }, { key: 'confirmed_at', label: t('enterprise.files.history.state') }, { key: 'act', label: '' }];
</script>

<template>
  <PageSection v-if="!isQuiet || rows.length > 0 || shapes.state.value === 'error'" :title="word('title')" :subtitle="word('note')">
    <ResourceState :resource="shapes">
      <p v-if="rows.length === 0" class="t-body-sm none">{{ word('none') }}</p>
      <DataTable v-else :columns="columns()" :rows="rows" framed>
        <template #cell-name="{ row }"><bdi>{{ row.name }}</bdi></template>
        <template #cell-kind="{ row }">{{ inLanguage(locale, row.kind.name, row.kind.name_ar) }}</template>
        <template #cell-columns="{ row }"><bdi class="columns">{{ formatList(row.columns, locale) }}</bdi></template>
        <template #cell-confirmed_at="{ row }">{{ word('version', { n: row.version }) }}<br><span class="t-body-sm none">{{ word('by', { name: row.confirmed_by ?? '', day: formatDate(row.confirmed_at.slice(0, 10), locale) }) }}</span></template>
        <template #cell-act="{ row }"><UiButton size="sm" variant="ghost" @click="end(row)">{{ word('end') }}</UiButton></template>
      </DataTable>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </PageSection>
</template>

<style scoped>
.none { margin: 0; color: var(--text-muted); }
.columns { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; overflow-wrap: anywhere; max-inline-size: 42ch; }
</style>
