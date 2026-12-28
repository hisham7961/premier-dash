<script setup>
/*
 * Options of several companies in the order the criteria put them, with what is left of the sum somebody named after
 * each. It is a proposal with its reasons: why each stands where it does can be opened, and nothing is moved by it.
 */
import { computed, ref } from 'vue';
import DataTable from '../../DataTable.vue';
import FactList from '../../legal/FactList.vue';
import FigureValue from '../../FigureValue.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import LawCard from '../LawCard.vue';
import ListNotes from '../../legal/ListNotes.vue';
import OptionTies from './OptionTies.vue';
import SaidLines from '../SaidLines.vue';
import ScoreCard from '../ScoreCard.vue';
import SegmentedTabs from '../../SegmentedTabs.vue';
import OpenableName from '../../OpenableName.vue';
import StatusChip from '../../StatusChip.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { callsBy, monthOf, optionAt, placeTone, placeWord } from '../../../lib/strategy/group.js';
import { countryName } from '../../../lib/countries.js';
import { emptyText, isAvailable } from '../../../lib/metric.js';
import { formatDate, formatList, formatNumber } from '../../../lib/format.js';
import { formatDecimal, formatPercent } from '../../../lib/money.js';
import { isolateFigures } from '../../figureText.js';
import { pointsOf, sentenceOf } from '../../../lib/strategy/words.js';
import { sayFiguresAreSupposed } from '../../../composables/useEstimates.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    worked: { type: Object, required: true },
    scope: { type: Object, required: true },
    /** The forms of the page, for a reader who may write; null for one who reads. */
    forms: { type: Object, default: null },
});

const { t, tn, locale } = useI18n();
// What stands on top says it of every amount here.
sayFiguresAreSupposed();
const word = (key, values) => t(`strategy.group.laid.${key}`, values);
const called = computed(() => callsBy(props.scope, locale.value));
const titles = computed(() => Object.fromEntries([...props.worked.outside, ...props.worked.rows.map(({ option }) => option)].map((one) => [one.id, one.title])));
const decimals = computed(() => props.worked.rows.map(({ need }) => need).find(isAvailable)?.decimals ?? 2);
const nameOfPart = (key) => sentenceOf(props.worked.criteria.find((one) => one.key === key)?.said, locale.value) ?? key;

const facts = computed(() => [
    { key: 'available', label: word('available'), value: props.worked.available ? `${formatDecimal(props.worked.available, { decimals: decimals.value, locale: locale.value })} ${props.worked.currency}` : word('noSum') },
    { key: 'taken', label: word(props.worked.available ? 'taken' : 'comesTo'), value: isAvailable(props.worked.taken) ? `${formatDecimal(props.worked.taken.value, { decimals: decimals.value, locale: locale.value })} ${props.worked.taken.currency}` : emptyText(props.worked.taken, t('strategy.parts.notKnown'), t, locale.value) },
    { key: 'rates', label: word('rates'), value: formatDate(props.worked.rates_on, locale.value) },
]);
const columns = computed(() => [
    { key: 'place', label: word('place'), numeric: true }, { key: 'title', label: word('option'), primary: true, prose: true },
    { key: 'need', label: word('need'), numeric: true }, ...(props.worked.available ? [{ key: 'left', label: word('left'), numeric: true }] : []), { key: 'score', label: word('score'), numeric: true }, { key: 'state', label: word('stands') },
]);
const rows = computed(() => props.worked.rows.map((one) => ({
    ...one, id: one.option.id, title: one.option.title, points: pointsOf(one.score.value, locale.value),
    about: [called.value(one.option.company_id), t(`strategy.group.acts.${one.option.act}`), countryName(one.option.country, locale.value), monthOf(one.option.begins_in, locale.value)].filter(Boolean),
    // The sentence of a state that rests on another option names it.
    why: [sentenceOf(one.said, locale.value), one.because.length > 0 ? formatList(one.because.map((id) => asWritten(titles.value[id] ?? '')).filter(Boolean), locale.value) : null, isAvailable(one.need) ? null : emptyText(one.need, null, t, locale.value)].filter(Boolean),
})));

