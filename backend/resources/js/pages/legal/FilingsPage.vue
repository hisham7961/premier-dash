<script setup>
/*
 * What one entity files with each authority: the next one to hand in, then every filing with where
 * it stands and what was heard back.
 */
import { computed, ref, shallowRef } from 'vue';
import { useRouter } from 'vue-router';
import DataTable from '../../components/DataTable.vue';
import DaysAway from '../../components/legal/DaysAway.vue';
import FactList from '../../components/legal/FactList.vue';
import FilingsTabs from '../../components/legal/filings/FilingsTabs.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import OpenFiling from '../../components/legal/filings/OpenFiling.vue';
import PageSection from '../../components/PageSection.vue';
import RegisterAtRest from '../../components/legal/tax/RegisterAtRest.vue';
import ResourceState from '../../components/ResourceState.vue';
import StatusChip from '../../components/StatusChip.vue';
import TablePager from '../../components/TablePager.vue';
import UiButton from '../../components/UiButton.vue';
import UiSelect from '../../components/UiSelect.vue';
import { filings as api } from '../../api/endpoints.js';
import { useLegalEntity } from '../../composables/useLegalScope.js';
import { useResting } from '../../composables/useResting.js';
import { useLegalList } from '../../composables/useLegalList.js';
import { inLocale } from '../../lib/bilingual.js';
import { STATUS_TONES } from '../../lib/filings.js';
import { formatDate, formatList } from '../../lib/format.js';
import { refusalsOf } from '../../lib/refusals.js';
import { useAuthStore } from '../../stores/auth.js';
import { useI18n } from '../../i18n/index.js';
import { useUiStore } from '../../stores/ui.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const router = useRouter();
const { entityId } = useLegalEntity();

const register = useLegalList((entity, params, signal) => api.list(entity, params, signal), ['status'], ['place']);
const { meta, rows, filters, resource, viewed } = register;

const said = (row, key) => inLocale(row, key, locale.value);
const page = (row) => ({ name: 'legal.filing', params: { filing: row.id } });
/** The duty's date was for the original. An amendment of it is not late by it. */
const dated = (row) => row.due_on !== null && row.version === 1;
const open = (row) => !['submitted', 'accepted', 'rejected'].includes(row.status);

/* ── The next one to hand in ───────────────────────────────────────────────────────────── */

const next = computed(() => meta.value?.next ?? null);
const facts = computed(() => [
    { key: 'period', label: t('legal.filing.period'), value: said(next.value, 'period') },
    { key: 'authority', label: t('legal.filing.authority'), value: said(next.value, 'authority') },
    { key: 'stage', label: t('legal.filing.stage'), value: said(next.value, 'status_label') },
]);

/* ── The register ──────────────────────────────────────────────────────────────────────── */

const none = computed(() => rows.value.length === 0 && !filters.status);
/** Filings are kept with the books: some of this entity's may be there and not be this reader's. */
const closed = computed(() => (meta.value?.books_closed ?? 0) > 0);
const several = computed(() => new Set(rows.value.map((row) => row.company_id)).size > 1);
const columns = computed(() => [
    { key: 'what', label: t('legal.filing.what'), primary: true },
    { key: 'authority', label: t('legal.filing.authority') },
    { key: 'due', label: t('legal.filing.due') },
    { key: 'stage', label: t('legal.filing.stage') },
]);
const stages = computed(() => [
    { value: '', label: t('legal.filing.anyStage') },
    ...(meta.value?.statuses ?? []).map((row) => ({ value: row.key, label: said(row, 'label') })),
]);
const under = (row) => [
    said(row, 'period'),
    row.version > 1 && t('legal.filing.versionOf', { n: row.version }),
    several.value && row.company,
].filter(Boolean);
const notes = computed(() => {
    const names = meta.value?.books_not_shown ?? [];

    return [
        names.length > 0 && t('legal.filing.notShown', { names: formatList(names, locale.value) }),
        closed.value && !none.value && t('legal.filing.notOpen'),
    ].filter(Boolean);
});

/* ── Opening one ───────────────────────────────────────────────────────────────────────── */

// Turned off, the returns on record are read and no new one is begun.
const rests = useResting('filings');
const mayOpen = computed(() => !rests.value && auth.can('legal.manage_obligations'));
const options = shallowRef(null);
const opening = ref(false);
const asking = ref(false);

async function begin() {
    if (opening.value) return;
    opening.value = true;

    try {
        options.value = (await api.options(entityId.value)).data;
        asking.value = true;
    } catch (error) {
        useUiStore().toast(refusalsOf(error, t, locale.value)[0], 'danger');
    } finally {
        opening.value = false;
    }
}

