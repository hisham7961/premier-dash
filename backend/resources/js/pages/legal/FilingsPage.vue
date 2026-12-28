<script setup>
/*
 * What one entity, or every one the reader may open, files with each authority: the next one to hand
 * in, then every filing with where it stands and what was heard back.
 */
import { computed, ref, shallowRef } from 'vue';
import { useRouter } from 'vue-router';
import DataTable from '../../components/DataTable.vue';
import DaysAway from '../../components/legal/DaysAway.vue';
import EachCompany from '../../components/legal/EachCompany.vue';
import FactList from '../../components/legal/FactList.vue';
import FilingsTabs from '../../components/legal/filings/FilingsTabs.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import OpenableName from '../../components/OpenableName.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import OpenFiling from '../../components/legal/filings/OpenFiling.vue';
import PageSection from '../../components/PageSection.vue';
import RegisterAtRest from '../../components/legal/tax/RegisterAtRest.vue';
import ReportLink from '../../components/legal/ReportLink.vue';
import ResourceState from '../../components/ResourceState.vue';
import StatusChip from '../../components/StatusChip.vue';
import TablePager from '../../components/TablePager.vue';
import UiButton from '../../components/UiButton.vue';
import UiSelect from '../../components/UiSelect.vue';
import OpenableLink from '../../components/legal/OpenableLink.vue';
import { filings as api } from '../../api/endpoints.js';
import { useLegalEntity } from '../../composables/useLegalScope.js';
import { useResting } from '../../composables/useResting.js';
import { useLegalList } from '../../composables/useLegalList.js';
import { inLocale } from '../../lib/bilingual.js';
import { companyOf, underItsCompany, withCompany } from '../../lib/everyCompany.js';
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

const register = useLegalList((entity, params, signal) => api.list(entity, params, signal), ['status'], ['place', 'form'], { several: true });
const { meta, rows, filters, resource, viewed, every } = register;

const said = (row, key) => inLocale(row, key, locale.value);
const page = (row) => ({ name: 'legal.filing', params: { filing: row.id }, query: underItsCompany(row, every.value) });
/** The duty's date was for the original. An amendment of it is not late by it. */
const dated = (row) => row.due_on !== null && row.version === 1;
const open = (row) => !['submitted', 'accepted', 'rejected'].includes(row.status);

/* ── The next one to hand in ───────────────────────────────────────────────────────────── */

const next = computed(() => meta.value?.next ?? null);
const facts = computed(() => [
    ...(every.value ? [{ key: 'company', label: t('legal.frame.company'), value: companyOf(next.value, locale.value) }] : []),
    { key: 'period', label: t('legal.filing.period'), value: said(next.value, 'period') },
    { key: 'authority', label: t('legal.filing.authority'), value: said(next.value, 'authority') },
    { key: 'stage', label: t('legal.filing.stage'), value: said(next.value, 'status_label') },
]);

/* ── The register ──────────────────────────────────────────────────────────────────────── */

/** What is left out of the answer, for the one company or for each of them. */
const answers = (answer) => (every.value ? (answer?.companies ?? []).map(({ counts }) => counts) : [answer ?? {}]);
const each = computed(() => [
    { key: 'to_hand_in', label: t('legal.filing.toHandIn') },
    { key: 'total', label: t('legal.filing.onRecord') },
]);

const none = computed(() => rows.value.length === 0 && !filters.status);
/** Filings are kept with the books: some of this entity's may be there and not be this reader's. */
const closed = computed(() => answers(meta.value).some(({ books_closed: count = 0 }) => count > 0));
const several = computed(() => new Set(rows.value.map((row) => row.company_id)).size > 1);
const columns = computed(() => withCompany([
    { key: 'what', label: t('legal.filing.what'), primary: true },
    { key: 'authority', label: t('legal.filing.authority') },
    { key: 'due', label: t('legal.filing.due') },
    { key: 'stage', label: t('legal.filing.stage') },
], every.value, t('legal.frame.company')));
const stages = computed(() => [
    { value: '', label: t('legal.filing.anyStage') },
    ...(meta.value?.statuses ?? []).map((row) => ({ value: row.key, label: said(row, 'label') })),
]);
const under = (row) => [
    said(row, 'period'),
    row.version > 1 && t('legal.filing.versionOf', { n: row.version }),
    several.value && !every.value && said(row, 'company'),
].filter(Boolean);
const notes = computed(() => {
    const names = answers(meta.value).flatMap(({ books_not_shown: left = [] }) => left);

    return [
        names.length > 0 && t('legal.filing.notShown', { names: formatList(names, locale.value) }),
        closed.value && !none.value && t('legal.filing.notOpen'),
    ].filter(Boolean);
});

