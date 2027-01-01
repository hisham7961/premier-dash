<script setup>
/*
 * Options of several companies in the order the criteria put them, with what is left of the sum somebody named after each. It is a proposal with its
 * reasons: why each stands where it does can be opened, and nothing is moved by it. It leads its page, or stands under what does (`leads`).
 */
import { computed, ref } from 'vue';
import FactList from '../../legal/FactList.vue';
import FigureValue from '../../FigureValue.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import Gripping from '../../layout/Gripping.vue';
import LaidOrder from './LaidOrder.vue';
import LawCard from '../LawCard.vue';
import ListNotes from '../../legal/ListNotes.vue';
import OptionTies from './OptionTies.vue';
import SaidLines from '../SaidLines.vue';
import ScoreCard from '../ScoreCard.vue';
import SegmentedTabs from '../../SegmentedTabs.vue';
import Tile from '../../layout/Tile.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { callsBy, monthOf, optionAt } from '../../../lib/strategy/group.js';
import { countryName } from '../../../lib/countries.js';
import { emptyText, isAvailable } from '../../../lib/metric.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { formatPercent } from '../../../lib/money.js';
import { pointsOf, sentenceOf, sentencesOf } from '../../../lib/strategy/words.js';
import { sayFiguresAreSupposed } from '../../../composables/useEstimates.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    worked: { type: Object, required: true },
    scope: { type: Object, required: true },
    /** The forms of the page, for a reader who may write; null for one who reads. */
    forms: { type: Object, default: null },
    title: { type: String, required: true },
    note: { type: String, default: null },
    leads: { type: Boolean, default: true },
});

const { t, tn, locale } = useI18n();
// What stands on top says it of every amount here.
sayFiguresAreSupposed();
const word = (key, values) => t(`strategy.group.laid.${key}`, values);
const called = computed(() => callsBy(props.scope, locale.value));
const titles = computed(() => Object.fromEntries([...props.worked.outside, ...props.worked.rows.map(({ option }) => option)].map((one) => [one.id, one.title])));
const decimals = computed(() => props.worked.rows.map(({ need }) => need).find(isAvailable)?.decimals ?? 2);
const nameOfPart = (key) => sentenceOf(props.worked.criteria.find((one) => one.key === key)?.said, locale.value) ?? key;

const available = computed(() => (props.worked.available ? { state: 'ok', value: props.worked.available, currency: props.worked.currency, decimals: decimals.value } : null));
const taken = computed(() => (isAvailable(props.worked.taken) ? props.worked.taken : null));
const rates = computed(() => `${word('rates')} ${formatDate(props.worked.rates_on, locale.value)}`);
const rows = computed(() => props.worked.rows.map((one) => ({
    ...one, id: one.option.id, title: one.option.title, to: optionAt(one.option), points: pointsOf(one.score.value, locale.value),
    about: [called.value(one.option.company_id), t(`strategy.group.acts.${one.option.act}`), countryName(one.option.country, locale.value), monthOf(one.option.begins_in, locale.value)].filter(Boolean),
    // The sentence of a state that rests on another option names it.
    why: [sentenceOf(one.said, locale.value), one.because.length > 0 ? formatList(one.because.map((id) => asWritten(titles.value[id] ?? '')).filter(Boolean), locale.value) : null, isAvailable(one.need) ? null : emptyText(one.need, null, t, locale.value)].filter(Boolean),
})));

const by = ref('company');
const spreads = computed(() => ['company', 'country', 'act'].map((value) => ({ value, label: word(`by.${value}`) })));
const nameOfPlace = (key) => ({ company: () => called.value(key), country: () => (key ? countryName(key, locale.value) : null), act: () => t(`strategy.group.acts.${key}`) })[by.value]() ?? word('noPlace');
const spread = computed(() => props.worked.spread[by.value].map((one) => ({
    ...one, id: one.key ?? 'none', name: nameOfPlace(one.key), wide: Number(one.share ?? 0), share: one.share === null ? t('strategy.parts.notKnown') : formatPercent(one.share, { locale: locale.value, decimals: 1 }),
})));
const notes = computed(() => [
    ...sentencesOf(props.worked.said ?? [], locale.value),
    props.worked.is_cut ? tn('strategy.group.laid.cut', props.worked.rows.length) : null,
    props.worked.over.length > 0 ? word('over', { options: formatList(props.worked.over.map((one) => asWritten(one.title)), locale.value) }) : null,
].filter(Boolean));
const how = computed(() => props.worked.criteria.map((one) => ({ key: one.key, label: sentenceOf(one.said, locale.value), value: sentenceOf(one.how, locale.value), sentence: true })));
</script>

