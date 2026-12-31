<script setup>
/*
 * What one entity, or every one the reader may open, files with each authority: the next one to hand
 * in with how far it has come, then every filing with where it stands and what was heard back.
 */
import { computed, ref, shallowRef } from 'vue';
import { useRouter } from 'vue-router';
import DataTable from '../../components/DataTable.vue';
import DaysAway from '../../components/legal/DaysAway.vue';
import EachCompany from '../../components/legal/EachCompany.vue';
import FilingStairs from '../../components/legal/filings/FilingStairs.vue';
import FilingsTabs from '../../components/legal/filings/FilingsTabs.vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import OpenableLink from '../../components/legal/OpenableLink.vue';
import OpenableName from '../../components/OpenableName.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import OpenFiling from '../../components/legal/filings/OpenFiling.vue';
import RegisterAtRest from '../../components/legal/tax/RegisterAtRest.vue';
import ReportLink from '../../components/legal/ReportLink.vue';
import ResourceState from '../../components/ResourceState.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import TablePager from '../../components/TablePager.vue';
import Tile from '../../components/layout/Tile.vue';
import UiButton from '../../components/UiButton.vue';
import UiSelect from '../../components/UiSelect.vue';
import { filings as api } from '../../api/endpoints.js';
import { useLegalEntity } from '../../composables/useLegalScope.js';
import { useResting } from '../../composables/useResting.js';
import { useLegalList } from '../../composables/useLegalList.js';
import { inLocale } from '../../lib/bilingual.js';
import { companyOf, underItsCompany, withCompany } from '../../lib/everyCompany.js';
import { stepsOf } from '../../lib/filings.js';
import { formatDate, formatList, formatNumber } from '../../lib/format.js';
import { refusalsOf } from '../../lib/refusals.js';
import { onSignal } from '../../lib/signal.js';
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
const about = computed(() => [every.value && companyOf(next.value, locale.value), said(next.value, 'period'), said(next.value, 'authority')].filter(Boolean));

/* ── The register ──────────────────────────────────────────────────────────────────────── */

/** What is left out of the answer, for the one company or for each of them. */
const answers = (answer) => (every.value ? (answer?.companies ?? []).map(({ counts }) => counts) : [answer ?? {}]);
const each = computed(() => [
    { key: 'to_hand_in', label: t('legal.filing.toHandIn') },
    { key: 'total', label: t('legal.filing.onRecord') },
]);

