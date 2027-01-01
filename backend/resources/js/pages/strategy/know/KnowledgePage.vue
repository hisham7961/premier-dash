<script setup>
/*
 * What is known about the company: the profile everything in the center works with, what waits for a
 * person, the versions, and the tables and papers somebody brought. A statement, a version, a table and
 * a paper open in the address, so that each can be handed on.
 */
import { computed, nextTick, ref } from 'vue';
import BroughtPapers from '../../../components/strategy/know/BroughtPapers.vue';
import BroughtTables from '../../../components/strategy/know/BroughtTables.vue';
import FactRecord from '../../../components/strategy/know/FactRecord.vue';
import FactTable from '../../../components/strategy/know/FactTable.vue';
import ImportRecord from '../../../components/strategy/know/ImportRecord.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import PageSection from '../../../components/PageSection.vue';
import PaperRecord from '../../../components/strategy/know/PaperRecord.vue';
import ProfileStanding from '../../../components/strategy/know/ProfileStanding.vue';
import ProfileVersions from '../../../components/strategy/know/ProfileVersions.vue';
import ResourceState from '../../../components/ResourceState.vue';
import SectionStatements from '../../../components/strategy/know/SectionStatements.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import UiButton from '../../../components/UiButton.vue';
import VersionRecord from '../../../components/strategy/know/VersionRecord.vue';
import { formatNumber } from '../../../lib/format.js';
import { provideKnow, useOpened } from '../../../composables/useKnow.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useRoute, useRouter } from 'vue-router';
import { useStatementForm } from '../../../composables/useStatementForm.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';
import { useUiStore } from '../../../stores/ui.js';

const { t, locale } = useI18n();
const route = useRoute();
const router = useRouter();
const here = route.path;
const know = provideKnow();
const api = useStrategyApi();
const profile = useStrategyResource((ask) => ask('/profile'));
const form = useStatementForm(know);
const dialog = useDialog(() => { profile.load(); });

const word = (key, more) => t(`strategy.know.knowledge.${key}`, more);
const opened = Object.fromEntries(['fact', 'version', 'import', 'paper'].map((name) => [name, useOpened(name)]));

const waiting = computed(() => { const { facts = 0, conflicts = 0 } = profile.data.value?.data.how.waiting ?? {}; return facts || conflicts; });
const tabs = computed(() => ['known', 'waiting', 'version', ...(know.may.value.profile ? ['brought'] : [])].map((value) => ({
    value, label: value === 'waiting' && waiting.value > 0 ? word('tabs.waitingN', { n: formatNumber(waiting.value, { locale: locale.value }) }) : word(`tabs.${value}`),
})));
/** The part that is read under the drawing: the one that was pressed, and before that the first in which something is open. */
const pressed = ref(null);
const reading = ref(null);
const part = computed({
    get: () => {
        const { sections = {}, how } = profile.data.value?.data ?? {};
        const open = how?.sections.find((one) => one.open.some((kind) => kind !== 'missing') && (sections[one.section] ?? []).length > 0);

        return pressed.value ?? open?.section ?? Object.keys(sections)[0] ?? null;
    },
    set: async (section) => { pressed.value = section; await nextTick(); reading.value?.scrollIntoView?.({ block: 'nearest' }); },
});
/** A link of another page names a state or a version and no tab. */
const tab = computed((before) => {
    if (route.path !== here) return before ?? 'known';
    const { tab: named, state, version } = route.query;
    const wanted = named ?? (state ? 'waiting' : version ? 'version' : 'known');

    return tabs.value.some(({ value }) => value === wanted) ? wanted : 'known';
});
const go = (value) => router.replace({ path: here, query: { entity: route.query.entity, tab: value === 'known' ? undefined : value } });

/** The profile names a statement by its place. The page of it is found by the one that holds there now. */
async function find({ section, key, market }) {
    try {
        const { data } = await api.get('/facts', { state: 'confirmed', section });
        const fact = data.find((one) => one.key === key && (one.market ?? null) === (market ?? null));
        if (fact) opened.fact.open(fact.id);
        else useUiStore().toast(word('notThereNow'), 'info');
    } catch {
        useUiStore().toast(word('notFound'), 'danger');
    }
}
</script>

