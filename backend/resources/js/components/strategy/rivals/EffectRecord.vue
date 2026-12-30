<script setup>
/* One change or one outlook in full: what was seen or is expected, on what it rests, what it may come to for us, and what could be done. No price of ours is moved from here. */
import { computed, ref } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import ChartFigure from '../ChartFigure.vue';
import ConfidenceNote from '../ConfidenceNote.vue';
import EffectFigures from './EffectFigures.vue';
import FactList from '../../legal/FactList.vue';
import ForecastChart from '../../ForecastChart.vue';
import LawCard from '../LawCard.vue';
import NothingYet from '../../legal/NothingYet.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import Piece from '../../layout/Piece.vue';
import PriceMove from './PriceMove.vue';
import PlainForm from '../../legal/PlainForm.vue';
import RecordState from '../../legal/RecordState.vue';
import ResponseChoices from './ResponseChoices.vue';
import SaidLines from '../SaidLines.vue';
import SaidRecord from '../SaidRecord.vue';
import WatchOutlook from './WatchOutlook.vue';
import { countryName } from '../../../lib/countries.js';
import { daysOf, sentenceOf } from '../../../lib/strategy/words.js';
import { decimalsOf, formatPercent } from '../../../lib/money.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { hasCases, labelOf, wayOf } from '../../../lib/strategy/rivals.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const props = defineProps({
    /** change | outlook */
    of: { type: String, required: true },
    id: { type: String, required: true },
});
defineEmits(['chosen']);
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.rivals.effect.${key}`, values);
/** What somebody supposes in place of the usual cases. */
const supposed = ref(null);
const asked = computed(() => (supposed.value === null ? {} : { 'suppose[0][volume]': '0', 'suppose[1][volume]': supposed.value.volume, 'suppose[1][price]': supposed.value.price ?? '0' }));
const effect = useStrategyResource((ask) => ask(`/rival-${props.of}s/${props.id}/effect`, asked.value), { also: () => [props.of, props.id, asked.value] });
const one = computed(() => effect.data.value?.data ?? null);
const about = computed(() => one.value.about);
const day = (value) => (value ? formatDate(value, locale.value) : null);
const count = (value) => formatNumber(value, { locale: locale.value });
/** What became of an outlook that stands no more, and on which day. */
const became = computed(() => {
    const { state, settled_on: on } = about.value;

    return !state || state.value === 'current' ? null : `${labelOf(state, locale.value)}. ${on ? day(on) : ''}`.trim();
});
const nature = computed(() => (props.of === 'change' ? about.value.nature : about.value.kind));

/** Theirs that went down presses on us, and theirs that went up gives room. What is no price keeps the hue of what is only seen. */
const hue = computed(() => {
    if (props.of === 'outlook') return nature.value.value === 'to_watch' ? 'amber' : 'violet';
    const way = about.value.percent ? wayOf(about.value.percent) : null;

    return way === 'below' ? 'coral' : way === 'above' ? 'teal' : 'sky';
});
const facts = computed(() => (props.of === 'change'
    ? [{ key: 'seen', label: word('seen'), value: day(about.value.seen_on) }, { key: 'before', label: word('before'), value: day(about.value.was_seen_on) }]
    : [
        { key: 'expected', label: word('expected'), value: about.value.expected_from ? daysOf({ start: about.value.expected_from, end: about.value.expected_to ?? about.value.expected_from }, locale.value) : null, sentence: true },
        { key: 'worked', label: word('workedOn'), value: day(about.value.worked_on) },
    ]));
const forecast = computed(() => {
    const said = props.of === 'outlook' ? about.value.forecast : null;
    if (!said) return null;
    const { method_label: method, sample, horizon, accuracy } = said;

    return {
        ...said, currency: about.value.basis.currency, decimals: Math.max(2, ...said.points.map(({ value }) => decimalsOf(value))),
        days: { start: said.history[0]?.bucket ?? said.points[0].bucket, end: said.points.at(-1).bucket },
        how: [
            word('method', { method: saidIn(method, locale.value), n: count(sample), ahead: count(horizon) }),
            accuracy?.mape !== null && accuracy?.mape !== undefined ? word('error', { share: formatPercent(accuracy.mape, { locale: locale.value, decimals: 1 }), n: count(accuracy.buckets_scored) }) : word('noError'),
            said.points.every(({ lower }) => lower === null) ? word('noRange') : word('range'),
        ],
    };
});
const suppose = [
    { key: 'volume', type: 'percent', label: word('suppose.volume'), hint: isolateFigures(word('suppose.volumeHint')), required: true },
    { key: 'price', type: 'percent', label: word('suppose.price'), hint: word('suppose.priceHint') },
];
</script>

<template>
  <RecordState :resource="effect" :title="word('missing')" :body="word('missingBody')">
    <template v-if="one">
      <SaidRecord :kind="labelOf(nature, locale)" :hue="hue" :open="nature.value === 'to_watch'" :said="sentenceOf(about.said, locale)" :line="[about.weight ? labelOf(about.weight, locale) : null, became]">
        <p v-if="about.out_of_date" class="note" role="status">{{ sentenceOf(about.out_of_date, locale) }}</p>
        <PriceMove v-if="about.is?.amount" class="moved" :was="about.was" :is="about.is" :percent="about.percent" bars />
        <FactList class="facts" :facts="facts" />
        <SaidLines :said="about.because ?? about.limits" :title="word(of === 'change' ? 'why' : 'limitsOfIt')" />
        <SaidLines v-if="about.instead" :said="about.instead" :title="word('instead')" />
        <p class="note">{{ of === 'change' ? word('asSeen') : t(`strategy.rivals.ahead.means.${nature.value}`) }}</p>
        <ConfidenceNote v-if="about.confidence && nature.value !== 'to_watch'" :confidence="about.confidence" />
        <template #acts>
          <span class="ways">
            <OpenableLink class="way" :to="`/strategy/competitors/${about.party.id}`"><bdi>{{ inLocale(about.party, 'name', locale) }}</bdi></OpenableLink>
            <OpenableLink v-if="about.item" class="way" :to="`/strategy/competitors/${about.party.id}?tab=items&item=${about.item.id}`"><bdi>{{ about.item.name }}</bdi></OpenableLink>
          </span>
          <WatchOutlook v-if="of === 'outlook' && nature.value === 'to_watch'" :outlook="about" />
        </template>
        <template v-if="forecast" #under>
          <Piece as="div" class="course"><ChartFigure :title="word('chart')" :days="forecast.days" :unit="forecast.currency" :method="forecast.how">
            <ForecastChart :history="forecast.history" :points="forecast.points" :currency="forecast.currency" :currency-decimals="forecast.decimals" :grain="forecast.grain" :label="word('chart')" />
          </ChartFigure></Piece>
        </template>
        <template #beside>
          <CenterRegion :title="word('title')" :subtitle="word('note')">
            <NothingYet v-if="effect.data.value.meta.withheld" :text="word('withheld')" />
            <EffectFigures :effect="one" />
            <PlainForm v-if="hasCases(one)" class="suppose" :fields="suppose" :action="word('suppose.act')" :send="(body) => { supposed = body; }" />
          </CenterRegion>
        </template>
      </SaidRecord>

      <ResponseChoices :about="{ [of]: about.id }" :responses="one.responses" :suppose="supposed" :said="sentenceOf(about.said, locale)" @chosen="$emit('chosen', $event)" />
      <LawCard v-if="one.law" :standing="one.law.standing" :title="word('law', { country: countryName(one.law.country, locale) })" />
    </template>
  </RecordState>
</template>

<style scoped>
.moved { justify-self: stretch; max-inline-size: 34rem; color: var(--hue); }
.facts { justify-self: stretch; max-inline-size: 34rem; }
.ways { display: flex; flex-wrap: wrap; gap: 0 var(--space-5); }
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
.note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
/* The course stands under what it says, in the column of the lead. */
.course { padding: var(--space-4) var(--space-5); }
.suppose { margin-block-start: var(--space-4); }
</style>
