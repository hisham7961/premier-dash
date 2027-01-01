<script setup>
/*
 * Every paper of one legal entity, or of every one the reader may open: how many want something, and
 * the list to find one in.
 *
 * Each figure opens exactly the papers it counted, so nobody has to work out which filters it was.
 */
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import DotCount from '../../components/layout/DotCount.vue';
import DocumentRows from '../../components/legal/documents/DocumentRows.vue';
import Beads from '../../components/records/Beads.vue';
import EachCompany from '../../components/legal/EachCompany.vue';
import FigureText from '../../components/ui/FigureText.vue';
import FilterBar from '../../components/legal/FilterBar.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import Register from '../../components/layout/Register.vue';
import OpenableLink from '../../components/legal/OpenableLink.vue';
import ResourceState from '../../components/ResourceState.vue';
import SearchField from '../../components/legal/SearchField.vue';
import StateBlock from '../../components/StateBlock.vue';
import TablePager from '../../components/TablePager.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiInput from '../../components/UiInput.vue';
import UiSelect from '../../components/UiSelect.vue';
import UploadDialog from '../../components/legal/documents/UploadDialog.vue';
import { legal as api } from '../../api/endpoints.js';
import { useComing } from '../../composables/useComing.js';
import { useContractBeginning } from '../../composables/useContractBeginning.js';
import { useLegalList } from '../../composables/useLegalList.js';
import { useLegalEntity } from '../../composables/useLegalScope.js';
import { formatList } from '../../lib/format.js';
import { nameOf, viewOf } from '../../lib/legalWords.js';
import { useAuthStore } from '../../stores/auth.js';
import { useLegalVocabulary } from '../../stores/legalVocabulary.js';
import { useI18n } from '../../i18n/index.js';

const { t, tn, locale } = useI18n();
const router = useRouter();
const words = useLegalVocabulary();
const { entityId } = useLegalEntity();
const auth = useAuthStore();
const mayAdd = computed(() => auth.can('legal.manage_documents'));

words.ensure('documents', 'authorities');

/** What each figure asks for. The server counts the same papers. */
const VIEWS = {
    current: { state: 'active' },
    to_check: { state: 'active', awaiting_review: '1' },
    lapsing: { state: 'active', expiry: 'lapsing', authoritative_expiry: '1' },
    lapsed: { state: 'active', expiry: 'lapsed', authoritative_expiry: '1' },
    on_hold: { held: '1' },
};
const BEHIND = ['authority_id', 'state', 'issued_from', 'issued_to', 'expires_from', 'expires_to'];

const list = useLegalList(
    (entity, params, signal) => api.documents(entity, params, signal),
    ['q', 'classification', ...BEHIND, 'expiry', 'authoritative_expiry', 'awaiting_review', 'held'],
    ['place', 'form'],
    { several: true },
);
const { resource, meta, filters, rows, every } = list;
const isComing = useComing(resource);

const horizon = computed(() => words.read('documents')?.default_expiry_window_days ?? 60);
const viewName = (key) => t(`legal.document.view.${key}`, { n: horizon.value });

/**
 * The views as things that can be counted: each opens its own papers, and pressing the one that is open goes back to them all.
 * A view that holds nothing is no figure and no way on: those are named together in one line.
 */
const views = computed(() => {
    const summary = every.value ? null : meta.value?.summary;

    return summary ? [
        { key: 'current', name: viewName('current'), held: summary.current, hue: 'sky' },
        { key: 'to_check', name: viewName('to_check'), held: summary.awaiting_review, hue: 'lime' },
        { key: 'lapsing', name: viewName('lapsing'), held: summary.lapsing, hue: 'amber' },
        { key: 'lapsed', name: viewName('lapsed'), held: summary.lapsed, hue: 'coral' },
        { key: 'on_hold', name: viewName('on_hold'), held: summary.on_hold, hue: 'graphite' },
    ] : [];
});
const groups = computed(() => views.value.filter(({ held }) => held > 0));
const empty = computed(() => views.value.filter(({ held }) => held === 0).map(({ name }) => name));
const goTo = (key) => router.push(list.address(key ? VIEWS[key] : {}, { alone: true }));
/** What wants somebody first: a paper that has lapsed, or else one nobody has checked. */
const first = computed(() => {
    const summary = every.value ? null : meta.value?.summary;
    if (!summary || summary.lapsed + summary.awaiting_review === 0) return null;

    return summary.lapsed > 0
        ? { key: 'lapsed', label: viewName('lapsed'), held: summary.lapsed, lens: 'lapsed', hue: 'coral' }
        : { key: 'to_check', label: viewName('to_check'), held: summary.awaiting_review, lens: 'to_check' };
});

