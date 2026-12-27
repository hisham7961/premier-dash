<script setup>
/*
 * Where the law is published, what was read there, and what no longer says what is on record.
 *
 * Nothing on this page changes a rule. A changed text waits for a person, and what follows from it
 * is decided on that text's own page.
 */
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import ActForm from '../../components/legal/ActForm.vue';
import ChangeFeed from '../../components/legal/source/ChangeFeed.vue';
import CompanySearch from '../../components/legal/search/CompanySearch.vue';
import DisagreeingRules from '../../components/legal/source/DisagreeingRules.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import FoundPages from '../../components/legal/search/FoundPages.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import PageSection from '../../components/PageSection.vue';
import PlacesSigned from '../../components/legal/source/PlacesSigned.vue';
import ResourceState from '../../components/ResourceState.vue';
import SearchRules from '../../components/legal/search/SearchRules.vue';
import SegmentedTabs from '../../components/SegmentedTabs.vue';
import SettledEarlier from '../../components/legal/source/SettledEarlier.vue';
import SourceTable from '../../components/legal/source/SourceTable.vue';
import StateBlock from '../../components/StateBlock.vue';
import TextsAskedFor from '../../components/legal/source/TextsAskedFor.vue';
import UiButton from '../../components/UiButton.vue';
import UncomparedTexts from '../../components/legal/source/UncomparedTexts.vue';
import { legalSources as api } from '../../api/endpoints.js';
import { isolateFigures } from '../../components/figureText.js';
import { counted } from '../../lib/legalDuty.js';
import { sourceBody, sourceFields } from '../../lib/legalSources.js';
import { useAddressFilters } from '../../composables/useAddressFilters.js';
import { useAuthStore } from '../../stores/auth.js';
import { useCompanyResource, useLegalView } from '../../composables/useLegalScope.js';
import { useLegalVocabulary } from '../../stores/legalVocabulary.js';
import { useI18n } from '../../i18n/index.js';

const { t, tn, locale } = useI18n();
const route = useRoute();
const auth = useAuthStore();

const { view, viewed } = useLegalView(['place']);
const asked = () => JSON.stringify(view.value);
const list = useCompanyResource((signal) => api.all(view.value, signal), asked);
const signed = useCompanyResource((signal) => api.places(view.value, signal), asked);

const sources = computed(() => list.data.value?.data ?? []);
const worded = computed(() => list.data.value?.meta.worded ?? {});
const places = computed(() => signed.data.value?.data ?? []);
const levels = computed(() => signed.data.value?.meta?.support_levels ?? []);

const mayKeep = computed(() => auth.can('legal.manage_jurisdictions'));
const mayDecide = computed(() => auth.can('legal.approve_rules'));

/* ── What waits, and what nobody can rely on ───────────────────────────────────────────── */

const waiting = computed(() => sources.value.reduce((sum, row) => sum + row.undecided_changes, 0));
const inState = (code) => sources.value.filter((row) => row.health.code === code).length;
const lines = computed(() => [
    ['onTime', inState('current')],
    ['overdue', inState('overdue')],
    ['outOfReach', inState('out_of_reach')],
    ['notWatched', inState('not_watched')],
].filter(([, n]) => n > 0).map(([words, n]) => isolateFigures(tn(`legal.source.${words}`, n))));

const { filters, set, address } = useAddressFilters(['changes', 'part']);

/** What a person entered, what was found without anybody, and where that is looked for. One asks nothing for another. */
const PARTS = ['record', 'found', 'looking'];
const part = computed(() => (!auth.isFromOutside && PARTS.includes(filters.value.part) ? filters.value.part : 'record'));
const router = useRouter();
/** What narrowed one part is not what narrows the next. */
const turnTo = (to) => router.replace({ ...address({}), query: Object.fromEntries(Object.entries({ entity: route.query.entity, part: to === 'record' ? undefined : to }).filter(([, value]) => value)) });

/* ── Adding one ────────────────────────────────────────────────────────────────────────── */