<template>
  <div class="laid">
    <Gripping v-if="leads" :form="$slots.beside ? 'step' : 'plain'" :wide="8" :rows="[420, 0]">
      <template #lead="{ grips }"><Tile rank="lead" :title="title" :period="rates" :wide="12" :grips="grips"><LaidOrder :rows="rows" :available="available" :taken="taken" :taken-none="emptyText(worked.taken, t('strategy.parts.notKnown'), t, locale)" /></Tile></template>
      <template v-if="$slots.beside" #beside="{ grips }"><slot name="beside" :grips="grips" /></template>
    </Gripping>
    <Tile v-else :title="title" :period="[note, rates].filter(Boolean).join(' ')" :wide="12"><LaidOrder :rows="rows" :available="available" :taken="taken" :taken-none="emptyText(worked.taken, t('strategy.parts.notKnown'), t, locale)" /></Tile>
    <ListNotes :notes="notes" />
    <div class="laid__pair">
      <OptionTies :worked="worked" :called="called" :titles="titles" :forms="forms" />
      <Tile v-if="worked.spread.company.length > 0" :title="word('spread')" :wide="6">
        <SegmentedTabs v-model="by" :options="spreads" :aria-label="word('spread')" />
        <ul class="laid__spread">
          <li v-for="row in spread" :key="row.id"><span><bdi>{{ row.name }}</bdi></span><b>{{ row.share }}</b><i aria-hidden="true"><i :style="{ inlineSize: `${row.wide}%` }" /></i><small><FigureValue :metric="row.amount" /></small></li>
        </ul>
      </Tile>
    </div>
    <Tile :title="word('why')" :wide="12">
      <FoldedPart v-for="row in rows" :key="row.id" :label="asWritten(row.title)">
        <div class="laid__why">
          <ScoreCard :title="word('scoreOf')" :score="row.score" :name-of="nameOfPart" />
          <LawCard v-if="row.law && row.law.state !== 'did_not_answer'" :standing="row.law" />
          <SaidLines v-else-if="row.law" :said="row.law.said" />
        </div>
      </FoldedPart>
      <FoldedPart :label="word('how')"><FactList :facts="how" /></FoldedPart>
    </Tile>
  </div>
</template>

<style scoped>
.laid, .laid__pair { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.laid.laid > * { grid-column: 1 / -1; }
@media (min-width: 1100px) { .laid__pair { grid-template-columns: repeat(12, minmax(0, 1fr)); } .laid__pair > :only-child { grid-column: 1 / -1; } }
.laid__spread { display: grid; gap: var(--space-4); margin: var(--space-4) 0 0; padding: 0; list-style: none; font-size: var(--type-2); line-height: var(--leading-body); }
.laid__spread li { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: baseline; gap: var(--space-1) var(--space-3); }
.laid__spread b { font-size: var(--type-3); font-weight: var(--weight-figure); }
.laid__spread li > i { grid-column: 1 / -1; block-size: 12px; border-radius: var(--corner-pill); background: color-mix(in srgb, var(--ring-rest) 55%, transparent); overflow: hidden; }
.laid__spread i i { display: block; block-size: 100%; border-radius: var(--corner-pill); background: var(--azure-hue); }
.laid__spread small { font-size: var(--type-1); color: var(--text-2); }
.laid__why { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 24rem), 1fr)); gap: var(--space-3); align-items: start; padding-block: var(--space-2); }
</style>
