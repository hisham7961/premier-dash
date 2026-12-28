<script setup>
/*
 * One analysis: what its kind draws of the points that were kept, the suggestions found from the figures apart
 * from them until somebody keeps one, and what was replaced or left out with who did it.
 */
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import CapitalOptions from '../../../components/strategy/plans/CapitalOptions.vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import DecisionBar from '../../../components/strategy/DecisionBar.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import MarketFields from '../../../components/strategy/plans/MarketFields.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PlacedPoints from '../../../components/strategy/plans/PlacedPoints.vue';
import PlaceMap from '../../../components/strategy/plans/PlaceMap.vue';
import PointList from '../../../components/strategy/plans/PointList.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import SaidLines from '../../../components/strategy/SaidLines.vue';
import ScenarioCases from '../../../components/strategy/plans/ScenarioCases.vue';
import StatusChip from '../../../components/StatusChip.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import UiButton from '../../../components/UiButton.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDateTime, formatFacts } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { planAt } from '../../../lib/strategy/plans.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAnalysisForms } from '../../../composables/useAnalysisForms.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const route = useRoute();
const word = (key, values) => t(`strategy.plans.study.${key}`, values);
const id = computed((before) => route.params.analysis ?? before);
const read = useStrategyResource((ask) => ask(`/analyses/${id.value}`), { also: () => id.value });
const one = computed(() => read.data.value?.data ?? null);
const kind = computed(() => one.value.kind.value);
const isPlaced = computed(() => ['swot', 'pestle', 'forces'].includes(kind.value));
const DRAWN = { bcg: MarketFields, positioning: PlaceMap, scenarios: ScenarioCases, capital: CapitalOptions };

const turn = ref(0);
const again = () => { turn.value += 1; read.load(); };
const forms = useAnalysisForms(again);
const mayWrite = computed(() => auth.can('strategy.prepare') && one.value.state.value !== 'ended');
const add = computed(() => (mayWrite.value ? (place) => forms.point(one.value, null, place) : null));
const change = computed(() => (mayWrite.value ? (point) => forms.point(one.value, point) : null));

/** What the figures could not say when they were last looked at here. */
const notKnown = ref([]);
const looks = computed(() => (mayWrite.value && ['swot', 'forces'].includes(kind.value) ? [{ key: 'look', label: word('look'), said: word('looked') }] : []));
const ends = computed(() => (auth.can('strategy.prepare') ? [one.value.state.value === 'ended' ? { key: 'live', label: word('reopen'), said: word('reopened') } : { key: 'ended', label: word('end'), body: word('endBody'), said: word('isEnded') }] : []));
async function look() {
    const answer = await center.post(`/analyses/${id.value}/look`);
    notKnown.value = answer.data.not_known;

    return answer;
}

/** Asked for once somebody opens it. */
const opened = ref(false);
const history = useStrategyResource((ask) => ask(`/analyses/${id.value}/history`), { ready: () => opened.value, also: () => [id.value, turn.value] });
const about = computed(() => formatFacts([word('begun', { name: asWritten(one.value.made_by), at: formatDateTime(one.value.made_at, locale.value) }), one.value.looked_at ? word('lookedAt', { at: formatDateTime(one.value.looked_at, locale.value) }) : null], locale.value));
</script>

<template>
  <RecordState page :resource="read" :title="word('missing')" :body="word('missingBody')">
    <StrategyPage v-if="one" :title="one.name" :subtitle="t(`strategy.plans.kinds.${kind}.for`)">
      <section class="stands">
        <StatusChip tone="info" :label="t(`strategy.plans.kinds.${kind}.name`)" />
        <StatusChip v-if="one.state.value === 'ended'" :label="sentenceOf(one.state.label, locale)" />
        <OpenableLink v-if="one.plan" class="way" :to="planAt(one.plan.id)"><bdi>{{ one.plan.name }}</bdi></OpenableLink>
        <p>{{ isolateFigures(about) }}</p>
      </section>
      <DecisionBar :acts="ends" :act="(state) => center.patch(`/analyses/${id}`, { state })" @done="again" />

      <CenterRegion v-if="one.suggestions.length > 0 || looks.length > 0" :title="word('suggestions')" :subtitle="word('suggestionsNote')" :is-empty="() => one.suggestions.length === 0" :empty="word('noSuggestions')">
        <template v-if="looks.length > 0" #actions><DecisionBar :acts="looks" :act="look" @done="again" /></template>
        <PointList :analysis="one" :points="one.suggestions" waits placed @done="again" />
      </CenterRegion>
      <SaidLines v-if="notKnown.length > 0" :said="notKnown" :title="word('notKnown')" />

      <CenterRegion v-if="isPlaced" :title="word('kept')" :withheld="one.withheld > 0">
        <PlacedPoints :analysis="one" :add="add" :change="change" @done="again" />
      </CenterRegion>
      <template v-else>
        <component :is="DRAWN[kind]" v-if="one.drawn" :drawn="one.drawn" />
        <CenterRegion :title="word(`points.${kind}`)" :is-empty="() => one.items.length === 0" :empty="word(`none.${kind}`)" :withheld="one.withheld > 0">
          <template v-if="mayWrite" #actions><UiButton size="sm" :loading="forms.dialog.opening.value === 'point'" @click="add()">{{ t('strategy.plans.points.add') }}</UiButton></template>
          <PointList :analysis="one" :points="one.items" :change="change" @done="again" />
        </CenterRegion>
      </template>

      <FoldedPart :label="word('history')" @toggle="opened = true">
        <CenterRegion :title="word('historyTitle')" :resource="history" :is-empty="(answer) => answer.data.length === 0" :empty="word('noHistory')"><PointList :analysis="one" :points="history.data.value.data" placed /></CenterRegion>
      </FoldedPart>
      <LegalDialog :dialog="forms.dialog" />
    </StrategyPage>
  </RecordState>
</template>

<style scoped>
.stands { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.stands p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
</style>
