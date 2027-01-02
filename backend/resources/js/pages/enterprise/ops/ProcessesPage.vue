<script setup>
/*
 * One process of a company. How is it meant to go, how long may it take, and what does it wait for? Its steps stand in one line with the times
 * that were agreed as brackets under them, and beside it on lime what somebody has to do: say yes, agree on something, or try a thought. Then
 * what is agreed in words, what the process should come to, and what could be behind it. Last stands every other process with what was written
 * about it, a press from its own way.
 */
import { computed } from 'vue';
import AgreedVersion from '../../../components/enterprise/ops/AgreedVersion.vue';
import AgreedWay from '../../../components/marks/AgreedWay.vue';
import BarField from '../../../components/frame/BarField.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import EveryProcess from '../../../components/enterprise/ops/EveryProcess.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import ProcessNext from '../../../components/enterprise/ops/ProcessNext.vue';
import ProcessTargets from '../../../components/enterprise/ops/ProcessTargets.vue';
import ResourceState from '../../../components/ResourceState.vue';
import ThoughtRows from '../../../components/enterprise/ops/ThoughtRows.vue';
import Tile from '../../../components/layout/Tile.vue';
import TileGrid from '../../../components/layout/TileGrid.vue';
import UiButton from '../../../components/UiButton.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { glide } from '../../../lib/motion.js';
import { useAddressFilters } from '../../../composables/useAddressFilters.js';
import { useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useProcessActs } from '../../../composables/useProcessActs.js';
import { useProcessWords } from '../../../lib/enterprise/processes.js';

const { tn, word, say, drawnFrom } = useProcessWords();
const { filters, set } = useAddressFilters(['process']);

const told = useEnterpriseResource((ask) => ask('/operations/agreements'));
const thought = useEnterpriseResource((ask) => ask('/operations/hypotheses'));
const data = computed(() => told.data.value?.data);
const processes = computed(() => data.value?.processes ?? []);
/** The one the address names, else the first. One that was named and is not there is not swapped for another in silence. */
const its = computed(() => (filters.value.process ? processes.value.find(({ key }) => key === filters.value.process) : processes.value[0]));
const may = computed(() => data.value?.may_improve === true);
const choices = computed(() => processes.value.map(({ key, name }) => ({ value: key, label: say(name) })));
const targets = computed(() => (data.value?.targets ?? []).filter(({ process }) => process === its.value?.key));
const everyThought = computed(() => thought.data.value?.data ?? []);
const thoughts = computed(() => everyThought.value.filter(({ process }) => process.key === its.value?.key));
const hasNoThought = computed(() => Boolean(thought.data.value) && thoughts.value.length === 0);
const isUnwritten = computed(() => !its.value.stands && !its.value.waits && its.value.before.length === 0 && targets.value.length === 0 && hasNoThought.value);

/** What stands, or what waits where nothing does. */
const way = computed(() => drawnFrom(its.value, its.value.stands ?? its.value.waits));
const next = computed(() => {
    const asked = targets.value.find(({ state }) => state === 'proposed');
    const open = thoughts.value.find(({ state }) => state === 'open');
    if (its.value.waits) return { kind: 'version', one: its.value.waits };
    if (!its.value.stands) return { kind: 'agree', one: null };
    if (asked) return { kind: 'target', one: asked };

    return open ? { kind: 'thought', one: open } : null;
});
/** What is agreed or would be says it in a line or two: it stands under what waits, and the way keeps its height beside both. A longer one takes the page. */
const SHORT = 2;
const aside = computed(() => {
    const one = its.value?.waits ?? its.value?.stands;

    return next.value && one?.said.length <= SHORT ? one : null;
});
const hasNow = computed(() => targets.value.some(({ state }) => ['approved', 'proposed'].includes(state)));
const hasOpen = computed(() => thoughts.value.some(({ state }) => state === 'open'));

const { dialog, agree, stop, aim, stopAim, except, exceptNoMore, think, evidence, tested, drop } = useProcessActs(() => data.value, () => Promise.all([told.load(), thought.load()]));
function show(key) {
    set({ process: key });
    globalThis.scrollTo?.({ top: 0, behavior: glide() });
}
</script>

