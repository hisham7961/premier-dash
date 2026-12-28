<script setup>
/*
 * The files a malware scan found something in, and what becomes of each: kept shut, or destroyed.
 *
 * Nothing here opens one. The scanner itself stands above the list, because an empty list means one
 * thing where every file is looked at and nothing at all where none is.
 */
import { computed, onMounted, ref } from 'vue';
import ActForm from '../../components/legal/ActForm.vue';
import AlertBanner from '../../components/AlertBanner.vue';
import DataTable from '../../components/DataTable.vue';
import FactList from '../../components/legal/FactList.vue';
import PageBody from '../../components/PageBody.vue';
import PageHeader from '../../components/PageHeader.vue';
import PageSection from '../../components/PageSection.vue';
import ResourceState from '../../components/ResourceState.vue';
import StatusChip from '../../components/StatusChip.vue';
import TablePager from '../../components/TablePager.vue';
import UiButton from '../../components/UiButton.vue';
import { filesAside as api } from '../../api/endpoints.js';
import { fileSize } from '../../lib/closing.js';
import { formatDate, formatDateTime, formatNumber } from '../../lib/format.js';
import { inLanguage } from '../../lib/legalWords.js';
import { useI18n } from '../../i18n/index.js';
import { useListQuery } from '../../composables/useListQuery.js';
import { useResource } from '../../composables/useResource.js';

const { t, locale } = useI18n();

const { params, setPage, setPerPage } = useListQuery({ onChange: () => list.load() });
const list = useResource((signal) => api.list(params(), signal));
const rows = computed(() => list.data.value?.data ?? []);
const meta = computed(() => list.data.value?.meta ?? null);
onMounted(() => list.load());

const called = (one) => inLanguage(locale.value, one?.name, one?.name_ar);
const said = (one) => inLanguage(locale.value, one?.text, one?.text_ar);
const at = (moment) => (moment ? formatDateTime(moment, locale.value) : null);
const together = (...parts) => parts.filter(Boolean).join(locale.value === 'ar' ? '، ' : ', ');

/* ── The scanner ────────────────────────────────────────────────────────────────────────── */

const TONES = { off: 'neutral', connected: 'info', answering: 'positive', silent: 'danger' };
const scanner = computed(() => meta.value.scanner);

const about = computed(() => {
    const { engine, version, definitions_on: on, silent_since: since, waiting, waiting_since: oldest } = scanner.value;

    return [
        { key: 'engine', label: t('filesAside.engine'), value: engine ? [engine, version?.split('/')[0]].filter(Boolean).join(' ') : null },
        { key: 'definitions', label: t('filesAside.definitions'), value: on ? formatDate(on, locale.value) : null },
        { key: 'silent', label: t('filesAside.silentSince'), value: at(since) },
        {
            key: 'waiting',
            label: t('filesAside.waiting'),
            value: scanner.value.state.key === 'off' ? null : formatNumber(waiting, { locale: locale.value, decimals: 0 }),
            note: oldest ? t('filesAside.oldest', { at: at(oldest) }) : null,
        },
    ];
});

/* ── What it found ──────────────────────────────────────────────────────────────────────── */

const columns = computed(() => [
    { key: 'finding', label: t('filesAside.finding'), primary: true },
    { key: 'file', label: t('filesAside.file') },
    { key: 'place', label: t('filesAside.place') },
    { key: 'standing', label: t('filesAside.standing') },
    { key: 'acts', label: '' },
]);

const STANDINGS = { undecided: 'warning', kept: 'neutral', destroyed: 'neutral' };
const fileOf = (row) => row.name ?? t('filesAside.nameless', { type: (row.extension ?? '').toUpperCase() });

/* ── Deciding about one ─────────────────────────────────────────────────────────────────── */

/** `{ row, decision }`, or null where nothing is being decided. */
const deciding = ref(null);
const destroys = computed(() => deciding.value?.decision === 'destroyed');
const reason = computed(() => [{
    key: 'reason', type: 'long', required: true, label: t('filesAside.reason'), hint: t('filesAside.reasonHint', { n: meta.value.words.least }),
}]);

const facts = computed(() => {
    const row = deciding.value.row;

    return [
        { key: 'finding', label: t('filesAside.finding'), value: row.finding, mono: true },
        { key: 'engine', label: t('filesAside.foundBy'), value: [row.engine, row.engine_version?.split('/')[0]].filter(Boolean).join(' '), note: at(row.found_at) },
        { key: 'file', label: t('filesAside.file'), value: fileOf(row), sentence: row.name_withheld, note: fileSize(row.bytes, locale.value) },
        { key: 'place', label: t('filesAside.place'), value: called(row.place), sentence: true },
        { key: 'by', label: t('filesAside.broughtBy'), value: row.brought_by, note: at(row.brought_at) },
        { key: 'sha256', label: t('filesAside.sha256'), value: row.sha256, mono: true },
    ];
});
</script>