const adding = ref(false);
const lists = useLegalVocabulary();
const known = computed(() => places.value.map(({ jurisdiction }) => jurisdiction));
const fields = computed(() => sourceFields(worded.value, known.value, lists.read('authorities') ?? [], { t, locale: locale.value }));

function add() {
    lists.ensure('authorities');
    adding.value = true;
}

function changed() {
    list.load();
    signed.load();
}
</script>

<template>
  <LegalPage :title="t('legal.source.title')" :subtitle="t('legal.source.subtitle')" :follows="['place']">
    <template v-if="mayKeep && known.length > 0 && part === 'record'" #actions>
      <UiButton variant="secondary" @click="add">{{ t('legal.source.add') }}</UiButton>
    </template>

    <SegmentedTabs v-if="!auth.isFromOutside" class="parts" :model-value="part" :options="PARTS.map((value) => ({ value, label: t(`legal.lawSearch.parts.${value}`) }))" :aria-label="t('legal.lawSearch.partsLabel')" @update:model-value="turnTo" />

    <FoundPages v-if="part === 'found'" :within="view">
      <template #empty><router-link :to="address({ part: 'looking' })" class="go">{{ t('legal.lawSearch.found.toLooking') }}</router-link></template>
    </FoundPages>
    <template v-else-if="part === 'looking'">
      <SearchRules :places="known" />
      <CompanySearch :places="known" />
    </template>
    <template v-else>
      <ResourceState :resource="list" :rows="6">
        <LeadFigure v-if="sources.length > 0" :label="t('legal.source.waiting')" :metric="counted(waiting)" kind="count">
          <ul class="lines figures"><li v-for="line in lines" :key="line">{{ line }}</li></ul>
        </LeadFigure>
        <StateBlock v-else state="empty" :title="t(viewed ? 'legal.source.noneMatch' : 'legal.source.none')" :body="t(viewed ? 'legal.view.nothing' : known.length > 0 ? 'legal.source.noneBody' : 'legal.source.noPlaceBody')" :retryable="false" />
      </ResourceState>

      <template v-if="sources.length > 0">
        <ChangeFeed :within="view" :model-value="filters.changes || 'open'" @update:model-value="set({ changes: $event === 'open' ? '' : $event })" />
        <!-- Texts still to be found, and what a new one reaches back to, are the business's own work. -->
        <TextsAskedFor v-if="!auth.isFromOutside" :within="view" :may-bring="mayKeep" @changed="changed" />
        <UncomparedTexts v-if="!auth.isFromOutside" :within="view" />
        <DisagreeingRules :within="view" />
        <SettledEarlier v-if="!auth.isFromOutside" :within="view" :may-answer="auth.can('legal.approve_actions')" />
      </template>

      <!-- Where neither may be read, or neither answers, the reader is told once. -->
      <ResourceState v-if="!(list.blocked.value && signed.blocked.value)" :resource="signed" :rows="3">
        <PlacesSigned v-if="places.length > 0" :places="places" :levels="levels" :may-sign="mayDecide" @changed="signed.load()" />
      </ResourceState>

      <PageSection v-if="sources.length > 0" :title="t('legal.source.list')"><SourceTable :sources="sources" :worded="worded" /></PageSection>

      <ExplainNotes v-if="sources.length > 0" :title="t('legal.source.howItWorks')" :notes="[t('legal.source.howRead'), t('legal.source.howClosed'), t('legal.source.howRules')]" />
    </template>

    <ActForm
      :open="adding"
      :title="t('legal.source.add')"
      :action="t('legal.source.add')"
      size="lg"
      :fields="fields"
      :send="(body) => api.add(sourceBody(body, known))"
      :said="t('legal.source.added')"
      @close="adding = false"
      @done="changed"
    />
  </LegalPage>
</template>

<style scoped>
.lines { margin: 0; padding: 0; list-style: none; }
.parts { width: fit-content; max-width: 100%; margin-block-end: var(--space-4); }
.go { font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
</style>
