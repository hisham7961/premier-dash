<script setup>
/*
 * What the company sells, held against one market: who asks for it, what troubles buyers, what it costs
 * there, over which channels it is sold, and what is left of a price that is tried. Tried figures are kept nowhere.
 * The prices seen there lie on one scale for each currency with ours marked among them; what holds for several offers is said once.
 */
import { computed, ref } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import DataTable from '../../DataTable.vue';
import FigureText from '../../ui/FigureText.vue';
import FigureValue from '../../FigureValue.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import OfferStock from './OfferStock.vue';
import SaidLines from '../SaidLines.vue';
import StatusChip from '../../StatusChip.vue';
import Stretch from '../../marks/Stretch.vue';
import UiButton from '../../UiButton.vue';
import { roundDecimalString } from '../../../lib/money.js';
import { amountOf, placesOf } from '../../../lib/strategy/know.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { isAvailable } from '../../../lib/metric.js';
import { formatDate, formatFacts, formatList, formatNumber } from '../../../lib/format.js';
import { formatPercent } from '../../../lib/money.js';
import { isolateFigures } from '../../figureText.js';
import { labelOf } from '../../../lib/strategy/markets.js';
import { sentencesOf } from '../../../lib/strategy/words.js';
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
const line = (key, value) => (value ? { key, label: word(key), value } : null);

const answers = computed(() => offers.data.value?.data ?? []);
/** Over which channels things are sold there: the same for every offer, and then said once of all. */
const channelsOf = ({ channels }) => [line('both', names(channels.both)), line('notOurs', names(channels.not_ours))].filter(Boolean);
const channelsOfAll = computed(() => (answers.value.length > 1 && new Set(answers.value.map((one) => JSON.stringify(channelsOf(one)))).size === 1 ? channelsOf(answers.value[0]) : []));