/** How many wait to be checked stands beside the count of them all, on a phone as well, unless it is what wants somebody first. */
const second = computed(() => (first.value?.lens === 'lapsed' ? groups.value.find(({ key }) => key === 'to_check') ?? null : null));
/** The dots are of the views the head does not say already. */
const rest = computed(() => groups.value.filter(({ key }) => key !== first.value?.lens && key !== second.value?.key));
const press = (key) => goTo(key === view.value ? null : key);

/** The same, company by company, where the list is of them all. */
const each = computed(() => [
    ['to_check', 'awaiting_review', 'warning'], ['lapsed', 'lapsed', 'danger'], ['lapsing', 'lapsing', 'warning'], ['current', 'current'], ['on_hold', 'on_hold'],
].map(([view, key, tone]) => ({ key, label: viewName(view), tone, opens: VIEWS[view] })));

/** There is a paper on file, whatever the filters leave of them. */
const hasAny = computed(() => meta.value !== null && (every.value ? meta.value.companies.some(({ counts }) => counts.total > 0) : meta.value.summary.total > 0));

const view = computed(() => viewOf(VIEWS, filters.value));
const narrowed = computed(() => list.narrowed() > 0);
/** What has ended and what waits to be checked have a count of their own in the head, lit while chosen: the head keeps the count of them all beside it. */
const isBeside = computed(() => [first.value, second.value].some((one) => one && one.key === view.value && one.held === meta.value?.total));
const held = computed(() => (isBeside.value ? meta.value.summary.total : meta.value?.total ?? null));
const heading = computed(() => {
    if (isBeside.value) return t('legal.document.all');
    if (view.value) return viewName(view.value);

    return t(narrowed.value ? 'legal.document.found' : 'legal.document.all');
});

/** What was looked for is named where nothing was found: the box of the state says one part of a view, and its count is not on the page then. */
const noMatch = computed(() => {
    const { awaiting_review: unchecked, expiry, held } = filters.value;
    const asked = unchecked ? 'to_check' : expiry || (held ? 'on_hold' : null);

    return [t('legal.document.noMatchTitle'), asked && VIEWS[asked] && viewName(asked)].filter(Boolean).join(': ');
});

const authorities = computed(() => (words.read('authorities') ?? []).map((row) => ({ value: row.id, label: nameOf(row, locale.value) })));
const states = computed(() => (words.read('documents')?.states ?? []).map((key) => ({ value: key, label: t(`legal.document.state.${key}`) })));

const notes = computed(() => {
    const { withheld_count: withheld = 0, not_searched_count: silent = 0, without_words_count: wordless = 0 } = meta.value ?? {};
    const unscanned = rows.value.filter((row) => row.scan_state === 'not_scanned').length;
    const waiting = rows.value.filter((row) => row.scan_state === 'waiting').length;

    return [
        groups.value.length > 0 && empty.value.length > 0 && !narrowed.value && t('legal.document.noneAre', { what: formatList(empty.value, locale.value) }),
        meta.value?.parties_visible === false && rows.value.some((row) => row.masked) && t('legal.document.namesWithheldWhy'),
        silent > 0 && tn('legal.document.notSearched', silent),
        wordless > 0 && tn('legal.document.withoutWords', wordless),
        withheld > 0 && tn('legal.document.withheldCount', withheld),
        unscanned > 0 && tn('legal.document.notScanned', unscanned),
        waiting > 0 && tn('legal.document.scanWaits', waiting),
    ].filter(Boolean);
});

const { dialog: drafting, draft } = useContractBeginning();
/** Contracts that are being written stand on a page of their own, reached from here. */
const DRAFTS = '/legal/documents/contracts';

const adding = ref(false);
function added(document) {
    adding.value = false;
    router.push({ name: 'legal.document', params: { document: document.id }, query: { entity: document.legal_entity_id } });
}
</script>

