<script setup>
/*
 * Papers on going into a market, with what each needs at its lowest point and brings back. None of them approves anything.
 * The cash of each is drawn from nought: hatched to the lowest it falls to, with a mark at what is left in the end, on one scale for each currency.
 * A state all of them share is said once under the table, and what stands in the way of one is said under its name.
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import FigureValue from '../../FigureValue.vue';
import OpenableName from '../../OpenableName.vue';
import Stretch from '../../marks/Stretch.vue';
import StatusChip from '../../StatusChip.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatFacts, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { known } from '../../charts/scale.js';
import { labelOf, STATE_TONES } from '../../../lib/strategy/markets.js';
import { sentencesOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useTellApart } from '../../../composables/useTellApart.js';
import NoteLine from '../../ui/NoteLine.vue';

const props = defineProps({
    entries: { type: Array, required: true },
    /** They stand on the page of their market, which names it. */
    within: { type: Boolean, default: false },
});
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.markets.entries.${key}`, values);
const columns = computed(() => [
    { key: 'name', label: word('name'), primary: true, prose: true }, { key: 'state', label: word('state') },
    { key: 'drawn', label: word('cash') }, { key: 'lowest', label: word('lowest'), numeric: true }, { key: 'net', label: word('net'), numeric: true }, { key: 'back', label: word('back'), numeric: true }, { key: 'open', label: word('open') },
]);
const about = (one) => formatFacts([props.within ? null : asWritten(inLocale(one.market, 'name', locale.value)), word('version', { n: formatNumber(one.version, { locale: locale.value }), day: formatDate(one.changed_at, locale.value) })], locale.value);
const held = (one) => sentencesOf(one.in_the_way.map(({ said }) => said), locale.value).slice(0, 2);
const open = (one) => (one.asks_open > 0 ? isolateFigures(tn('strategy.markets.entries.openAsks', one.asks_open)) : word('allSettled'));
const grid = useTellApart(columns, () => props.entries, { keep: ['name', 'drawn', 'lowest', 'net', 'back'], of: (one, key) => (key === 'state' ? labelOf(one.state, locale.value) : key === 'open' ? open(one) : null) });
const cashOf = (one) => [one.told.lowest_cash, one.told.net_cash].map((metric) => known(metric?.value));
/** How far the papers of a currency reach below and above nought: those in another one have a scale of their own. */
const reach = (currency) => {
    const all = props.entries.filter((one) => one.currency === currency).flatMap(cashOf).filter((value) => value !== null);

    return { low: Math.min(0, ...all), high: Math.max(0, ...all) };
};
const drawn = (one) => {
    const [lowest, net] = cashOf(one);
    const { low, high } = reach(one.currency);
    if (lowest === null || net === null || high === low) return null;
    const at = (value) => ((value - low) / (high - low)) * 100;

    return { nought: `${at(0)}%`, from: `${at(Math.min(0, lowest))}%`, wide: `${Math.max(1, at(0) - at(Math.min(0, lowest)))}%`, net: `${at(net)}%`, isUp: net > 0 };
};
const link = (one) => `/strategy/expansion/${one.id}`;
</script>

<template>
  <DataTable :columns="grid.columns" :rows="entries" :row-to="link">
    <template #cell-name="{ row }">
      <span class="entry">
        <OpenableName :to="link(row)"><bdi>{{ row.name }}</bdi></OpenableName><small>{{ isolateFigures(about(row)) }}</small>
        <template v-if="row.in_the_way.length > 0"><small class="entry__held">{{ word('heldNow') }}</small><small v-for="said in held(row)" :key="said">{{ isolateFigures(said) }}</small></template>
      </span>
    </template>
    <template #cell-state="{ row }"><StatusChip :class="{ 'sr-only': grid.isQuiet(row, 'state') }" :tone="STATE_TONES[row.state.value]" :label="labelOf(row.state, locale)" /></template>
    <template #cell-drawn="{ row }">
      <span v-if="drawn(row)" class="cash" aria-hidden="true"><Stretch class="cash__need" look="open" hue="coral" :round="7" :style="{ insetInlineStart: drawn(row).from, inlineSize: drawn(row).wide }" /><i class="cash__nought" :style="{ insetInlineStart: drawn(row).nought }" /><i class="cash__net" :class="{ 'is-up': drawn(row).isUp }" :style="{ insetInlineStart: drawn(row).net }" /></span>
      <span class="sr-only">{{ drawn(row) ? word('isDrawn') : t('metric.unavailable') }}</span>
    </template>
    <template #cell-lowest="{ row }"><FigureValue :metric="row.told.lowest_cash" /></template>
    <template #cell-net="{ row }"><FigureValue :metric="row.told.net_cash" /></template>
    <template #cell-back="{ row }"><FigureValue :metric="row.told.payback_months" kind="decimal" /></template>
    <template #cell-open="{ row }"><span :class="{ 'sr-only': grid.isQuiet(row, 'open') }">{{ open(row) }}</span></template>
  </DataTable>
  <NoteLine v-if="grid.notes.length > 0" :notes="grid.notes" />
</template>

<style scoped>
.entry { display: grid; justify-items: start; gap: var(--space-1); min-width: 0; font-weight: 500; overflow-wrap: anywhere; }
.entry small { font-size: var(--type-1); font-weight: 400; line-height: var(--leading-body); color: var(--text-3); }
.entry .entry__held { color: var(--watch); }
.cash { position: relative; display: block; inline-size: 100%; min-inline-size: 12rem; block-size: 26px; }
.cash > * { position: absolute; }
.cash .cash__need { inset-block-start: 6px; block-size: 14px; }
.cash__nought { inset-block: 0; inline-size: 2px; background: var(--text-3); }
.cash__net { inset-block-start: 4px; inline-size: 18px; block-size: 18px; border-radius: var(--corner-pill); background: var(--coral-ink); }
[dir="rtl"] .cash__net { transform: translateX(50%); }
.cash__net.is-up { background: var(--violet-hue); }
</style>
