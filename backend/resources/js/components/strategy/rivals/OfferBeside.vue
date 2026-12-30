<script setup>
/* One offer of ours in full: what each side names of it, line by line, and the prices of theirs over time on the basis all of them share. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import CompareTable from '../CompareTable.vue';
import DataTable from '../../DataTable.vue';
import NothingYet from '../../legal/NothingYet.vue';
import PriceLines from './PriceLines.vue';
import RivalPrice from './RivalPrice.vue';
import { countryName } from '../../../lib/countries.js';
import { formatDate } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { labelOf, moneyOf, oneCurrency } from '../../../lib/strategy/rivals.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const props = defineProps({
    row: { type: Object, required: true },
    rivals: { type: Array, required: true },
    kind: { type: String, required: true },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.rivals.compare.${key}`, values);
const series = useStrategyResource((ask) => ask('/rival-comparisons/series', { offers: [props.row.offer.key], rivals: props.rivals.map(({ id }) => id), price: props.kind, months: 24 }), { also: () => [props.row.offer.key, props.kind, props.rivals.map(({ id }) => id)] });

const beside = computed(() => props.row.cells.filter(({ item }) => item).map((cell) => ({ cell, rival: props.rivals.find(({ id }) => id === cell.party_id) })));
const things = computed(() => [{ key: 'ours', name: word('ours'), note: inLocale(props.row.offer, 'name', locale.value) }, ...beside.value.map(({ cell, rival }) => ({ key: String(cell.party_id), name: inLocale(rival, 'name', locale.value), to: `/strategy/competitors/${cell.party_id}?tab=items&item=${cell.item.id}`, note: inLocale(cell.item, 'name', locale.value) }))]);
const said = (text) => (text ? { text } : null);
const plain = (words) => words.trim().toLowerCase();
/** That one side does not name a thing is no word that it lacks it. */
const names = (key) => {
    const each = [['ours', props.row.offer], ...beside.value.map(({ cell }) => [String(cell.party_id), cell.item])];
    const all = [...new Map(each.flatMap(([, one]) => one[key] ?? []).map((words) => [plain(words), words])).values()];

    return all.map((words) => ({ key: `${key}-${words}`, label: words, facts: Object.fromEntries(each.map(([whose, one]) => [whose, { said: word((one[key] ?? []).some((own) => plain(own) === plain(words)) ? 'names' : 'namesNot') }])) }));
};
const lines = computed(() => {
    const line = (key, ours, theirs) => ({ key, label: word(`lines.${key}`), facts: { ours: said(ours), ...Object.fromEntries(beside.value.map(({ cell }) => [String(cell.party_id), said(theirs(cell.item))])) } });
    const { offer } = props.row;

    return [
        line('brand', offer.brand, ({ brand }) => brand),
        line('size', sentenceOf(offer.size?.said, locale.value), ({ size }) => sentenceOf(size?.said, locale.value)),
        ...(offer.period || beside.value.some(({ cell }) => cell.item.period) ? [line('period', offer.period ? t(`strategy.rivals.words.periods.${offer.period}`) : null, ({ period }) => labelOf(period, locale.value))] : []),
        ...names('features'), ...names('limits'),
    ];
});

const answer = computed(() => series.data.value?.data ?? null);
/** Only lines on the basis of ours stand on one axis. */
const drawn = computed(() => {
    const basis = answer.value.lines.find((line) => line.basis)?.basis ?? null;

    return { basis, lines: answer.value.lines.filter((line) => line.basis?.value === basis?.value && basis !== null).map((line) => ({ key: String(line.rival_id), name: nameOf(line.rival_id), points: line.points.filter(({ price }) => price.kind === props.kind && price.doubts.length === 0).map(({ price, on_basis: money }) => ({ day: price.seen_on, money })) })) };
});
const nameOf = (id) => inLocale(props.rivals.find((one) => one.id === id), 'name', locale.value) ?? '';
const currency = computed(() => oneCurrency(drawn.value.lines.flatMap(({ points }) => points.map(({ money }) => money))));
const columns = computed(() => [{ key: 'day', label: word('columns.day'), primary: true }, { key: 'who', label: word('columns.who') }, { key: 'recorded', label: word('columns.recorded') }, { key: 'basis', label: word('columns.basis') }, { key: 'where', label: word('columns.where') }]);
const readings = computed(() => answer.value.lines.flatMap((line) => line.points.filter(({ price }) => price.kind === props.kind).map(({ price, on_basis: money }) => ({
    id: price.id, price, seen: price.seen_on, day: formatDate(price.seen_on, locale.value), who: nameOf(line.rival_id), basis: money ? moneyOf(money, locale.value) : word('noBasis'), of: money ? labelOf(line.basis, locale.value) : null, where: price.place ? countryName(price.place, locale.value) : t('strategy.parts.notKnown'),
}))).sort((one, other) => other.seen.localeCompare(one.seen)));
</script>

<template>
  <CenterRegion :title="word('sideBySide')" :subtitle="word('sideBySideNote')">
    <CompareTable v-if="beside.length > 0" :things="things" :lines="lines" :caption="word('sideBySide')" />
    <NothingYet v-else :text="word('nothingBeside')" />
  </CenterRegion>

  <CenterRegion :title="word('overTime')" :subtitle="word(kind === 'offer' ? 'overTimeOffer' : 'overTimeList')" :resource="series">
    <template v-if="answer">
      <PriceLines
        v-if="currency" :title="labelOf(drawn.basis, locale)" :lines="drawn.lines" :currency="currency" :method="[word('sharedBasis'), t('strategy.rivals.chart.converted')]"
        :says="answer.ours_on_basis ? word('oursNow', { amount: moneyOf(answer.ours_on_basis, locale) }) : null"
      />
      <p v-else-if="readings.length > 0" class="note">{{ word('noSharedBasis') }}</p>
      <DataTable v-if="readings.length > 0" class="readings" :columns="columns" :rows="readings" :most="8"><template #cell-recorded="{ row }"><RivalPrice :price="row.price" plain /></template><template #cell-basis="{ row }">{{ row.basis }}<small v-if="row.of">{{ row.of }}</small></template></DataTable>
      <NothingYet v-else :text="word('noReadings')" />
    </template>
  </CenterRegion>
</template>

<style scoped>
.note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.readings small { display: block; font-size: var(--type-0); color: var(--text-3); }
/* On a phone the line under the day is whose price it is: a long name goes on in a second line and is never cut. */
@media (max-width: 767px) { .readings.readings :deep(.table--folded tbody tr:not(.tr--open) > .td--second) { white-space: normal; overflow-wrap: anywhere; } }
.readings { margin-block-start: var(--space-4); }
</style>
