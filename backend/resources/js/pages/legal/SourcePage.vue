<script setup>
/*
 * One place the law is read from. Whether it is read in time leads, over the lane of its days; what changed in it and waits for
 * somebody stands beside on the signal, else what the source is. Under them one sheet: the texts on record, the copies, how it
 * is looked after, the changes that were settled and every reading.
 */
import { computed, ref, useId, watch } from 'vue';
import ActForm from '../../components/legal/ActForm.vue';
import ChangeRows from '../../components/legal/source/ChangeRows.vue';
import Copies from '../../components/legal/source/Copies.vue';
import FoundSource from '../../components/legal/search/FoundSource.vue';
import Gripping from '../../components/layout/Gripping.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import Looks from '../../components/legal/source/Looks.vue';
import PageComing from '../../components/layout/PageComing.vue';
import ReadingLane from '../../components/legal/source/ReadingLane.vue';
import ResourceState from '../../components/ResourceState.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import SourceCare from '../../components/legal/source/SourceCare.vue';
import SourceFacts from '../../components/legal/source/SourceFacts.vue';
import StateBlock from '../../components/StateBlock.vue';
import TextsOnRecord from '../../components/legal/source/TextsOnRecord.vue';
import Tile from '../../components/layout/Tile.vue';
import UiButton from '../../components/UiButton.vue';
import { lawSearch, legal, legalChanges, legalSources as api } from '../../api/endpoints.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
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
const looksName = useId();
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
/** What waits for a decision stands on the signal; what was settled is a part of the sheet. */
const waiting = computed(() => found.value.filter(({ state }) => state.code === 'open'));
/** That a change waits is on the record of the source, whether or not the list of its changes answers. */
const isWaiting = computed(() => waiting.value.length > 0 || source.value.undecided_changes > 0);
const settled = computed(() => found.value.filter(({ state }) => state.code !== 'open'));

const reload = () => [record, changes, copies, looks, seen].forEach((resource) => resource?.load());

/** A reading somebody asked for is over within a minute or two, and changes everything below it. */
const isBeingRead = computed(() => source.value?.reading.is_under_way === true);
useFollowing(record, () => isBeingRead.value);
watch(isBeingRead, (now, before) => { if (before && !now) reload(); });

/* ── What it is ────────────────────────────────────────────────────────────────────────── */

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
      <template #coming="{ state, told }"><PageComing :state="state" :told="told" @retry="record.load()" /></template>
      <ResourceState v-if="isEvidence" :resource="seen" :rows="8"><FoundSource v-if="seen.data.value" :found="seen.data.value" :place="source.jurisdiction" @changed="reload"><Copies :source="source" :copies="copies" :may-bring="mayKeep" @changed="reload" /></FoundSource></ResourceState>
      <Gripping v-else form="step" :wide="7">
        <template #lead="{ grips }">
          <Tile rank="lead" class="reads" :title="t('legal.source.reading')" :wide="12" :grips="grips">
            <p class="reads__word">{{ said(source.worded.health, locale) }}</p>
            <p class="reads__why">{{ said(source.health, locale) }}</p>
            <ReadingLane :source="source" />
            <section v-if="looks" class="reads__looks" :aria-labelledby="looksName">
              <h3 :id="looksName">{{ t('legal.source.looks') }}</h3>
              <Looks :looks="looks" />
            </section>
          </Tile>
        </template>
        <template #beside="{ grips }">
          <Tile v-if="isWaiting" rank="signal" :title="tn('legal.source.changesWaiting', source.undecided_changes)" :grips="grips">
            <ResourceState :resource="changes" :rows="2"><ChangeRows :changes="waiting" of-one /></ResourceState>
          </Tile>
          <Tile v-else hue="sky" :title="t('legal.source.about')" :grips="grips">
            <template v-if="mayKeep" #acts><UiButton size="sm" :loading="correcting && known.length === 0 && !places.error.value" @click="correcting = true">{{ t('legal.source.correct') }}</UiButton></template>
            <SourceFacts :facts="facts" :url="source.url" />
          </Tile>
        </template>
        <Tile v-if="isWaiting" hue="sky" :title="t('legal.source.about')">
          <template v-if="mayKeep" #acts><UiButton size="sm" :loading="correcting && known.length === 0 && !places.error.value" @click="correcting = true">{{ t('legal.source.correct') }}</UiButton></template>
          <SourceFacts :facts="facts" :url="source.url" />
        </Tile>
      </Gripping>

      <Sheet v-if="!isEvidence">
        <TextsOnRecord :source="source" :meta="meta" @changed="reload" />
        <Copies :source="source" :copies="copies" :may-bring="mayKeep" @changed="reload" />
        <SourceCare :source="source" @changed="reload" />
        <SheetPart v-if="settled.length > 0 || (changes.error.value && !isWaiting)" :title="t('legal.source.itsChanges')" beside>
          <ResourceState :resource="changes" :rows="2"><ChangeRows :changes="settled" of-one /></ResourceState>
        </SheetPart>
      </Sheet>

      <!-- One that was found and not entered: what changed in it and every reading of it stand under it, and its copies where the page itself does not answer. -->
      <Sheet v-else>
        <Copies v-if="seen.data.value === null && seen.error.value" :source="source" :copies="copies" :may-bring="mayKeep" @changed="reload" />
        <SheetPart v-if="found.length > 0 || changes.error.value" :title="t('legal.source.itsChanges')" beside><ResourceState :resource="changes" :rows="2"><ChangeRows :changes="found" of-one /></ResourceState></SheetPart>
        <SheetPart v-if="looks" :title="t('legal.source.looks')" beside><Looks :looks="looks" /></SheetPart>
      </Sheet>

      <ResourceState v-if="wasFound && !isEvidence" :resource="seen" :rows="4"><FoundSource v-if="seen.data.value" :found="seen.data.value" @changed="reload" /></ResourceState>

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
.reads :deep(.tile__body) { display: flex; flex-direction: column; }
.reads__word { margin: 0; font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.reads__why { max-width: 46ch; margin: var(--space-2) 0 var(--space-6); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.reads__looks { margin-block-start: var(--space-6); }
.reads__looks h3 { margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-2); }
</style>