<template>
  <StrategyPage :title="word('title')" :subtitle="word('subtitle')">
    <template #actions>
      <UiButton v-if="know.may.value.profile" variant="primary" :loading="dialog.opening.value !== null" @click="dialog.ask(form.add())">{{ word('add') }}</UiButton>
    </template>
    <ResourceState :resource="know.choices" :rows="6">
      <FactRecord v-if="opened.fact.id.value" :id="opened.fact.id.value" @back="opened.fact.close()" @open="opened.fact.open" @changed="profile.load()" />
      <VersionRecord v-else-if="opened.version.id.value" :id="opened.version.id.value" @back="opened.version.close()" />
      <ImportRecord v-else-if="opened.import.id.value" :id="opened.import.id.value" @back="opened.import.close()" @changed="profile.load()" />
      <PaperRecord v-else-if="opened.paper.id.value" :id="opened.paper.id.value" @back="opened.paper.close()" />
      <div v-else class="tabs" :class="{ 'tabs--narrowed': tab === 'waiting' }">
        <SegmentedTabs :model-value="tab" :options="tabs" :aria-label="word('title')" @update:model-value="go" />
        <ResourceState v-if="tab === 'known'" :resource="profile" :rows="8">
          <div v-if="profile.data.value" class="tabs__parts">
            <ProfileStanding v-model:part="part" :profile="profile.data.value.data" />
            <PageSection v-if="profile.data.value.data.version === null" :title="word('firstTitle')">
              <p class="note">{{ word(profile.data.value.data.changes_since.count > 0 ? 'firstReady' : 'firstEmpty') }}</p>
              <p class="ways"><router-link to="/strategy/onboarding">{{ word('toOnboarding') }}</router-link><router-link v-if="profile.data.value.data.changes_since.count > 0" to="/strategy/knowledge?tab=version">{{ word('toDraft') }}</router-link></p>
            </PageSection>
            <div ref="reading" class="reading"><SectionStatements :sections="profile.data.value.data.sections" :withheld="profile.data.value.data.withheld" :how="profile.data.value.data.how.sections" :gaps="profile.data.value.data.how.gaps" :chosen="part" :may="know.may.value.profile" @add="dialog.ask(form.add({ section: $event }))" @find="find" /></div>
          </div>
        </ResourceState>
        <FactTable v-else-if="tab === 'waiting'" @changed="profile.load()" />
        <div v-else-if="tab === 'version'" class="tabs__parts"><ProfileVersions @changed="profile.load()" /></div>
        <div v-else class="tabs__parts"><BroughtTables /><BroughtPapers /></div>
      </div>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </StrategyPage>
</template>

<style scoped>
.tabs { display: flex; flex-direction: column; gap: var(--space-4); min-width: 0; }
.tabs > :deep(.seg) { align-self: flex-start; }
/* What waits is narrowed in the row of the parts: at a desk beside them, on a phone by the button at their end, so that how many wait stands in the first window. */
.tabs--narrowed { flex-flow: row wrap; align-items: center; gap: var(--space-3); }
.tabs--narrowed > :deep(.seg) { flex: 0 1 auto; align-self: center; margin-inline-end: auto; }
.tabs--narrowed > :deep(.list) { display: contents; }
.tabs--narrowed > :deep(.list > *), .tabs--narrowed > :deep(.list > .answer > *) { flex: 1 1 100%; min-width: 0; }
.tabs--narrowed > :deep(.list > .filters) { flex: none; max-inline-size: 100%; }
@media (max-width: 640px) {
  .tabs--narrowed { gap: var(--space-2); }
  .tabs--narrowed > :deep(.seg) { flex: 1 1 0; min-width: 0; }
  .tabs--narrowed > :deep(.list > .filters.is-open), .tabs--narrowed > :deep(.list > .filters:has(.filters__chosen)) { flex: 1 1 100%; }
}
.tabs__parts { display: flex; flex-direction: column; gap: var(--space-5); min-width: 0; }
.reading { min-width: 0; scroll-margin-block: var(--space-5); }
.note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.ways { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: var(--space-2) 0 0; font-size: var(--type-1); font-weight: 500; }
.ways a { color: var(--text); text-decoration-line: underline; }
</style>