const none = computed(() => rows.value.length === 0 && !filters.value.status);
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
/** How many stand where, counted only where the whole register is in this answer. */
const standings = computed(() => (filters.value.status || !(meta.value?.last_page === 1) ? [] : (meta.value.statuses ?? [])
    .map((one) => ({ key: one.key, label: said(one, 'label'), count: rows.value.filter(({ status }) => status === one.key).length }))
    .filter(({ count }) => count > 0)));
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
      <LeadArea v-if="next" form="step" :class="{ 'next--day': dated(next) }" :label="t('legal.filing.next')" :statement="dated(next) ? formatDate(next.due_on, locale) : said(next, 'obligation')" :finding="dated(next) ? null : t('legal.filing.noDate')">
        <FilingStairs :steps="stepsOf(next.status)" />
        <template #beside="{ grips }">
          <Tile v-bind="onSignal(auth.can('tax.prepare_returns') || auth.can('tax.approve_returns'))" :title="said(next, 'obligation')" :grips="grips">
            <p v-if="dated(next)" class="large"><DaysAway :on="next.due_on" /></p>
            <p v-for="one in about" :key="one" class="says"><bdi>{{ one }}</bdi></p>
            <p class="says"><b>{{ said(next, 'status_label') }}</b></p>
            <p class="act"><OpenableLink :to="page(next)">{{ t('legal.filing.see') }}</OpenableLink></p>
          </Tile>
        </template>
        <template #others>
          <Tile :title="t('legal.filing.onRecord')" hue="sky">
            <dl class="counts">
              <div><dt class="sr-only">{{ t('legal.filing.onRecord') }}</dt> <dd class="num total">{{ formatNumber(meta.total, { locale, decimals: 0 }) }}</dd></div>
              <div v-for="one in standings" :key="one.key"><dt>{{ one.label }}</dt> <dd class="num">{{ formatNumber(one.count, { locale, decimals: 0 }) }}</dd></div>
            </dl>
          </Tile>
        </template>
      </LeadArea>
      <LeadArea v-else-if="meta.total > 0 || filters.status" :label="t('legal.filing.next')" :statement="t('legal.filing.nothingNext')" />
    </template>

    <EachCompany v-if="every" :meta="meta" :address="register.address" :figures="each" />

    <ResourceState :resource="resource" :rows="6">
      <NothingYet v-if="none" :text="t(closed ? 'legal.filing.notOpen' : viewed ? 'legal.view.nothing' : auth.isFromOutside ? 'legal.portal.assigned.none' : 'legal.filing.none')">
        <UiButton v-if="mayOpen" variant="primary" :loading="opening" @click="begin">{{ t('legal.filing.open.title') }}</UiButton>
      </NothingYet>
      <Sheet v-else :title="t('legal.filing.register')">
        <template #acts>
          <UiSelect id="filing-stage" class="stage" :model-value="filters.status" :options="stages" :aria-label="t('legal.filing.stage')" @update:model-value="register.set({ status: $event })" />
        </template>
        <SheetPart flush><DataTable :columns="columns" :rows="rows" :row-to="page" :empty-text="t('legal.filing.noneLike')">
          <template #cell-what="{ row }">
            <OpenableName :to="page(row)" class="what" @click.stop><bdi>{{ said(row, 'obligation') }}</bdi></OpenableName>
            <span v-for="line in under(row)" :key="line" class="under"><bdi>{{ line }}</bdi></span>
          </template>
          <template #cell-company="{ row }"><bdi>{{ companyOf(row, locale) }}</bdi></template>
          <template #cell-authority="{ row }"><bdi>{{ said(row, 'authority') }}</bdi></template>
          <template #cell-due="{ row }">
            <span v-if="dated(row)" class="cell">
              <bdi>{{ formatDate(row.due_on, locale) }}</bdi>
              <DaysAway v-if="open(row)" class="days" :on="row.due_on" />
            </span>
            <span v-else class="quiet">{{ t(row.version > 1 ? 'legal.filing.amendmentUndated' : 'legal.filing.noDate') }}</span>
          </template>
          <template #cell-stage="{ row }"><span class="stands" :class="{ 'stands--no': row.status === 'rejected' }"><FilingStairs small :steps="stepsOf(row.status)" /> {{ said(row, 'status_label') }}</span></template>
        </DataTable></SheetPart>
        <TablePager v-if="meta?.last_page > 1" :meta="meta" @page="register.set({ page: $event })" @per-page="register.set({ per_page: $event })" />
      </Sheet>
      <ListNotes :notes="notes" />
      <ReportLink v-if="!none" report="legal_filings" :of="every ? 'every' : 'company'" />

      <p class="disclaimer">{{ meta?.disclaimer?.[locale] ?? meta?.disclaimer?.en }}</p>
    </ResourceState>

    <OpenFiling v-if="options" :open="asking" :options="options" @close="asking = false" @done="opened" />
  </LegalPage>
</template>

<style scoped>
/* The day is the figure of this page. */
.next--day :deep(.area__figure--words) { font-size: var(--figure-large); font-weight: var(--weight-lead); }
.large { margin: 0 0 var(--space-2); font-size: var(--figure-middle); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.large :deep(span) { font: inherit; color: inherit; }
.says { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.act { margin: auto 0 0; padding-block-start: var(--space-3); font-size: var(--type-1); font-weight: var(--weight-name); }
.act :deep(a) { color: inherit; }
.counts { display: grid; grid-template-columns: auto repeat(3, minmax(0, 1fr)); align-items: end; gap: var(--space-3) var(--space-5); margin: 0; font-size: var(--type-1); line-height: var(--leading-head); }
.counts dd { margin: 0; font-size: var(--figure-small); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.counts > :first-child { grid-row: 1 / span 2; align-self: start; }
.counts .total { font-size: var(--figure-large); }
.stage { flex: 0 1 15rem; }
.what { font-weight: var(--weight-name); color: var(--text); text-decoration: none; }
.what:hover { text-decoration: underline; }
.under, .days { display: block; margin-block-start: var(--space-1); font-size: var(--type-0); line-height: var(--leading-body); }
.under { font-weight: var(--weight-text); color: var(--text-2); }
.cell { display: inline-block; }
.stands { display: inline-flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); }
.stands--no { font-weight: var(--weight-name); color: var(--critical); }
.stands :deep(.is-bad) { background: var(--critical); }
.quiet { color: var(--text-2); }
.disclaimer { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
@media (max-width: 640px) {
    .cell { text-align: end; }
    .stands { justify-content: flex-end; }
    .stage { flex-basis: 100%; }
    .counts { grid-template-columns: auto repeat(2, minmax(0, 1fr)); }
    .counts > :first-child { grid-row-end: span 3; }
}
</style>