/** Prices of one currency lie on one scale from nought, so that two offers are held against each other. */
const top = (currency) => Math.max(...answers.value.filter(({ prices }) => prices?.currency === currency).flatMap(({ prices, ours }) => [Number(prices.high), Number(ours?.there ?? 0)]));
const drawnOf = ({ prices, ours }) => {
    const high = prices ? top(prices.currency) : 0;
    if (!(high > 0)) return null;
    const at = (value) => `${(Number(value) / high) * 100}%`;

    return { from: at(prices.low), wide: `${(Math.max(Number(prices.high) - Number(prices.low), high / 100) / high) * 100}%`, middle: at(prices.middle), ours: ours?.there ? at(ours.there) : null };
};
const rows = computed(() => answers.value.map((one) => ({
    one, key: one.offer.key, name: inLocale(one.offer, 'name', locale.value), stands: one.ours?.stands ?? null, drawn: drawnOf(one),
    price: one.ours ? { value: one.ours.amount, currency: one.ours.currency, decimals: placesOf(one.ours.currency) } : null,
    there: one.ours?.there && one.ours.currency !== one.prices?.currency ? word('there', { amount: amount(roundDecimalString(one.ours.there, placesOf(one.prices.currency)), one.prices.currency) }) : null,
    band: one.prices ? formatFacts([
        word('band', { low: amount(one.prices.low, one.prices.currency), middle: amount(one.prices.middle, one.prices.currency), high: amount(one.prices.high, one.prices.currency) }),
        tn('strategy.markets.offers.seen', one.prices.seen, { day: formatDate(one.prices.oldest_on, locale.value) }),
    ], locale.value) : null,
    says: [
        line('asked', toldBy(one.asked_for)),
        line('problems', one.problems.length > 0 ? names(one.problems.map(({ text }) => text).filter(Boolean)) ?? toldBy(one.problems) : null),
        line('notAdded', one.prices?.not_added > 0 ? word('notAddedSays', { n: count(one.prices.not_added) }) : null),
        line('assumed', one.prices?.assumed > 0 ? word('assumedSays', { n: count(one.prices.assumed) }) : null),
        ...(channelsOfAll.value.length > 0 ? [] : channelsOf(one)),
    ].filter(Boolean),
})));
/** What is not known of several offers is said once, with the offers it is said of; of all of them it names none. What only one lacks stands under that one. */
const open = computed(() => {
    const told = new Map();
    for (const row of rows.value) for (const said of row.one.open) told.set(said.text, { said, of: [...(told.get(said.text)?.of ?? []), row.name] });

    return [...told.values()].filter(({ of }) => of.length > 1);
});
const openForAll = computed(() => open.value.filter(({ of }) => of.length === rows.value.length).map(({ said }) => said));
const openForSome = computed(() => open.value.filter(({ of }) => of.length < rows.value.length).map(({ said, of }) => ({ said: sentencesOf(said, locale.value)[0], of: names(of) })));
const ownOpen = (one) => one.open.filter((its) => !open.value.some(({ said }) => said.text === its.text));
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
    <dl v-if="channelsOfAll.length > 0" class="says says--channels"><div v-for="its in channelsOfAll" :key="its.key"><dt>{{ its.label }}</dt><dd>{{ its.value }}</dd></div></dl>
    <div class="offers">
      <article v-for="(row, at) in rows" :key="row.key" class="offer">
        <header>
          <h3><bdi>{{ row.name }}</bdi></h3>
          <p v-if="row.price" class="offer__price"><span :class="{ 'sr-only': at > 0 }">{{ word('ours') }}</span><b><FigureText v-bind="row.price" /></b></p>
          <span class="offer__acts">
            <UiButton size="sm" variant="ghost" :aria-expanded="stocks.includes(row.key)" :aria-label="`${word('stock')}: ${row.name}`" @click="turnStock(row.key)">{{ word('stock') }}</UiButton>
            <UiButton v-if="mayTry" size="sm" :aria-label="`${word('try')}: ${row.name}`" @click="tryIt(row.one)">{{ word('try') }}</UiButton>
          </span>
        </header>
        <div v-if="row.band" class="prices">
          <span v-if="row.drawn" class="prices__line" aria-hidden="true">
            <Stretch look="rest" class="prices__rest" />
            <Stretch look="full" hue="sky" class="prices__band" :style="{ insetInlineStart: row.drawn.from, inlineSize: row.drawn.wide }" />
            <i class="prices__middle" :style="{ insetInlineStart: row.drawn.middle }" /><i v-if="row.drawn.ours" class="prices__ours" :style="{ insetInlineStart: row.drawn.ours }" />
          </span>
          <p class="prices__key prices__key--theirs"><b>{{ word('prices') }}</b> {{ isolateFigures(row.band) }}</p>
          <p v-if="row.stands || row.there" class="prices__key prices__key--ours"><b>{{ row.stands ? labelOf(row.stands, locale) : word('ours') }}</b> {{ isolateFigures(row.there ?? '') }}</p>
        </div>
        <dl v-if="row.says.length > 0" class="says"><div v-for="its in row.says" :key="its.key"><dt>{{ its.label }}</dt><dd>{{ isolateFigures(its.value) }}</dd></div></dl>
        <SaidLines :said="ownOpen(row.one)" />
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
    <div v-if="open.length > 0" class="room">
      <h3>{{ word(openForAll.length > 0 && openForSome.length === 0 ? 'openForAll' : 'open') }}</h3>
      <SaidLines :said="openForAll" />
      <p v-for="its in openForSome" :key="its.said">{{ isolateFigures(its.said) }} <span class="room__of">{{ isolateFigures(its.of) }}</span></p>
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
.offers { display: grid; grid-template-columns: minmax(0, 1fr); }
.offer { container-type: inline-size; display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); padding-block: var(--space-3); }
.offer:first-child { padding-block-start: 0; }
.offer header { display: grid; grid-template-columns: minmax(0, 1fr) 7rem auto; align-items: center; gap: var(--space-2) var(--space-5); }
.offer h3, .room h3 { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.offer p { margin: 0; line-height: var(--leading-body); }
.offer .offer__price { display: grid; justify-items: end; line-height: var(--leading-head); }
.offer__price span { font-size: var(--type-1); color: var(--text-3); }
.offer__price b { font-size: var(--type-3); font-weight: var(--weight-figure); }
.offer__acts { display: flex; flex-wrap: wrap; gap: var(--space-1); }
.prices { display: grid; gap: var(--space-1); }
.prices__line { position: relative; display: block; block-size: 34px; margin-block: var(--space-1) var(--space-2); }
.prices__line > * { position: absolute; inset-block: 5px; }
.prices__line .prices__rest { inset-inline-start: 0; block-size: 24px; }
.prices__line .prices__band { block-size: 24px; }
.prices__middle { inline-size: 2px; margin-inline-start: -1px; background: var(--tile); }
.prices__line .prices__ours { inset-block: 0; inline-size: 12px; translate: -50%; background: var(--violet-hue); border: 3px solid var(--tile); border-radius: var(--corner-pill); }
.prices__line .prices__ours:dir(rtl) { translate: 50%; }
.prices .prices__key { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-2); font-size: var(--type-1); color: var(--text-2); }
.prices__key b { font-weight: 500; color: var(--text); }
.prices__key::before { content: ''; flex: none; align-self: center; inline-size: 14px; block-size: 8px; background: var(--sky-hue); border-radius: var(--corner-pill); }
.prices__key--ours::before { inline-size: 8px; block-size: 14px; margin-inline: var(--space-1); background: var(--violet-hue); }
.says { display: grid; gap: var(--space-1); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.says > div { display: flex; flex-wrap: wrap; gap: 0 var(--space-2); }
.says dt { color: var(--text-3); }
.says dd { margin: 0; min-width: 0; color: var(--text); overflow-wrap: anywhere; }
.says--channels { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-6); margin-block-end: var(--space-4); }
.tried { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); padding: var(--space-3); background: var(--up); border-radius: var(--corner-inner); }
.tried h4 { margin: 0; font-size: var(--type-1); font-weight: 500; }
.tried p, .room p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.tried__price { font-weight: 500; }
.room { display: grid; gap: var(--space-1); padding-block-start: var(--space-4); }
.room .room__of { color: var(--text-2); }
@container (max-width: 560px) {
    .offer header { grid-template-columns: minmax(0, 1fr) auto; }
    .offer__acts { grid-column: 1 / -1; margin-inline-start: calc(-1 * var(--space-3)); }
}
</style>
