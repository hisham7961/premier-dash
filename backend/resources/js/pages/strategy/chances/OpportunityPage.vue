<script setup>
/*
 * One opportunity: what it is and why it is ours, where it stands and what the next step asks, what it rests on,
 * the papers on it, and what came of it. What nobody knows says so where it would stand.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import WhoWorksOn from '../../../components/workforce/shared/WhoWorksOn.vue';
import ChanceBasis from '../../../components/strategy/chances/ChanceBasis.vue';
import ChanceHistory from '../../../components/strategy/chances/ChanceHistory.vue';
import ChancePapers from '../../../components/strategy/chances/ChancePapers.vue';
import ChancePicture from '../../../components/strategy/chances/ChancePicture.vue';
import ChanceStanding from '../../../components/strategy/chances/ChanceStanding.vue';
import ChanceWaits from '../../../components/strategy/chances/ChanceWaits.vue';
import ChanceWork from '../../../components/strategy/chances/ChanceWork.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import { countryName } from '../../../lib/countries.js';
import { formatFacts } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { labelOf } from '../../../lib/strategy/chances.js';
import { useChanceChoices, useChanceForms } from '../../../composables/useChanceForms.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const { t, locale } = useI18n();
const route = useRoute();
const word = (key) => t(`strategy.chances.one.${key}`);

const id = computed((before) => route.params.opportunity ?? before);
const chance = useStrategyResource((ask) => ask(`/opportunities/${id.value}`), { also: () => id.value });
const one = computed(() => chance.data.value?.data ?? null);
/** While it waits for an answer, or is one with another, the server takes no word on it, and none is offered. */
const written = computed(() => ({ ...one.value, may: { ...one.value.may, prepare: one.value.may.prepare && !one.value.waits_for && !one.value.joined_to } }));
const choices = useChanceChoices(() => one.value?.may.prepare === true);
const forms = useChanceForms(choices);
const again = () => chance.load();
const dialog = useDialog(again);
/** The form of a name about this one, asked for by a part of the page. */
const ask = (name, ...about) => dialog.ask(() => forms[name](one.value, ...about), name);

const TABS = ['picture', 'basis', 'money', 'work', 'history'];
const shown = computed(() => TABS.filter((name) => name !== 'money' || one.value?.may.see_money));
const tab = computed(() => (shown.value.includes(route.query.tab) ? route.query.tab : 'picture'));
const tabs = computed(() => shown.value.map((value) => ({ value, label: word(`tabs.${value}`) })));
const at = (name) => ({ query: { ...(route.query.entity ? { entity: route.query.entity } : {}), ...(name === 'picture' ? {} : { tab: name }) } });
const about = computed(() => formatFacts([...new Set([labelOf(one.value.type, locale.value), labelOf(one.value.scope, locale.value), one.value.country ? countryName(one.value.country, locale.value) : null].filter(Boolean))], locale.value));
</script>

<template>
  <RecordState page :resource="chance" :title="word('missing')" :body="word('missingBody')">
    <StrategyPage v-if="one" :title="inLocale(one, 'title', locale)" :subtitle="about">
      <WhoWorksOn kind="opportunity" :which="one.id" />
      <ChanceStanding :one="written" :choices="choices" @ask="ask" @done="again" />
      <ChanceWaits v-if="one.waits_for" :one="one" @done="again" />
      <div class="tabs"><SegmentedTabs :options="tabs" :model-value="tab" :aria-label="word('view')" @update:model-value="$router.replace(at($event))" /></div>
      <ChancePicture v-if="tab === 'picture'" :one="written" @ask="ask" />
      <ChanceBasis v-else-if="tab === 'basis'" :one="written" @ask="ask" />
      <ChancePapers v-else-if="tab === 'money'" :one="one" />
      <ChanceWork v-else-if="tab === 'work'" :one="one" @ask="ask" />
      <ChanceHistory v-else :one="one" />
      <LegalDialog :dialog="dialog" />
    </StrategyPage>
  </RecordState>
</template>

<style scoped>
.tabs { max-width: 100%; overflow-x: auto; }
</style>