/* ── Opening one ───────────────────────────────────────────────────────────────────────── */

// Turned off, the returns on record are read and no new one is begun.
const rests = useResting('filings');
const mayOpen = computed(() => !every.value && !rests.value && auth.can('tax.prepare_returns'));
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
  <LegalPage :title="t('legal.filing.title')" :subtitle="t('legal.filing.subtitle')" entity several :follows="['place', 'form']">
    <template v-if="mayOpen && meta && meta.total > 0" #actions>
      <UiButton variant="primary" :loading="opening" @click="begin">{{ t('legal.filing.open.title') }}</UiButton>
    </template>
    <FilingsTabs />
    <RegisterAtRest v-if="!every" register="filings" still="filed" />

    <template v-if="meta">
      <LeadFigure v-if="next" :label="t('legal.filing.next')" :statement="dated(next) ? formatDate(next.due_on, locale) : said(next, 'obligation')">
        <FactList :facts="facts" />
        <template #answer>
          <p v-if="dated(next)" class="next"><OpenableName :to="page(next)"><bdi>{{ said(next, 'obligation') }}</bdi></OpenableName> <DaysAway :on="next.due_on" /></p>
          <p v-else class="next"><OpenableLink :to="page(next)">{{ t('legal.filing.see') }}</OpenableLink> <span class="quiet">{{ t('legal.filing.noDate') }}</span></p>
        </template>
      </LeadFigure>
      <LeadFigure v-else-if="meta.total > 0 || filters.status" :label="t('legal.filing.next')" :statement="t('legal.filing.nothingNext')" />
    </template>

    <EachCompany v-if="every" :meta="meta" :address="register.address" :figures="each" />

    <ResourceState :resource="resource" :rows="6">
      <NothingYet v-if="none" :text="t(closed ? 'legal.filing.notOpen' : viewed ? 'legal.view.nothing' : auth.isFromOutside ? 'legal.portal.assigned.none' : 'legal.filing.none')">
        <UiButton v-if="mayOpen" variant="primary" :loading="opening" @click="begin">{{ t('legal.filing.open.title') }}</UiButton>
      </NothingYet>
      <PageSection v-else :title="t('legal.filing.register')" framed>
        <template #actions>
          <UiSelect id="filing-stage" class="stage" :model-value="filters.status" :options="stages" :aria-label="t('legal.filing.stage')" @update:model-value="register.set({ status: $event })" />
        </template>
        <DataTable :columns="columns" :rows="rows" :row-to="page" :empty-text="t('legal.filing.noneLike')">
          <template #cell-what="{ row }">
            <OpenableName :to="page(row)" class="what" @click.stop><bdi>{{ said(row, 'obligation') }}</bdi></OpenableName>
            <span v-for="line in under(row)" :key="line" class="under"><bdi>{{ line }}</bdi></span>
          </template>
          <template #cell-company="{ row }"><bdi>{{ companyOf(row, locale) }}</bdi></template>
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
      <ReportLink v-if="!none" report="legal_filings" :of="every ? 'every' : 'company'" />

      <p class="note">{{ meta?.disclaimer?.[locale] ?? meta?.disclaimer?.en }}</p>
    </ResourceState>

    <OpenFiling v-if="options" :open="asking" :options="options" @close="asking = false" @done="opened" />
  </LegalPage>
</template>

<style scoped>
.next { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-3); margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.next a { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.stage { flex: 0 1 15rem; }
.what { font-weight: 500; color: var(--text); text-decoration: none; }
.what:hover { color: var(--brand-ink); text-decoration: underline; }
.under { display: block; margin-block-start: var(--space-1); font-size: var(--type-0); line-height: var(--leading-body); font-weight: 400; color: var(--text-muted); }
.away { display: block; margin-block-start: var(--space-1); font-size: var(--type-0); line-height: var(--leading-body); }
.cell { display: inline-block; }
.quiet { color: var(--text-muted); }
.note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
@media (max-width: 640px) {
    .cell { text-align: end; }
    .stage { flex-basis: 100%; }
}
</style>
