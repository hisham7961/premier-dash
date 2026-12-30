<script setup>
/* One process of a company: how it is meant to go, what it should come to, and what somebody thinks is behind what stands out. */
import { computed } from 'vue';
import AgreedVersion from '../../../components/enterprise/ops/AgreedVersion.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageSection from '../../../components/PageSection.vue';
import ProcessTargets from '../../../components/enterprise/ops/ProcessTargets.vue';
import ResourceState from '../../../components/ResourceState.vue';
import ThoughtRows from '../../../components/enterprise/ops/ThoughtRows.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAddressFilters } from '../../../composables/useAddressFilters.js';
import { useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { useProcessActs } from '../../../composables/useProcessActs.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.ops.${key}`, values);
const { filters, set } = useAddressFilters(['process']);

const told = useEnterpriseResource((ask) => ask('/operations/agreements'));
const thought = useEnterpriseResource((ask) => ask('/operations/hypotheses'));
const data = computed(() => told.data.value?.data);
const processes = computed(() => data.value?.processes ?? []);
/** The one the address names, else the first. One that was named and is not there is not swapped for another in silence. */
const its = computed(() => (filters.value.process ? processes.value.find(({ key }) => key === filters.value.process) : processes.value[0]));
const may = computed(() => data.value?.may_improve === true);
const choices = computed(() => processes.value.map(({ key, name }) => ({ value: key, label: sentenceOf(name, locale.value) })));
const targets = computed(() => (data.value?.targets ?? []).filter(({ process }) => process === its.value?.key));
const thoughts = computed(() => (thought.data.value?.data ?? []).filter(({ process }) => process.key === its.value?.key));
/** Nothing was written about it yet: one sentence speaks for its three parts, and what begins each stands with it. */
const isUnwritten = computed(() => Boolean(its.value) && !its.value.stands && !its.value.waits && its.value.before.length === 0 && targets.value.length === 0 && Boolean(thought.data.value) && thoughts.value.length === 0);
const { dialog, agree, stop, aim, stopAim, except, exceptNoMore, think, evidence, tested, drop } = useProcessActs(() => data.value, () => Promise.all([told.load(), thought.load()]));
</script>

<template>
  <EnterprisePage :title="t('enterprise.ops.pages.processes')" :subtitle="word('subtitle')">
    <ResourceState :resource="told" :rows="6">
      <NothingYet v-if="processes.length === 0" :text="word(data?.closed > 0 ? 'allClosed' : 'none')"><OpenableLink v-if="!data?.closed" to="/enterprise/integrations/files">{{ word('bring') }}</OpenableLink></NothingYet>
      <template v-else>
        <FilterBar><UiField :label="word('process')" for-id="processes-which"><UiSelect id="processes-which" :model-value="its?.key ?? ''" :options="choices" @update:model-value="set({ process: $event })" /></UiField></FilterBar>
        <p v-if="data.closed > 0" class="note">{{ tn('enterprise.ops.closed', data.closed) }}</p>
        <NothingYet v-if="!its" :text="word('notThere')"><UiButton size="sm" @click="set({ process: '' })">{{ word('showFirst') }}</UiButton></NothingYet>
        <NothingYet v-else-if="isUnwritten" :text="word('nothingAgreed')" :means="word('unwritten')" shape="columns">
          <template v-if="may">
            <UiButton @click="agree(its)">{{ word('agree.act') }}</UiButton>
            <UiButton variant="ghost" @click="aim(its)">{{ word('aim.act') }}</UiButton>
            <UiButton variant="ghost" @click="think(its)">{{ word('think.act') }}</UiButton>
          </template>
          <p v-else>{{ word('whoWrites') }}</p>
        </NothingYet>
        <template v-else>
          <PageSection :title="word('agreedOn')" :subtitle="word(its.is_told ? 'toldSay' : 'recordsSay')" framed>
            <template v-if="may && !its.waits" #actions>
              <UiButton size="sm" variant="secondary" @click="agree(its)">{{ word(its.stands ? 'agree.change' : 'agree.act') }}</UiButton>
              <UiButton v-if="its.stands" size="sm" variant="ghost" @click="stop(its)">{{ word('stop.act') }}</UiButton>
            </template>
            <AgreedVersion v-if="its.stands" :version="its.stands" />
            <p v-else class="note">{{ word('nothingAgreed') }}</p>
            <template v-if="its.waits"><h3 class="t-label">{{ word('proposed') }}</h3><AgreedVersion :version="its.waits" waits /></template>
            <FoldedPart v-if="its.before.length > 0" :label="tn('enterprise.ops.before', its.before.length)"><AgreedVersion v-for="one in its.before" :key="one.id" :version="one" class="earlier" /></FoldedPart>
          </PageSection>
          <PageSection :title="word('targets')" :subtitle="word('targetsSay')" framed>
            <template v-if="may" #actions><UiButton size="sm" variant="secondary" @click="aim(its)">{{ word('aim.act') }}</UiButton></template>
            <ProcessTargets :targets="targets" :may="may" @stop="stopAim" @except="except" @resume="exceptNoMore" />
          </PageSection>
          <PageSection :title="word('thoughtsTitle')" :subtitle="word('thoughtsSay')" framed>
            <template v-if="may" #actions><UiButton size="sm" variant="secondary" @click="think(its)">{{ word('think.act') }}</UiButton></template>
            <ResourceState :resource="thought" :rows="2"><ThoughtRows :thoughts="thoughts" :may="may" @evidence="evidence" @tested="tested" @drop="drop" /></ResourceState>
          </PageSection>
        </template>
        <OpenableLink v-if="its" :to="`/enterprise/excellence?view=excellence.process&process=${encodeURIComponent(its.key)}`">{{ word('howItRuns') }}</OpenableLink>
      </template>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.note { margin: 0; padding-block: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.earlier + .earlier { margin-block-start: var(--space-3); padding-block-start: var(--space-3); border-block-start: 1px solid var(--border); }
</style>
