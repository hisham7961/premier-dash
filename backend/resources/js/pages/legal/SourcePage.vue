<script setup>
/*
 * One place the law is read from: whether it was read in time, what was recorded from it, and what
 * has changed in it.
 */
import { computed, ref, watch } from 'vue';
import ActForm from '../../components/legal/ActForm.vue';
import ChangeRows from '../../components/legal/source/ChangeRows.vue';
import Copies from '../../components/legal/source/Copies.vue';
import FactList from '../../components/legal/FactList.vue';
import FoundSource from '../../components/legal/search/FoundSource.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import Looks from '../../components/legal/source/Looks.vue';
import OptionalSection from '../../components/legal/OptionalSection.vue';
import PageSection from '../../components/PageSection.vue';
import ResourceState from '../../components/ResourceState.vue';
import SourceCare from '../../components/legal/source/SourceCare.vue';
import StateBlock from '../../components/StateBlock.vue';
import StatusChip from '../../components/StatusChip.vue';
import TextsOnRecord from '../../components/legal/source/TextsOnRecord.vue';
import UiButton from '../../components/UiButton.vue';
import { lawSearch, legal, legalChanges, legalSources as api } from '../../api/endpoints.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { formatDateTime } from '../../lib/format.js';
import { said } from '../../lib/legalDuty.js';
import { languageName, placeName, sourceBody, sourceFields } from '../../lib/legalSources.js';
import { useAuthStore } from '../../stores/auth.js';
import { useCompanyResource, useRecordId } from '../../composables/useLegalScope.js';
import { useFollowing } from '../../composables/useBooks.js';
import { useResource } from '../../composables/useResource.js';
import { useUiStore } from '../../stores/ui.js';
import { useI18n } from '../../i18n/index.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const id = useRecordId('source');
const mayKeep = computed(() => auth.can('legal.manage_jurisdictions'));

const record = useCompanyResource((signal) => api.one(id.value, signal), () => id.value);
const changes = useCompanyResource((signal) => legalChanges.list({ source_id: id.value, state: 'all' }, signal), () => id.value);
const copies = useCompanyResource((signal) => api.copies(id.value, signal), () => id.value);
/** How the platform read it is kept for whoever looks after the sources. */
const looks = auth.isFromOutside ? null : useCompanyResource((signal) => api.looks(id.value, signal), () => id.value);

const source = computed(() => record.data.value?.data ?? null);
/** What is known of one that was found and not entered. Until somebody takes it up it is the whole page. */
const wasFound = computed(() => source.value?.found_by_itself === true && !auth.isFromOutside);
const seen = useCompanyResource(async (signal) => (wasFound.value ? lawSearch.one(id.value, signal) : null), () => [id.value, wasFound.value].join());
const isEvidence = computed(() => wasFound.value && ['observed', 'rejected'].includes(source.value.review_state));
const meta = computed(() => record.data.value?.meta ?? {});
const title = computed(() => (source.value ? inLocale(source.value, 'name', locale.value) : t('legal.source.source')));
const found = computed(() => changes.data.value?.data ?? []);

const reload = () => [record, changes, copies, looks, seen].forEach((resource) => resource?.load());

/** A reading somebody asked for is over within a minute or two, and changes everything below it. */
const isBeingRead = computed(() => source.value?.reading.is_under_way === true);
useFollowing(record, () => isBeingRead.value);
watch(isBeingRead, (now, before) => { if (before && !now) reload(); });

/* ── What it is ────────────────────────────────────────────────────────────────────────── */

const when = (value) => (value ? formatDateTime(value, locale.value) : t('legal.source.never'));
const reads = computed(() => [
    { key: 'last', label: t('legal.source.lastRead'), value: when(source.value.last_checked_at) },
    { key: 'every', label: t('legal.source.often'), value: source.value.staleness_days ? tn('legal.source.everyDays', source.value.staleness_days) : t('legal.source.everyUnset') },
]);

const facts = computed(() => {
    const row = source.value;

    return [
        { key: 'place', label: t('legal.source.place'), value: placeName(row, locale.value) },
        { key: 'authority', label: t('legal.source.authority'), value: inLocale(row.authority, 'name', locale.value) },
        { key: 'kind', label: t('legal.source.kind'), value: said(row.worded.kind, locale.value) },
        { key: 'document', label: t('legal.source.document'), value: row.document_identifier },
        { key: 'language', label: t('legal.source.language'), value: languageName(row.original_language, locale.value) },
        { key: 'weight', label: t('legal.source.weight'), value: said(row.worded.trust_tier, locale.value) },
        { key: 'copies', label: t('legal.source.copies'), value: t(`legal.source.${row.text_is_permitted ? 'copyAllowed' : 'fingerprintOnly'}`), note: row.terms_note },
    ];
});