<template>
  <EnterprisePage :title="word('pages.processes')" :purpose="word('subtitle')">
    <ResourceState :resource="told" page>
      <template #coming="{ state, again }"><PageComing :state="state" form="step" :wide="8" :rows="[360, 0]" @retry="again" /></template>
      <NothingYet v-if="processes.length === 0" :text="word(data?.closed > 0 ? 'allClosed' : 'none')"><OpenableLink v-if="!data?.closed" to="/enterprise/integrations/files">{{ word('bring') }}</OpenableLink></NothingYet>
      <template v-else>
        <BarField :label="word('process')" for-id="processes-which"><UiSelect id="processes-which" :model-value="its?.key ?? ''" :options="choices" @update:model-value="set({ process: $event })" /></BarField>
        <NothingYet v-if="!its" :text="word('notThere')"><UiButton size="sm" @click="set({ process: '' })">{{ word('showFirst') }}</UiButton></NothingYet>
        <template v-else>
          <Gripping form="step" :stacked="aside !== null" :wide="next ? 8 : 12" :rows="aside ? [190, 160] : [360, 0]">
            <template #lead="{ grips }">
              <Tile rank="lead" :title="word(its.stands ? 'meantToGo' : its.waits ? 'proposed' : 'asItRuns')" :wide="12" :grips="grips">
                <p class="name"><bdi>{{ say(its.name) }}</bdi></p>
                <AgreedWay :key="its.key" class="way" v-bind="way" :waits="!its.stands" :label="say(its.name)" />
                <p class="runs"><OpenableLink :to="`/enterprise/excellence?view=excellence.process&process=${encodeURIComponent(its.key)}`">{{ word('howItRuns') }}</OpenableLink></p>
              </Tile>
            </template>
            <template v-if="next" #beside="{ grips }"><ProcessNext :process="its" :next="next" :may="may" :is-unwritten="isUnwritten" :grips="grips" @agree="agree(its)" @aim="aim(its)" @think="think(its)" @tested="tested" /></template>
            <template v-if="aside" #default>
              <AgreedVersion v-if="its.waits" :version="its.waits" :title="word('proposed')" :means="its.stands ? null : word('nothingAgreed')" brief />
              <AgreedVersion v-else :version="its.stands" :title="word('agreedOn')" :means="word(its.is_told ? 'toldSay' : 'recordsSay')">
                <template v-if="may" #acts><UiButton size="sm" variant="secondary" @click="agree(its)">{{ word('agree.change') }}</UiButton><UiButton size="sm" variant="ghost" @click="stop(its)">{{ word('stop.act') }}</UiButton></template>
              </AgreedVersion>
            </template>
          </Gripping>
          <TileGrid class="under">
            <AgreedVersion v-if="its.stands && aside !== its.stands" :version="its.stands" :title="word('agreedOn')" :means="word(its.is_told ? 'toldSay' : 'recordsSay')" :wide="its.waits && !aside ? 6 : 12">
              <template v-if="may && !its.waits" #acts><UiButton size="sm" variant="secondary" @click="agree(its)">{{ word('agree.change') }}</UiButton><UiButton size="sm" variant="ghost" @click="stop(its)">{{ word('stop.act') }}</UiButton></template>
            </AgreedVersion>
            <AgreedVersion v-if="its.waits && !aside" :version="its.waits" :title="word('proposed')" :means="its.stands ? null : word('nothingAgreed')" :wide="its.stands ? 6 : 12" brief />
            <Tile v-if="targets.length > 0" :title="word('targets')" :wide="12">
              <template v-if="may && hasNow" #acts><UiButton size="sm" variant="secondary" @click="aim(its)">{{ word('aim.act') }}</UiButton></template>
              <p class="means">{{ word('targetsSay') }}</p>
              <ProcessTargets :targets="targets" :may="may" @stop="stopAim" @except="except" @resume="exceptNoMore" />
            </Tile>
            <Tile v-if="!hasNoThought" :title="word('thoughtsTitle')" :wide="12">
              <template v-if="may && (hasOpen || !thought.data.value)" #acts><UiButton size="sm" variant="secondary" @click="think(its)">{{ word('think.act') }}</UiButton></template>
              <p class="means">{{ word('thoughtsSay') }}</p>
              <ResourceState :resource="thought" :rows="2"><ThoughtRows :thoughts="thoughts" :may="may" @evidence="evidence" @tested="tested" @drop="drop" /></ResourceState>
            </Tile>
          </TileGrid>
          <!-- What has nothing to show yet is one line each, with the press that begins it. -->
          <ul v-if="!isUnwritten && (!hasNow || (thought.data.value && !hasOpen))" class="first">
            <li v-if="!hasNow">{{ word('aim.none') }}<UiButton v-if="may" size="sm" variant="secondary" @click="aim(its)">{{ word('aim.act') }}</UiButton></li>
            <li v-if="thought.data.value && !hasOpen">{{ word('think.none') }}<UiButton v-if="may" size="sm" variant="secondary" @click="think(its)">{{ word('think.act') }}</UiButton></li>
          </ul>
          <FoldedPart v-if="its.before.length > 0" class="under" :label="tn('enterprise.ops.before', its.before.length)"><AgreedVersion v-for="one in its.before" :key="one.id" class="earlier" :version="one" :title="tn('enterprise.ops.versionOf', one.version)" :level="3" /></FoldedPart>
        </template>
        <EveryProcess v-if="processes.length > 1" class="under" :processes="processes" :targets="data.targets ?? []" :thoughts="everyThought" :is-known="thought.data.value !== null" :chosen="its?.key" @open="show" />
        <p v-if="data.closed > 0" class="means under">{{ tn('enterprise.ops.closed', data.closed) }}</p>
      </template>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.name { margin: var(--space-3) 0 0; font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); overflow-wrap: anywhere; }
.way { margin-block: auto; padding-block: var(--space-6) var(--space-5); }
.runs { margin: 0; font-size: var(--type-1); }
.means { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.under { margin-block-start: var(--space-4); }
.first { display: grid; gap: var(--space-2); margin: var(--space-4) 0 0; padding: 0 var(--space-5); list-style: none; font-size: var(--type-1); color: var(--text-2); }
.first li { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-4); min-block-size: 44px; }
.earlier + .earlier { margin-block-start: var(--space-3); }
@media (max-width: 640px) { .name { font-size: var(--type-5); } .first { padding-inline: 0; } }
</style>
