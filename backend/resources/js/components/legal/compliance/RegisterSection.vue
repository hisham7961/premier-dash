<script setup>
/*
 * One register: its entries, the ones that need somebody first, and a way to add another.
 *
 * What is wrong with an entry is printed under its name, in the sentence the server found, because a
 * colour on a word says that something is wrong and never what.
 */
import { computed, ref, watch } from 'vue';
import DataTable from '../../DataTable.vue';
import EntryDates from './EntryDates.vue';
import PageSection from '../../PageSection.vue';
import ResourceState from '../../ResourceState.vue';
import StatusChip from '../../StatusChip.vue';
import TablePager from '../../TablePager.vue';
import UiButton from '../../UiButton.vue';
import UiInput from '../../UiInput.vue';
import { compliance as api } from '../../../api/endpoints.js';
import { useResource } from '../../../composables/useResource.js';
import { useI18n } from '../../../i18n/index.js';
import { entryName, entrySummary, pagerOf, recordPlace, referenceOf, said, toneOf } from '../../../lib/compliance.js';
import { formatList, formatNumber } from '../../../lib/format.js';

const props = defineProps({
    kind: { type: Object, required: true },
    entity: { type: Number, required: true },
    workspace: { type: String, required: true },
    mayWrite: { type: Boolean, default: false },
    /** Counts up when something was written, so the entries are asked for again. */
    version: { type: Number, default: 0 },
});
defineEmits(['add']);

const { t, locale } = useI18n();
const words = computed(() => ({ t, locale: locale.value }));

const search = ref('');
const ended = ref(false);
const page = ref(1);
const perPage = ref(25);

const entries = useResource((signal) => api.records(props.entity, {
    kind: props.kind.key, search: search.value, include_ended: ended.value ? 1 : null, page: page.value, per_page: perPage.value,
}, signal), { immediate: true });

watch([() => props.version, ended, page, perPage], () => entries.load());

let typing = null;
watch(search, () => {
    clearTimeout(typing);
    typing = setTimeout(() => { page.value = 1; entries.load(); }, 250);
});

function resize(size) {
    page.value = 1;
    perPage.value = size;
}

const meta = computed(() => entries.data.value?.meta ?? {});
const rows = computed(() => entries.data.value?.data ?? []);
/** Only a register too long to read at a glance offers a search. */
const long = computed(() => search.value !== '' || (props.kind.live ?? 0) + (props.kind.expired ?? 0) > 10);

const columns = computed(() => [
    { key: 'label', label: said(props.kind, locale.value), primary: true },
    { key: 'standing', label: t('legal.compliance.stands') },
    { key: 'dates', label: t('legal.compliance.dates') },
    { key: 'owner', label: t('legal.compliance.form.owner') },
]);

function wrong(record) {
    const names = Object.fromEntries(props.kind.fields.map((field) => [field.key, said(field, locale.value)]));

    return [
        ...record.findings.map((finding) => (locale.value === 'ar' ? finding.ar : finding.en)),
        ...(record.missing.length > 0 ? [t('legal.compliance.stillMissing', { fields: formatList(record.missing.map((key) => names[key] ?? key), locale.value) })] : []),
    ];
}
</script>

<template>
  <PageSection :title="said(kind, locale, 'plural')" framed>
    <template v-if="mayWrite" #actions>
      <UiButton size="sm" @click="$emit('add', kind)">{{ t('legal.compliance.addTo') }}</UiButton>
    </template>
    <div v-if="long" class="find">
      <UiInput v-model="search" type="search" :placeholder="t('legal.compliance.search')" :aria-label="t('legal.compliance.search')" />
    </div>
    <ResourceState :resource="entries" :rows="3">
      <DataTable :columns="columns" :rows="rows" :empty-text="t(search ? 'legal.compliance.noMatch' : 'legal.compliance.noEntries')">
        <template #cell-label="{ row }">
          <router-link :to="recordPlace(workspace, row.module, row.id, entity)" class="name">{{ entryName(kind, row, words) }}</router-link>
          <span v-if="!row.names_people && entrySummary(kind, row, words)" class="summary">{{ entrySummary(kind, row, words) }}</span>
          <span v-if="row.reference" class="summary">{{ referenceOf(kind, row, locale).label }} <bdi class="mono">{{ row.reference }}</bdi></span>
          <span v-for="line in wrong(row)" :key="line" class="wrong">{{ line }}</span>
        </template>
        <template #cell-standing="{ row }">
          <StatusChip :tone="toneOf(row.standing)" :label="said(row, locale, 'standing_label')" />
          <span v-if="!['active', 'retired', 'superseded'].includes(row.status)" class="summary">{{ said(row, locale, 'status_label') }}</span>
        </template>
        <template #cell-dates="{ row }"><EntryDates :record="row" :kind="kind" /></template>
        <template #cell-owner="{ row }">
          <bdi v-if="row.owner">{{ row.owner.name }}</bdi>
          <span v-else class="summary">{{ t('legal.compliance.nobody') }}</span>
        </template>
      </DataTable>
      <TablePager v-if="(meta.pages ?? 1) > 1" :meta="pagerOf(meta)" @page="page = $event" @per-page="resize" />
    </ResourceState>
    <div v-if="meta.ended > 0" class="ended">
      <UiButton size="sm" variant="ghost" @click="ended = !ended">
        {{ ended ? t('legal.compliance.hideEnded') : t('legal.compliance.showEnded', { n: formatNumber(meta.ended, { locale }) }) }}
      </UiButton>
    </div>
  </PageSection>
</template>

<style scoped>
.find { padding: 10px 12px; border-block-end: 1px solid var(--border); }
.find :deep(.input) { max-width: 22rem; }
.name { font-weight: 600; color: var(--text); text-decoration: none; }
.name:hover { text-decoration: underline; }
.summary { display: block; font-size: 13px; font-weight: 450; line-height: 1.7; color: var(--text-muted); }
.wrong { display: block; max-width: 34rem; margin-block-start: 2px; font-size: 13px; font-weight: 450; line-height: 1.7; color: var(--warning-text); }
.ended { padding: 6px 12px; border-block-start: 1px solid var(--border); }
@media (max-width: 640px) { .ended, .find { padding-inline: 0; border: 0; } }
</style>
