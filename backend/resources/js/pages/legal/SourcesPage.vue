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
import FigureText from '../../components/ui/FigureText.vue';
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
import Tile from '../../components/layout/Tile.vue';
import TileGrid from '../../components/layout/TileGrid.vue';
import UiButton from '../../components/UiButton.vue';
import UncomparedTexts from '../../components/legal/source/UncomparedTexts.vue';
import WatchLanes from '../../components/legal/source/WatchLanes.vue';
import { legalSources as api } from '../../api/endpoints.js';
import { isolateFigures } from '../../components/figureText.js';
import { counted } from '../../lib/legalDuty.js';
import { sourceBody, sourceFields } from '../../lib/legalSources.js';
import { glide } from '../../lib/motion.js';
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

/** Changed texts nobody has decided on, as each source counts its own. */
const waiting = computed(() => sources.value.reduce((sum, row) => sum + row.undecided_changes, 0));
const inState = (code) => sources.value.filter((row) => row.health.code === code).length;
/** What is not read as it should be, each with the way to those in the list. */
const lines = computed(() => [
    ['overdue', 'overdue'],
    ['out_of_reach', 'outOfReach'],
    ['not_watched', 'notWatched'],
].map(([code, words]) => ({ code, count: inState(code), words })).filter(({ count }) => count > 0).map(({ code, count, words }) => ({ code, words: isolateFigures(tn(`legal.source.${words}`, count)) })));

const { filters, set, address } = useAddressFilters(['changes', 'part', 'state']);
const onList = ref(null);
/** The list under them, narrowed to those a line speaks of. */
async function see(state) {
    await set({ state: filters.value.state === state ? '' : state });
    onList.value?.scrollIntoView?.({ behavior: glide(), block: 'start' });
}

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
    <template v-if="mayKeep && known.length > 0 && part === 'record' && list.data.value === null && list.error.value" #actions>
      <UiButton size="sm" variant="secondary" @click="add">{{ t('legal.source.add') }}</UiButton>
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
        <TileGrid v-if="sources.length > 0">
          <Tile rank="lead" :wide="7" :title="t('legal.source.inTime')">
            <template v-if="mayKeep && known.length > 0" #acts><UiButton size="sm" variant="secondary" @click="add">{{ t('legal.source.add') }}</UiButton></template>
            <div class="watch">
              <p class="watch__held big"><FigureText :metric="counted(inState('current'))" kind="count" /></p>
              <ul class="watch__rest">
                <li v-for="line in lines" :key="line.code"><button type="button" :aria-pressed="filters.state === line.code" @click="see(line.code)">{{ line.words }}</button></li>
              </ul>
            </div>
            <WatchLanes v-if="inState('not_watched') < sources.length" :sources="sources" />
          </Tile>
          <ChangeFeed :within="view" :waiting="waiting" :model-value="filters.changes || 'open'" @update:model-value="set({ changes: $event === 'open' ? '' : $event })" />
        </TileGrid>
        <StateBlock v-else state="empty" :title="t(viewed ? 'legal.source.noneMatch' : 'legal.source.none')" :body="t(viewed ? 'legal.view.nothing' : known.length > 0 ? 'legal.source.noneBody' : 'legal.source.noPlaceBody')" :retryable="false">
          <UiButton v-if="mayKeep && known.length > 0" variant="primary" @click="add">{{ t('legal.source.add') }}</UiButton>
        </StateBlock>
      </ResourceState>

      <div class="below">
      <template v-if="sources.length > 0">
        <!-- Texts still to be found, and what a new one reaches back to, are the business's own work. -->
        <TextsAskedFor v-if="!auth.isFromOutside" :within="view" :may-bring="mayKeep" @changed="changed" />
        <DisagreeingRules :within="view" />
        <UncomparedTexts v-if="!auth.isFromOutside" :within="view" />
        <SettledEarlier v-if="!auth.isFromOutside" :within="view" :may-answer="auth.can('legal.approve_actions')" />
      </template>

      <!-- Where neither may be read, or neither answers, the reader is told once. -->
      <ResourceState v-if="!(list.blocked.value && signed.blocked.value)" :resource="signed" :rows="3">
        <div v-if="places.length > 0"><PlacesSigned :places="places" :levels="levels" :may-sign="mayDecide" @changed="signed.load()" /></div>
      </ResourceState>

      <div v-if="sources.length > 0" ref="onList"><PageSection :title="t('legal.source.list')"><SourceTable :sources="sources" :worded="worded" /></PageSection></div>
      </div>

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
.parts { width: fit-content; max-width: 100%; margin-block-end: var(--space-4); }
.watch { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-3) var(--space-6); margin-block-end: var(--space-5); }
.watch__held { margin: 0; font-size: var(--type-7); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.watch__rest { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.watch__rest button { min-block-size: 36px; padding: var(--space-1) var(--space-4); font: inherit; font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text); background: var(--up); border: 0; border-radius: var(--corner-pill); cursor: pointer; }
.watch__rest button[aria-pressed="true"] { color: var(--ground); background: var(--text); }
@media (max-width: 640px) { .watch__rest button { min-block-size: 44px; } }
/* What stands under the first window are parts of their own, each clear of the one before it. */
.below { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-6); margin-block-start: var(--space-4); }
.go { font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text); text-decoration-line: underline; }
</style>
