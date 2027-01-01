<script setup>
/*
 * One analysis: what its kind draws of the points that were kept, the suggestions found from the figures apart
 * from them until somebody keeps one, and what was replaced or left out with who did it.
 */
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import CapitalOptions from '../../../components/strategy/plans/CapitalOptions.vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import KindShape from '../../../components/marks/KindShape.vue';
import LawCard from '../../../components/strategy/LawCard.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import PointBody from '../../../components/strategy/plans/PointBody.vue';
import PointField from '../../../components/strategy/plans/PointField.vue';
import PointRows from '../../../components/strategy/plans/PointRows.vue';
import PointsWait from '../../../components/strategy/plans/PointsWait.vue';
import Tile from '../../../components/layout/Tile.vue';
import DecisionBar from '../../../components/strategy/DecisionBar.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import MarketFields from '../../../components/strategy/plans/MarketFields.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PlaceMap from '../../../components/strategy/plans/PlaceMap.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import SaidLines from '../../../components/strategy/SaidLines.vue';
import ScenarioCases from '../../../components/strategy/plans/ScenarioCases.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import UiButton from '../../../components/UiButton.vue';
import { asWritten, inOneLine } from '../../../lib/bilingual.js';
import { formatDateTime, formatFacts } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { countryName } from '../../../lib/countries.js';
import { LOOKED, PLACED, saysOf } from '../../../lib/strategy/analyses.js';
import { planAt } from '../../../lib/strategy/plans.js';
import { sentenceOf, sentencesOf } from '../../../lib/strategy/words.js';
import { useAnalysisForms } from '../../../composables/useAnalysisForms.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useNarrow } from '../../../composables/useNarrow.js';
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
const isPlaced = computed(() => PLACED.includes(kind.value));
const narrow = useNarrow('bar');
const DRAWN = { bcg: MarketFields, positioning: PlaceMap, scenarios: ScenarioCases, capital: CapitalOptions };

const turn = ref(0);
const again = () => { turn.value += 1; read.load(); };
const forms = useAnalysisForms(again);
const mayWrite = computed(() => auth.can('strategy.prepare') && one.value.state.value !== 'ended');
const add = computed(() => (mayWrite.value ? (place) => forms.point(one.value, null, place) : null));
const change = computed(() => (mayWrite.value ? (point) => forms.point(one.value, point) : null));

/** What the figures could not say when they were last looked at here. */
const notKnown = ref([]);
const mayLook = computed(() => mayWrite.value && LOOKED.includes(kind.value));
const ends = computed(() => (auth.can('strategy.prepare') ? [one.value.state.value === 'ended' ? { key: 'live', label: word('reopen'), said: word('reopened') } : { key: 'ended', label: word('end'), body: word('endBody'), said: word('isEnded') }] : []));
async function look() {
    const answer = await center.post(`/analyses/${id.value}/look`);
    notKnown.value = answer.data.not_known;

    return answer;
}

