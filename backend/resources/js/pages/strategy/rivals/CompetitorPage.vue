<script setup>
/* One competitor: who they are to us, what they offer, what it costs over time, what is on offer now, what changed, and everything that was seen with what it rests on. */
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import ChangeList from '../../../components/strategy/rivals/ChangeList.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import OutlookList from '../../../components/strategy/rivals/OutlookList.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import RefusalNote from '../../../components/legal/RefusalNote.vue';
import RivalItem from '../../../components/strategy/rivals/RivalItem.vue';
import RivalItems from '../../../components/strategy/rivals/RivalItems.vue';
import RivalOverview from '../../../components/strategy/rivals/RivalOverview.vue';
import RivalSightings from '../../../components/strategy/rivals/RivalSightings.vue';
import RivalStanding from '../../../components/strategy/rivals/RivalStanding.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import UiButton from '../../../components/UiButton.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { countryName } from '../../../lib/countries.js';
import { formatFacts, formatList } from '../../../lib/format.js';
import { labelOf } from '../../../lib/strategy/rivals.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAct } from '../../../composables/useAct.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useNarrow } from '../../../composables/useNarrow.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';
import { useUiStore } from '../../../stores/ui.js';

const TABS = ['overview', 'items', 'offers', 'changes', 'evidence'];
const { t, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const route = useRoute();
const router = useRouter();
const { busy, refusals, run } = useAct();
const word = (key, values) => t(`strategy.rivals.one.${key}`, values);

const id = computed((before) => route.params.party ?? before);
const rival = useStrategyResource((ask) => ask(`/rivals/${id.value}`), { also: () => id.value });
const one = computed(() => rival.data.value?.data ?? null);
/** What they offer and what it costs is one list: an address of the prices leads to it. */
const tab = computed(() => (route.query.tab === 'prices' ? 'items' : TABS.includes(route.query.tab) ? route.query.tab : 'overview'));
const item = computed(() => (['items', 'offers'].includes(tab.value) && /^\d+$/.test(route.query.item ?? '') ? route.query.item : null));
const tabs = computed(() => TABS.map((value) => ({ value, label: word(`tabs.${value}`) })));
/** What another tab was narrowed by means nothing on this one. */
const at = (name) => ({ path: route.path, query: { ...(route.query.entity ? { entity: route.query.entity } : {}), ...(name === 'overview' ? {} : { tab: name }) } });

/** Whether they are followed is settled: it is a word among those that say who they are, and what else may be done stands with the other acts. */
const isSettled = computed(() => one.value?.state.value === 'confirmed');
/** In a small window one act stands out, the comparison and what may be decided about them wait behind one button beside it, and who they are is told with who they are to us. */
const narrow = useNarrow('row');
const isMenu = computed(() => narrow.value && isSettled.value);
const who = computed(() => formatFacts([
    labelOf(one.value.kind, locale.value), isSettled.value ? labelOf(one.value.state, locale.value) : null,
    one.value.markets?.length ? formatList(one.value.markets.map((code) => countryName(code, locale.value)), locale.value) : null, one.value.scope ? asWritten(one.value.scope) : null, one.value.domain ? asWritten(one.value.domain) : null,
], locale.value));
const decided = (answer) => (answer?.data && answer.data.id !== one.value.id ? router.push(`/strategy/competitors/${answer.data.id}`) : rival.load());
const mayRead = computed(() => auth.can('strategy.manage_watchlists') && ['suggested', 'confirmed'].includes(one.value?.state.value) && one.value.pages.length > 0);
async function readNow() {
    let answer = null;
    if (await run(async () => { answer = await center.post(`/rivals/${id.value}/reading`, {}); })) useUiStore().toast(sentenceOf(answer.data.said, locale.value), 'success');
}
</script>

<template>
  <RecordState page :resource="rival" :title="word('missing')" :body="word('missingBody')">
    <template #coming="{ state: comes, closed, again }"><PageComing :state="comes" :told="closed" form="step" :wide="7" :rows="[170, 352]" @retry="again" /></template>
    <StrategyPage v-if="one" :title="inLocale(one, 'name', locale)" :subtitle="isMenu ? null : who">
      <template #actions>
        <OpenableLink v-if="!isMenu" class="way" :to="`/strategy/comparisons?rivals=${one.id}`">{{ word('compare') }}</OpenableLink>
        <UiButton v-if="mayRead" :loading="busy" @click="readNow">{{ word('readNow') }}</UiButton>
        <RivalStanding v-if="isSettled" :rival="one" shows="acts" :menu="isMenu" @done="decided"><template v-if="isMenu" #more><OpenableLink :to="`/strategy/comparisons?rivals=${one.id}`">{{ word('compare') }}</OpenableLink></template></RivalStanding>
      </template>
      <RefusalNote :reasons="refusals" />
      <RivalStanding :rival="one" :shows="isSettled ? 'notes' : 'all'" @done="decided" />
      <div class="tabs"><SegmentedTabs :options="tabs" :model-value="tab" :aria-label="word('parts')" @update:model-value="router.push(at($event))" /></div>

      <RivalOverview v-if="tab === 'overview'" :rival="one" :who="isMenu ? who : null" @changed="rival.load()" />
      <template v-else-if="item">
        <OpenableLink class="way" :to="at(tab)">{{ word('allItems') }}</OpenableLink>
        <RivalItem :id="item" :key="item" :rival="one" />
      </template>
      <RivalItems v-else-if="tab === 'items'" key="items" :rival="one" shows="items" @changed="rival.load()" />
      <template v-else-if="tab === 'offers'">
        <RivalItems key="offers" :rival="one" shows="offers" @changed="rival.load()" />
        <RivalSightings key="marketing" :rival="one" only="marketing" @changed="rival.load()" />
      </template>
      <template v-else-if="tab === 'changes'">
        <ChangeList :rival="one.id" />
        <OutlookList :rival="one.id" />
      </template>
      <RivalSightings v-else key="evidence" :rival="one" @changed="rival.load()" />
    </StrategyPage>
  </RecordState>
</template>

<style scoped>
.way { display: inline-flex; align-items: center; min-height: 40px; width: fit-content; font-size: var(--type-1); font-weight: 500; color: var(--text); }
.tabs { max-width: 100%; overflow-x: auto; }
</style>