const by = ref('company');
const spreads = computed(() => ['company', 'country', 'act'].map((value) => ({ value, label: word(`by.${value}`) })));
const spreadColumns = computed(() => [{ key: 'name', label: word(`by.${by.value}`), primary: true }, { key: 'amount', label: word('takes'), numeric: true }, { key: 'share', label: word('share'), numeric: true }]);
const nameOfPlace = (key) => ({ company: () => called.value(key), country: () => (key ? countryName(key, locale.value) : null), act: () => t(`strategy.group.acts.${key}`) })[by.value]() ?? word('noPlace');
const spread = computed(() => props.worked.spread[by.value].map((one) => ({
    ...one, id: one.key ?? 'none', name: nameOfPlace(one.key), share: one.share === null ? t('strategy.parts.notKnown') : formatPercent(one.share, { locale: locale.value, decimals: 1 }),
})));
const notes = computed(() => [
    props.worked.is_cut ? tn('strategy.group.laid.cut', props.worked.rows.length) : null,
    props.worked.over.length > 0 ? word('over', { options: formatList(props.worked.over.map((one) => asWritten(one.title)), locale.value) }) : null,
].filter(Boolean));
const how = computed(() => props.worked.criteria.map((one) => ({ key: one.key, label: sentenceOf(one.said, locale.value), value: sentenceOf(one.how, locale.value), sentence: true })));
</script>

<template>
  <div class="laid">
    <SaidLines :said="worked.said" />
    <FactList :facts="facts" />
    <DataTable :columns="columns" :rows="rows">
      <template #cell-place="{ row }"><span class="num">{{ row.place === null ? '' : formatNumber(row.place, { locale }) }}</span></template>
      <template #cell-title="{ row }"><OpenableName class="laid__name" :to="optionAt(row.option)"><bdi>{{ row.title }}</bdi></OpenableName><span class="laid__more"><span v-for="one in row.about" :key="one"><bdi>{{ one }}</bdi></span></span></template>
      <template #cell-need="{ row }"><FigureValue :metric="row.need" /></template>
      <template #cell-left="{ row }"><FigureValue v-if="row.left" :metric="row.left" /><span v-else class="laid__more">{{ word('noneLeft') }}</span></template>
      <template #cell-score="{ row }"><span v-if="row.points" class="num">{{ row.points }}</span><span v-else class="laid__more">{{ t('strategy.parts.notKnown') }}</span></template>
      <template #cell-state="{ row }"><span class="laid__state"><StatusChip :tone="placeTone(row.state)" :label="t(placeWord(row.state, worked.available))" /><small v-for="line in row.why" :key="line">{{ isolateFigures(line) }}</small></span></template>
    </DataTable>
    <ListNotes :notes="notes" />
    <OptionTies :worked="worked" :called="called" :titles="titles" :forms="forms" />
    <section class="laid__part">
      <h3>{{ word('spread') }}</h3>
      <SegmentedTabs v-model="by" :options="spreads" :aria-label="word('spread')" />
      <DataTable :columns="spreadColumns" :rows="spread">
        <template #cell-name="{ row }"><bdi>{{ row.name }}</bdi></template>
        <template #cell-amount="{ row }"><FigureValue :metric="row.amount" /></template>
      </DataTable>
    </section>
    <section class="laid__part">
      <h3>{{ word('why') }}</h3>
      <FoldedPart v-for="row in rows" :key="row.id" :label="asWritten(row.title)">
        <div class="laid__why">
          <ScoreCard :title="word('scoreOf')" :score="row.score" :name-of="nameOfPart" />
          <LawCard v-if="row.law && row.law.state !== 'did_not_answer'" :standing="row.law" />
          <SaidLines v-else-if="row.law" :said="row.law.said" />
        </div>
      </FoldedPart>
      <FoldedPart :label="word('how')"><FactList :facts="how" /></FoldedPart>
    </section>
  </div>
</template>

<style scoped>
.laid { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
.laid__name { font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
.laid__more { display: flex; flex-wrap: wrap; gap: 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.laid__state { display: grid; justify-items: start; gap: var(--space-1); white-space: normal; }
.laid__state small { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); overflow-wrap: anywhere; }
.laid__part { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); margin-block-start: var(--space-2); }
.laid__part h3 { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); font-weight: 500; color: var(--text); }
.laid__why { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 24rem), 1fr)); gap: var(--space-3); align-items: start; padding-block: var(--space-2); }
</style>