const opened = ({ id }) => router.push({ name: 'legal.filing', params: { filing: id } });
</script>

<template>
  <LegalPage :title="t('legal.filing.title')" :subtitle="t('legal.filing.subtitle')" entity :follows="['place']">
    <template v-if="mayOpen && meta && meta.total > 0" #actions>
      <UiButton variant="primary" :loading="opening" @click="begin">{{ t('legal.filing.open.title') }}</UiButton>
    </template>
    <FilingsTabs />
    <RegisterAtRest register="filings" still="return" />

    <template v-if="meta">
      <LeadFigure v-if="next" :label="t('legal.filing.next')" :statement="dated(next) ? formatDate(next.due_on, locale) : said(next, 'obligation')">
        <FactList :facts="facts" />
        <template #answer>
          <p v-if="dated(next)" class="next"><router-link :to="page(next)"><bdi>{{ said(next, 'obligation') }}</bdi></router-link> <DaysAway :on="next.due_on" /></p>
          <p v-else class="next"><router-link :to="page(next)">{{ t('legal.filing.see') }}</router-link> <span class="quiet">{{ t('legal.filing.noDate') }}</span></p>
        </template>
      </LeadFigure>
      <LeadFigure v-else-if="meta.total > 0 || filters.status" :label="t('legal.filing.next')" :statement="t('legal.filing.nothingNext')" />
    </template>

    <ResourceState :resource="resource" :rows="6">
      <NothingYet v-if="none" :text="t(closed ? 'legal.filing.notOpen' : viewed ? 'legal.view.nothing' : 'legal.filing.none')">
        <UiButton v-if="mayOpen" variant="primary" :loading="opening" @click="begin">{{ t('legal.filing.open.title') }}</UiButton>
      </NothingYet>
      <PageSection v-else :title="t('legal.filing.register')" framed>
        <template #actions>
          <UiSelect id="filing-stage" class="stage" :model-value="filters.status" :options="stages" :aria-label="t('legal.filing.stage')" @update:model-value="register.set({ status: $event })" />
        </template>
        <DataTable :columns="columns" :rows="rows" :row-to="page" :empty-text="t('legal.filing.noneLike')">
          <template #cell-what="{ row }">
            <router-link :to="page(row)" class="what" @click.stop><bdi>{{ said(row, 'obligation') }}</bdi></router-link>
            <span v-for="line in under(row)" :key="line" class="under"><bdi>{{ line }}</bdi></span>
          </template>
          <template #cell-authority="{ row }"><bdi>{{ said(row, 'authority') }}</bdi></template>
          <template #cell-due="{ row }">
            <span v-if="dated(row)" class="cell">
              <bdi>{{ formatDate(row.due_on, locale) }}</bdi>
              <DaysAway v-if="open(row)" class="away" :on="row.due_on" />
            </span>
            <span v-else class="quiet">{{ t(row.version > 1 ? 'legal.filing.amendmentUndated' : 'legal.filing.noDate') }}</span>
          </template>
          <template #cell-stage="{ row }"><StatusChip :tone="STATUS_TONES[row.status]" :label="said(row, 'status_label')" /></template>
        </DataTable>
        <TablePager v-if="meta?.last_page > 1" :meta="meta" @page="register.set({ page: $event })" @per-page="register.set({ per_page: $event })" />
      </PageSection>
      <ListNotes :notes="notes" />

      <p class="note">{{ meta?.disclaimer?.[locale] ?? meta?.disclaimer?.en }}</p>
    </ResourceState>

    <OpenFiling v-if="options" :open="asking" :options="options" @close="asking = false" @done="opened" />
  </LegalPage>
</template>

<style scoped>
.next { display: flex; flex-wrap: wrap; gap: 4px 12px; margin: 6px 0 0; font-size: 14px; line-height: 1.7; }
.next a { font-weight: 600; color: var(--brand-ink); }
.stage { flex: 0 1 15rem; }
.what { font-weight: 600; color: var(--text); text-decoration: none; }
.what:hover { color: var(--brand-ink); text-decoration: underline; }
.under { display: block; margin-block-start: 2px; font-size: 12.5px; line-height: 1.6; font-weight: 400; color: var(--text-muted); }
.away { display: block; margin-block-start: 2px; font-size: 12.5px; line-height: 1.6; }
.cell { display: inline-block; }
.quiet { color: var(--text-muted); }
.note { margin: 0; max-width: 46rem; font-size: 13px; line-height: 1.7; color: var(--text-muted); }
@media (max-width: 640px) {
    .cell { text-align: end; }
    .stage { flex-basis: 100%; }
}
</style>