/** The point that is read: what was pressed, else the one that weighs most, which the server puts first. In a hand none is open until one is pressed. */
const pressed = ref(undefined);
const chosen = computed(() => one.value.items.find(({ id: its }) => its === pressed.value) ?? (narrow.value ? null : one.value.items[0] ?? null));
/** What it lacks, and where the first of it would be written. */
const emptyPlace = computed(() => (isPlaced.value ? one.value.drawn.places.find(({ missing }) => missing) ?? null : null));
const lacks = computed(() => {
    if (isPlaced.value) return one.value.items.length === 0 && emptyPlace.value ? [word('noneAnywhere')] : [];
    if (one.value.items.length === 0) return [word(`none.${kind.value}`)];

    return kind.value === 'positioning' ? sentencesOf(one.value.drawn?.missing ?? [], locale.value) : [];
});
const byPlace = computed(() => (isPlaced.value && one.value.items.length === 0 ? one.value.drawn.places.map((place) => ({ key: place.key, name: sentenceOf(place.name, locale.value), says: sentenceOf(place.missing, locale.value) })).filter(({ says }) => says) : []));
const wants = computed(() => one.value.suggestions.length > 0 || (one.value.state.value !== 'ended' && (mayLook.value || lacks.value.length > 0)));
/** What a product takes before it can be drawn stands beside the act that adds one. */
const needs = computed(() => (kind.value === 'bcg' && wants.value && one.value.suggestions.length === 0 ? one.value.drawn?.missing ?? [] : []));
const isEmpty = computed(() => !isPlaced.value && one.value.items.length === 0);
/** The sums of the drawing open where they are drawn. What has no sum in it, and what is drawn as a place, is a row beneath. */
const laid = computed(() => (isPlaced.value ? [] : { scenarios: one.value.drawn?.cases, capital: one.value.drawn?.options }[kind.value] ?? []).map(({ item_id: its }) => its));
const listed = computed(() => (isPlaced.value ? [] : one.value.items.filter(({ id: its }) => !laid.value.includes(its))));
const pointOf = (key) => one.value.items.find(({ id: its }) => String(its) === String(key)) ?? null;
const changes = computed(() => Object.fromEntries(laid.value.filter(pointOf).map((its) => [String(its), saysOf(pointOf(its), { t, locale: locale.value }).map((line) => line.text ?? line)])));
/** What stands under the drawing of its own figures, where there is something to lay out. */
const hasRest = computed(() => ({ bcg: () => Boolean(one.value.drawn?.instead), scenarios: () => one.value.drawn?.cases.length > 0, capital: () => one.value.drawn?.options.some(({ figures }) => figures) })[kind.value]?.() ?? false);
/** The law of each place, what somebody looked into first. */
const laws = computed(() => [...(one.value.drawn?.law ?? [])].filter(({ standing }) => standing.state !== 'not_permitted').sort((a, b) => (a.standing.state === 'not_researched') - (b.standing.state === 'not_researched')));
/** The places whose law this reader may not see stand together, for the same sentence holds of each. */
const closedLaws = computed(() => (one.value.drawn?.law ?? []).filter(({ standing }) => standing.state === 'not_permitted'));
const closedPlaces = computed(() => inOneLine(closedLaws.value.map(({ country }) => countryName(country, locale.value)), locale.value));

/** Asked for once somebody opens it. */
const opened = ref(false);
const history = useStrategyResource((ask) => ask(`/analyses/${id.value}/history`), { ready: () => opened.value, also: () => [id.value, turn.value] });
const about = computed(() => formatFacts([word('begun', { name: asWritten(one.value.made_by), at: formatDateTime(one.value.made_at, locale.value) }), one.value.looked_at ? word('lookedAt', { at: formatDateTime(one.value.looked_at, locale.value) }) : null], locale.value));
</script>

