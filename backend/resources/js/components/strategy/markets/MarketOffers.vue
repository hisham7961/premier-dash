<script setup>
/*
 * What the company sells, held against one market: who asks for it, what troubles buyers, what it costs
 * there, over which channels it is sold, and what is left of a price that is tried. Tried figures are kept nowhere.
 */
import { computed, ref } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import DataTable from '../../DataTable.vue';
import FactList from '../../legal/FactList.vue';
import FigureValue from '../../FigureValue.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import OfferStock from './OfferStock.vue';
import SaidLines from '../SaidLines.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { roundDecimalString } from '../../../lib/money.js';
import { amountOf, placesOf } from '../../../lib/strategy/know.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { isAvailable } from '../../../lib/metric.js';
import { formatDate, formatFacts, formatList, formatNumber } from '../../../lib/format.js';
import { formatPercent } from '../../../lib/money.js';
import { isolateFigures } from '../../figureText.js';
import { labelOf } from '../../../lib/strategy/markets.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';

const props = defineProps({
    market: { type: [Number, String], required: true },
    currency: { type: String, default: null },
    forms: { type: Object, required: true },
    mayTry: { type: Boolean, default: false },
});
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.markets.offers.${key}`, values);
const center = useStrategyApi();
const offers = useStrategyResource((ask) => ask(`/markets/${props.market}/offers`), { also: () => props.market });
const dialog = useDialog();
/** What came of a price that was tried, by the key of the offer. */
const tried = ref({});
/** The offers whose stock was asked for. */
const stocks = ref([]);
const turnStock = (key) => { stocks.value = stocks.value.includes(key) ? stocks.value.filter((one) => one !== key) : [...stocks.value, key]; };

const count = (value) => formatNumber(value, { locale: locale.value });
const names = (list) => (list?.length > 0 ? formatList(list.map(asWritten), locale.value) : null);
const sources = (facts) => formatList([...new Set(facts.map((one) => one.source_name ?? one.entered_by).filter(Boolean))].map(asWritten), locale.value);
const toldBy = (facts) => (facts.length > 0 ? formatFacts([tn('strategy.markets.offers.times', facts.length), sources(facts)], locale.value) : null);
const amount = (value, currency) => amountOf(value, currency, locale.value);

const rows = computed(() => (offers.data.value?.data ?? []).map((one) => ({
    one, key: one.offer.key, name: inLocale(one.offer, 'name', locale.value), stands: one.ours?.stands ?? null,
    facts: [
        { key: 'asked', label: word('asked'), value: toldBy(one.asked_for), sentence: true },
        { key: 'problems', label: word('problems'), value: one.problems.length > 0 ? names(one.problems.map(({ text }) => text).filter(Boolean)) ?? toldBy(one.problems) : null, sentence: true },
        { key: 'prices', label: word('prices'), sentence: true, value: one.prices ? formatFacts([
            word('band', { low: amount(one.prices.low, one.prices.currency), middle: amount(one.prices.middle, one.prices.currency), high: amount(one.prices.high, one.prices.currency) }),
            tn('strategy.markets.offers.seen', one.prices.seen, { day: formatDate(one.prices.oldest_on, locale.value) }),
        ], locale.value) : null },
        { key: 'notAdded', label: word('notAdded'), value: one.prices?.not_added > 0 ? word('notAddedSays', { n: count(one.prices.not_added) }) : null, sentence: true },
        { key: 'assumed', label: word('assumed'), value: one.prices?.assumed > 0 ? word('assumedSays', { n: count(one.prices.assumed) }) : null, sentence: true },
        { key: 'ours', label: word('ours'), sentence: true, value: one.ours ? formatFacts([amount(one.ours.amount, one.ours.currency), one.ours.there && one.ours.currency !== one.prices?.currency ? word('there', { amount: amount(roundDecimalString(one.ours.there, placesOf(one.prices.currency)), one.prices.currency) }) : null], locale.value) : null },
        { key: 'both', label: word('both'), value: names(one.channels.both), sentence: true },
        { key: 'notOurs', label: word('notOurs'), value: names(one.channels.not_ours), sentence: true },
    ],
})));
/** What is open for every offer is said once above them, and beside each stands only its own. */
const openForAll = computed(() => (rows.value.length < 2 ? [] : rows.value[0].one.open.filter((line) => rows.value.every(({ one }) => one.open.some((other) => other.text === line.text)))));
const ownOpen = (one) => one.open.filter((line) => !openForAll.value.some((other) => other.text === line.text));
const capacity = computed(() => (offers.data.value?.meta.capacity ?? []).map(({ value }) => (typeof value === 'string' ? value : value?.text ?? (value?.amount ? `${value.amount} ${value.unit ?? ''}`.trim() : null))).filter(Boolean));

const columns = computed(() => [
    { key: 'name', label: word('price'), primary: true },
    { key: 'left', label: word('left'), numeric: true }, { key: 'share', label: word('share'), numeric: true }, { key: 'covers', label: word('covers') },
]);
const triedRows = (answer) => answer.tried.map((one) => ({ ...one, id: one.name }));
const priceName = (one) => (['low', 'middle', 'high'].includes(one.name) ? word(`of.${one.name}`, { amount: amount(one.price, one.currency) }) : amount(one.price, one.currency));
const restsOn = (answer) => formatList(Object.entries(answer.rests_on).map(([basis, n]) => `${t(`strategy.parts.project.bases.${basis}`)} ${count(n)}`), locale.value);
const tryIt = (one) => dialog.ask(props.forms.tryPrices(one.offer, one.prices?.currency ?? props.currency, (body) => center.post(`/markets/${props.market}/margins`, body), (answer) => { tried.value = { ...tried.value, [one.offer.key]: answer.data }; }));
</script>

<template>
  <CenterRegion :title="word('title')" :subtitle="word('subtitle')" :resource="offers" :is-empty="() => rows.length === 0" :empty="word('none')">
    <SaidLines class="for-all" :said="openForAll" :title="word('openForAll')" />
    <div class="offers">
      <article v-for="row in rows" :key="row.key" class="offer">
        <header>
          <h3><bdi>{{ row.name }}</bdi></h3>
          <StatusChip v-if="row.stands" tone="info" :label="labelOf(row.stands, locale)" />
          <UiButton size="sm" class="offer__acts" :aria-expanded="stocks.includes(row.key)" :aria-label="`${word('stock')}: ${row.name}`" @click="turnStock(row.key)">{{ word('stock') }}</UiButton>
          <UiButton v-if="mayTry" size="sm" :aria-label="`${word('try')}: ${row.name}`" @click="tryIt(row.one)">{{ word('try') }}</UiButton>
        </header>
        <FactList :facts="row.facts" />
        <SaidLines :said="ownOpen(row.one)" :title="word('open')" />
        <OfferStock v-if="stocks.includes(row.key)" :market="market" :offer="row.one.offer" />
        <div v-if="tried[row.key]" class="tried" role="status">
          <h4>{{ word('tried') }}</h4>
          <DataTable :columns="columns" :rows="triedRows(tried[row.key])">
            <template #cell-name="{ row: one }"><span class="tried__price">{{ isolateFigures(priceName(one)) }}</span></template>
            <template #cell-left="{ row: one }"><FigureValue :metric="one.left" /></template>
            <template #cell-share="{ row: one }"><span v-if="isAvailable(one.left_percent)" class="num">{{ formatPercent(one.left_percent.value, { locale, decimals: 1 }) }}</span><span v-else>{{ t('strategy.parts.notKnown') }}</span></template>
            <template #cell-covers="{ row: one }"><StatusChip :tone="one.covers_the_cost === null ? 'neutral' : one.covers_the_cost ? 'positive' : 'danger'" :label="one.covers_the_cost === null ? t('strategy.parts.notKnown') : word(one.covers_the_cost ? 'coversYes' : 'coversNo')" /></template>
          </DataTable>
          <p>{{ isolateFigures(word('restsOn', { of: restsOn(tried[row.key]) })) }} {{ word('notKept') }}</p>
        </div>
      </article>
    </div>
    <div class="room">
      <h3>{{ word('room') }}</h3>
      <p v-if="capacity.length > 0">{{ word('roomOf') }}</p>
      <p v-for="line in capacity" :key="line"><bdi>{{ line }}</bdi></p>
      <SaidLines v-if="capacity.length === 0" :said="offers.data.value?.meta.capacity_is_open" />
    </div>
    <LegalDialog :dialog="dialog" />
  </CenterRegion>
</template>

<style scoped>
.for-all { margin-block-end: var(--space-3); }
.offers { display: grid; grid-template-columns: minmax(0, 1fr); }
.offer { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); padding-block: var(--space-4); border-block-end: 1px solid var(--border); }
.offer:first-child { padding-block-start: 0; }
.offer header { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.offer h3, .room h3 { margin: 0; font-size: var(--type-2); font-weight: 500; }
.offer__acts { margin-inline-start: auto; }
.tried { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); padding: var(--space-3); background: var(--surface-sunken); border-radius: var(--radius-sm); }
.tried h4 { margin: 0; font-size: var(--type-1); font-weight: 500; }
.tried p, .room p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.tried__price { font-weight: 500; }
.room { display: grid; gap: var(--space-1); padding-block-start: var(--space-4); }
@media (max-width: 640px) {
    .offer h3 { flex-basis: 100%; }
    .offer__acts { margin-inline-start: 0; }
}
</style>