/** A link only for an address a browser opens as a page. */
const opens = computed(() => /^https?:\/\//i.test(source.value.url ?? ''));

/* ── Correcting it ─────────────────────────────────────────────────────────────────────── */

/** The places a source can speak for and their authorities are asked for only when somebody opens the form. */
const places = useResource(async (signal) => {
    const [found, authorities] = await Promise.all([api.places({}, signal), legal.authorities(signal)]);

    return { data: found.data, authorities: authorities.data };
});
const correcting = ref(false);
const known = computed(() => (places.data.value?.data ?? []).map(({ jurisdiction }) => jurisdiction));
watch(correcting, (open) => { if (open && !places.data.value) places.load(); });

const held = computed(() => ({
    ...source.value,
    jurisdiction_id: String(source.value.jurisdiction?.id ?? ''),
    authority_id: String(source.value.authority?.id ?? ''),
}));

function corrected(answer) {
    // A new address is a new place to read, so the permission to read the old one is gone.
    useUiStore().toast(answer.meta?.note ?? t('app.saved'), 'success');
    reload();
}
</script>

<template>
  <LegalPage :title="title">
    <StateBlock v-if="record.error.value?.status === 404" state="empty" :title="t('legal.source.notHere')" :body="t('legal.source.notHereBody')" :retryable="false" />
    <ResourceState v-else :resource="record" :rows="6">
      <ResourceState v-if="isEvidence" :resource="seen" :rows="8"><FoundSource v-if="seen.data.value" :found="seen.data.value" :place="source.jurisdiction" @changed="reload" /></ResourceState>
      <LeadFigure v-else :label="t('legal.source.reading')" :statement="said(source.worded.health, locale)">
        <FactList :facts="reads" />
        <template #answer>
          <p class="why">{{ said(source.health, locale) }}</p>
          <p v-if="source.undecided_changes > 0" class="waits"><StatusChip tone="warning" :label="tn('legal.source.changesWaiting', source.undecided_changes)" /></p>
        </template>
      </LeadFigure>

      <OptionalSection :title="t('legal.source.itsChanges')" :resource="changes" :count="found.length">
        <div class="framed"><ChangeRows :changes="found" of-one /></div>
      </OptionalSection>

      <TextsOnRecord v-if="!isEvidence" :source="source" :meta="meta" @changed="reload" />
      <Copies :source="source" :copies="copies" :may-bring="mayKeep" @changed="reload" />
      <SourceCare v-if="!isEvidence" :source="source" @changed="reload" />

      <PageSection v-if="!isEvidence" :title="t('legal.source.about')">
        <template v-if="mayKeep" #actions>
          <UiButton size="sm" @click="correcting = true">{{ t('legal.source.correct') }}</UiButton>
        </template>
        <div class="boxed">
          <FactList :facts="facts" />
          <p v-if="source.url" class="address">
            <span>{{ t('legal.source.address') }}</span>
            <a v-if="opens" :href="source.url" target="_blank" rel="noopener noreferrer" dir="ltr">{{ source.url }}</a>
            <bdi v-else dir="ltr">{{ source.url }}</bdi>
          </p>
        </div>
      </PageSection>

      <ResourceState v-if="wasFound && !isEvidence" :resource="seen" :rows="4"><FoundSource v-if="seen.data.value" :found="seen.data.value" @changed="reload" /></ResourceState>

      <PageSection v-if="looks" :title="t('legal.source.looks')"><Looks :looks="looks" /></PageSection>

      <ActForm
        :open="correcting && known.length > 0"
        :title="t('legal.source.correctOf', { name: asWritten(title) })"
        :action="t('app.save')"
        size="lg"
        :fields="sourceFields(meta.worded, known, places.data.value?.authorities ?? [], { t, locale })"
        :held="held"
        :send="(body) => api.correct(source.id, sourceBody(body, known))"
        @close="correcting = false"
        @done="corrected"
      />
    </ResourceState>
  </LegalPage>
</template>

<style scoped>
.why { margin: var(--space-2) 0 0; max-width: 34rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.waits { margin: var(--space-2) 0 0; }
.boxed { padding: var(--space-1) var(--space-4); background: var(--surface); border-radius: var(--radius-lg); }
.address { display: grid; gap: var(--space-1) var(--space-3); margin: 0; padding-block: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); border-block-start: 1px solid var(--border); }
.address span { color: var(--text-muted); }
.address a { justify-self: start; min-width: 0; color: var(--brand-ink); text-decoration-line: underline; overflow-wrap: anywhere; }
@media (min-width: 641px) {
    .framed { overflow: hidden; background: var(--surface); border-radius: var(--radius-lg); }
}
@media (min-width: 480px) {
    .address { grid-template-columns: minmax(0, 2fr) minmax(0, 3fr); }
}
</style>