<template>
  <RecordState page :resource="read" :title="word('missing')" :body="word('missingBody')">
    <template #coming="{ state: comes, closed, again }"><PageComing :state="comes" :told="closed" form="step" :wide="8" :rows="[260, 190]" @retry="again" /></template>
    <StrategyPage v-if="one" :title="one.name" :subtitle="[t(`strategy.plans.kinds.${kind}.name`), one.state.value === 'ended' ? sentenceOf(one.state.label, locale) : null].filter(Boolean)">
      <template v-if="one.plan" #ways><OpenableLink class="way" :to="planAt(one.plan.id)"><bdi>{{ one.plan.name }}</bdi></OpenableLink></template>
      <template #actions>
        <DecisionBar :menu="narrow" :acts="ends" :act="(state) => center.patch(`/analyses/${id}`, { state })" :about="one.name" @done="again" />
      </template>

      <Gripping form="step" stacked :beside-first="one.suggestions.length > 0" :wide="wants || isPlaced ? 8 : 12" :rows="[260, 190]">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="isPlaced ? word('lead') : word(`drawn.${kind}`)" :wide="12" :grips="grips">
            <template v-if="mayWrite && laid.length > 0 && listed.length === 0" #acts><UiButton size="sm" :loading="forms.dialog.opening.value === 'point'" @click="add()">{{ t('strategy.plans.points.add') }}</UiButton></template>
            <p v-if="one.withheld > 0" class="quiet">{{ t('strategy.parts.region.withheld') }}</p>
            <PointField v-if="isPlaced" :analysis="one" :chosen="chosen?.id ?? null" :reads-under="narrow" :add="add" @choose="pressed = $event">
              <PointBody v-if="chosen" :key="chosen.id" :analysis="one" :point="chosen" :change="change" is-under @done="again" />
            </PointField>
            <p v-else-if="isEmpty && kind !== 'bcg'" class="empty"><KindShape :kind="kind" is-open /><span>{{ [t(`strategy.plans.kinds.${kind}.for`), wants ? null : word(`none.${kind}`)].filter(Boolean).join(' ') }}</span></p>
            <component :is="DRAWN[kind]" v-else-if="one.drawn" :drawn="one.drawn" v-bind="kind === 'scenarios' ? { changes } : kind === 'capital' ? { opens: true } : kind === 'bcg' ? { isToldBeside: needs.length > 0 } : {}">
              <template #opened="{ id: its }"><PointBody v-if="pointOf(its)" :analysis="one" :point="pointOf(its)" :change="change" is-under read-already @done="again" /></template>
            </component>
          </Tile>
        </template>
        <template v-if="wants || isPlaced" #beside="{ grips }">
          <PointsWait v-if="wants" :analysis="one" :look="mayLook ? look : null" :lacks="lacks" :needs="needs" :add="add ? () => add(emptyPlace?.key) : null" :looked="one.looked_at ? word('lookedAt', { at: formatDateTime(one.looked_at, locale) }) : null" :may-decide="mayWrite" :grips="grips" @done="again" />
          <Tile v-else-if="chosen" :title="sentenceOf(chosen.place.label, locale)" :wide="12" :grips="grips"><PointBody :key="chosen.id" :analysis="one" :point="chosen" :change="change" @done="again" /></Tile>
        </template>
        <Tile v-if="isPlaced && wants && chosen && !narrow" :title="sentenceOf(chosen.place.label, locale)" :wide="12"><PointBody :key="chosen.id" :analysis="one" :point="chosen" :change="change" @done="again" /></Tile>
        <Tile v-if="byPlace.length > 0" :title="word('byPlace')" :wide="12"><dl class="wanted"><div v-for="place in byPlace" :key="place.key"><dt>{{ place.name }}</dt><dd>{{ isolateFigures(place.says) }}</dd></div></dl></Tile>
        <Tile v-if="listed.length > 0" :title="word(`points.${kind}`)" :wide="12">
          <template v-if="mayWrite" #acts><UiButton size="sm" :loading="forms.dialog.opening.value === 'point'" @click="add()">{{ t('strategy.plans.points.add') }}</UiButton></template>
          <PointRows :analysis="one" :points="listed" :change="change" @done="again" />
        </Tile>
      </Gripping>
      <SaidLines v-if="notKnown.length > 0" :said="notKnown" :title="word('notKnown')" />
      <component :is="DRAWN[kind]" v-if="hasRest" :drawn="one.drawn" part="rest" />
      <Tile v-if="laws.length + closedLaws.length > 0" :title="word('law')" :wide="12"><p v-if="closedLaws.length > 0" class="closed"><strong>{{ closedPlaces }}</strong> {{ sentenceOf(closedLaws[0].standing.said, locale) }}</p><div v-if="laws.length > 0" class="laws"><LawCard v-for="law in laws" :key="law.country" :standing="law.standing" :title="countryName(law.country, locale)" brief /></div></Tile>

      <FoldedPart :label="word('history')" @toggle="opened = true">
        <CenterRegion :title="word('historyTitle')" :resource="history" :is-empty="(answer) => answer.data.length === 0" :empty="word('noHistory')"><PointRows :analysis="one" :points="history.data.value.data" past /></CenterRegion>
      </FoldedPart>
      <p class="quiet">{{ isolateFigures(about) }}</p>
      <LegalDialog :dialog="forms.dialog" />
    </StrategyPage>
  </RecordState>
</template>

<style scoped>
.wanted { display: grid; gap: var(--space-3); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.wanted dt { font-weight: var(--weight-name); }
.wanted dd { margin: 0; color: var(--text-2); }
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--text); }
.quiet { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.empty { --shape: clamp(160px, 20vw, 280px); --mark: var(--violet-lit); display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-6); block-size: 100%; margin: 0; font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); text-wrap: balance; }
.empty span { flex: 1 1 16rem; max-width: 24ch; }
.closed { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-3); }
.closed strong { margin-inline-end: var(--space-2); font-weight: var(--weight-name); color: var(--text); }
.laws { --box-inset: 0; --box-ground: transparent; display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 24rem), 1fr)); gap: var(--space-6); }
</style>