<template>
  <PageBody>
    <PageHeader :title="t('filesAside.title')" :subtitle="t('filesAside.subtitle')">
      <template #actions>
        <UiButton variant="ghost" :loading="list.isLoading.value" @click="list.load()">{{ t('app.refresh') }}</UiButton>
      </template>
    </PageHeader>

    <ResourceState :resource="list" :rows="6">
      <PageSection :title="t('filesAside.scanner')">
        <div class="scanner">
          <div class="scanner__state">
            <StatusChip :tone="TONES[scanner.state.key]" :label="called(scanner.state)" />
            <p>{{ said(scanner.state) }}</p>
          </div>
          <FactList :facts="about" />
        </div>
        <AlertBanner v-if="scanner.warning" class="old" tone="warning" :body="said(scanner.warning)" />
      </PageSection>

      <PageSection :title="t('filesAside.found')" framed>
        <DataTable :columns="columns" :rows="rows" :empty-text="t(scanner.state.key === 'off' ? 'filesAside.noneOff' : 'filesAside.none')">
          <template #cell-finding="{ row }">
            <bdi class="finding">{{ row.finding }}</bdi>
            <span class="under">{{ at(row.found_at) }}</span>
          </template>
          <template #cell-file="{ row }">
            <bdi v-if="row.name" class="file">{{ row.name }}</bdi>
            <span v-else>{{ fileOf(row) }}</span>
            <span class="under"><bdi>{{ fileSize(row.bytes, locale) }}</bdi></span>
          </template>
          <template #cell-place="{ row }">
            {{ called(row.place) }}
            <span class="under"><bdi>{{ together(row.brought_by, at(row.brought_at)) }}</bdi></span>
          </template>
          <template #cell-standing="{ row }">
            <StatusChip :tone="STANDINGS[row.standing.key]" :label="called(row.standing)" />
            <span v-if="row.decided_at" class="under"><bdi>{{ together(row.decided_by, at(row.decided_at)) }}</bdi></span>
            <span v-if="row.reason" class="under"><bdi>{{ row.reason }}</bdi></span>
          </template>
          <template #cell-acts="{ row }">
            <div v-if="row.may.keep || row.may.destroy" class="acts">
              <UiButton v-if="row.may.keep" size="sm" @click="deciding = { row, decision: 'kept' }">{{ t('filesAside.keep') }}</UiButton>
              <UiButton v-if="row.may.destroy" size="sm" variant="ghost" @click="deciding = { row, decision: 'destroyed' }">{{ t('filesAside.destroy') }}</UiButton>
            </div>
            <span v-for="why in row.why_not_destroyed" :key="why.key" class="under">{{ said(why) }}</span>
          </template>
        </DataTable>
      </PageSection>
      <TablePager v-if="meta.total > meta.per_page" :meta="meta" @page="setPage" @per-page="setPerPage" />

      <ActForm
        v-if="deciding"
        :open="deciding !== null"
        :danger="destroys"
        :title="t(destroys ? 'filesAside.destroyTitle' : 'filesAside.keepTitle')"
        :body="t(destroys ? 'filesAside.destroyBody' : 'filesAside.keepBody')"
        :action="t(destroys ? 'filesAside.destroyDo' : 'filesAside.keep')"
        :said="t(destroys ? 'filesAside.destroyed' : 'filesAside.kept')"
        :fields="reason"
        :send="(body) => api.decide(deciding.row.id, { ...body, decision: deciding.decision })"
        @done="list.load()"
        @close="deciding = null"
      >
        <FactList class="facts" :facts="facts" />
      </ActForm>
    </ResourceState>
  </PageBody>
</template>

<style scoped>
.scanner {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 280px), 1fr));
    gap: var(--space-3) var(--space-6);
    padding: var(--space-4) var(--space-4);
    background: var(--surface);
    border-radius: var(--radius-lg);
}
.scanner__state p { margin: var(--space-2) 0 0; max-width: 40rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.old { margin-block-start: var(--space-2); }
.finding { font-weight: 500; overflow-wrap: anywhere; }
.file { overflow-wrap: anywhere; }
.under { display: block; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); overflow-wrap: anywhere; }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); justify-content: flex-end; }
.facts { margin-block-end: var(--space-3); }
</style>