<template>
  <LegalPage :title="t('legal.document.title')" :subtitle="t('legal.document.subtitle')" entity several :follows="['place', 'form']">
    <template #actions>
      <template v-if="mayAdd && !every">
        <UiButton variant="primary" @click="adding = true">{{ t('legal.document.add') }}</UiButton>
        <UiButton variant="secondary" :loading="drafting.opening.value !== null" @click="draft(entityId)">{{ t('legal.contractText.begin.draft') }}</UiButton>
      </template>
      <OpenableLink :to="DRAFTS" class="all drafts">{{ t('legal.contractText.title') }}</OpenableLink>
    </template>

    <EachCompany v-if="every" :meta="meta" :address="list.address" :figures="each" />
    <Register
      :label="t('legal.document.title')"
      :noun="heading"
      :held="held"
      :notes="notes"
      :exception="first"
      :coming="isComing"
      :drawn="rest.length ? t('records.papersByView') : null"
      :on="view"
      @lens="press"
    >
      <template v-if="hasAny && rest.length" #drawing><Beads :model-value="view" :label="t('records.papersByView')" :groups="rest" :deep="7" picks :each="(n) => tn('records.eachBead', n)" @update:model-value="goTo" /></template>
      <template v-if="hasAny && rest.length && second" #second>
        <button type="button" class="second" :aria-pressed="view === second.key" @click="press(second.key)">
          <strong><FigureText :value="second.held" kind="count" /></strong><span>{{ second.name }}</span>
          <DotCount class="second__dots" :count="second.held" :lines="1" />
        </button>
      </template>
      <template #bar>
    <FilterBar v-if="isComing || (meta && (hasAny || narrowed))" :hidden="list.narrowed(BEHIND)">
      <SearchField
        id="documents-q"
        :label="t('legal.document.search')"
        :placeholder="t('legal.document.searchHint')"
        :model-value="filters.q"
        @update:model-value="list.set({ q: $event })"
      />
      <UiField :label="t('legal.document.kind')" for-id="documents-kind">
        <UiSelect
          id="documents-kind"
          :model-value="filters.classification"
          :placeholder="t('legal.document.anyKind')"
          :options="words.options('documents', 'categories', 'category_labels')"
          @update:model-value="list.set({ classification: $event })"
        />
      </UiField>
      <template #more>
        <UiField :label="t('legal.document.authority')" for-id="documents-authority">
          <UiSelect id="documents-authority" :model-value="filters.authority_id" :placeholder="t('legal.document.anyAuthority')" :options="authorities" @update:model-value="list.set({ authority_id: $event })" />
        </UiField>
        <UiField :label="t('legal.document.status')" for-id="documents-state">
          <UiSelect id="documents-state" :model-value="filters.state" :placeholder="t('legal.document.anyStatus')" :options="states" @update:model-value="list.set({ state: $event })" />
        </UiField>
        <UiField :label="t('legal.document.issuedFrom')" for-id="documents-issued-from">
          <UiInput id="documents-issued-from" type="date" :model-value="filters.issued_from" @update:model-value="list.set({ issued_from: $event })" />
        </UiField>
        <UiField :label="t('legal.document.issuedTo')" for-id="documents-issued-to">
          <UiInput id="documents-issued-to" type="date" :model-value="filters.issued_to" @update:model-value="list.set({ issued_to: $event })" />
        </UiField>
        <UiField :label="t('legal.document.endsFrom')" for-id="documents-ends-from">
          <UiInput id="documents-ends-from" type="date" :model-value="filters.expires_from" @update:model-value="list.set({ expires_from: $event })" />
        </UiField>
        <UiField :label="t('legal.document.endsTo')" for-id="documents-ends-to">
          <UiInput id="documents-ends-to" type="date" :model-value="filters.expires_to" @update:model-value="list.set({ expires_to: $event })" />
        </UiField>
      </template>
    </FilterBar>
        <router-link v-if="narrowed" :to="list.address({}, { alone: true })" class="all">{{ t('legal.document.showAll') }}</router-link>
      </template>
    <StateBlock
      v-if="resource.isReady.value && meta && !hasAny && !narrowed && rows.length === 0"
      state="empty"
      :title="auth.isFromOutside ? null : t('legal.document.emptyTitle')"
      :body="t(auth.isFromOutside ? 'legal.portal.assigned.none' : 'legal.document.emptyBody')"
    />
    <ResourceState v-else :resource="resource" :rows="6">
      <StateBlock v-if="rows.length === 0" state="empty" :title="noMatch" :body="t(auth.isFromOutside && !narrowed ? 'legal.portal.assigned.none' : 'legal.document.noMatchBody')" />
      <DocumentRows v-else :rows="rows" :several="every" />
    </ResourceState>

      <template #foot><TablePager v-if="resource.isReady.value && meta?.last_page > 1" :meta="meta" rows @page="list.set({ page: $event })" @per-page="list.set({ per_page: $event })" /></template>

    </Register>

    <UploadDialog v-if="!every" :open="adding" :entity="entityId" @close="adding = false" @added="added" />
    <LegalDialog :dialog="drafting" />
  </LegalPage>
</template>

<style scoped>
.all { font-size: var(--type-1); font-weight: var(--weight-word); color: inherit; text-decoration-line: underline; text-underline-offset: 3px; }
.drafts { align-self: center; }
.second { display: grid; justify-items: start; inline-size: 100%; gap: 0; min-block-size: 44px; padding: 0; border: 0; background: none; color: inherit; font: inherit; text-align: start; cursor: pointer; }
.second strong { font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.second > span { order: -1; font-size: var(--type-2); font-weight: var(--weight-word); color: var(--text-2); }
.second[aria-pressed='true'] > span { font-weight: var(--weight-name); color: var(--text); }
.second__dots { justify-self: stretch; margin-block-start: var(--space-2); }
@media (hover: hover) { .second:hover > span { text-decoration: underline; text-underline-offset: 4px; } }
@media (max-width: 640px) {
    .second { align-content: start; }
    .second strong { font-size: var(--type-5); }
    .second__dots { display: none; }
}
</style>
