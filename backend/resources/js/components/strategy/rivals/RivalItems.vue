<script setup>
/*
 * What they offer and what it costs, or only what is on offer at the moment. The prices stand on one scale down the list, as far as
 * they are in one money; an offer price never stands in the column of list prices.
 */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import DataTable from '../../DataTable.vue';
import FilterBar from '../../legal/FilterBar.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import NothingHere from '../NothingHere.vue';
import PriceTrack from './PriceTrack.vue';
import RivalPrice from './RivalPrice.vue';
import SearchField from '../../legal/SearchField.vue';
import TablePager from '../../TablePager.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { formatDate } from '../../../lib/format.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { labelOf, oneCurrency } from '../../../lib/strategy/rivals.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useRivalForms } from '../../../composables/useRivalForms.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

const props = defineProps({
    rival: { type: Object, required: true },
    /** items | offers */
    shows: { type: String, required: true },
});
const emit = defineEmits(['changed']);
const { t, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const { choices, fields, itemBody } = useRivalForms();
const word = (key, values) => t(`strategy.rivals.items.${key}`, values);

const list = useStrategyList((ask, params) => ask(`/rivals/${props.rival.id}/items`, { ...params, ...(props.shows === 'offers' ? { offers: 1 } : {}) }), ['kind', 'words', 'gone', 'beside_ours'], { also: () => [props.rival.id, props.shows], opens: () => (props.shows === 'offers' ? null : { gone: 1 }) });
const { resource, meta, filters, set } = list;
const dialog = useDialog(() => { list.resource.load(); emit('changed'); });

/** One scale for all the prices on the page, and none where they are in more than one money or all the same. */
const amounts = (prices) => ['list', 'offer', 'from', 'to'].map((key) => prices[key]?.amount).filter(Boolean);
const scale = computed(() => {
    const all = list.rows.value.flatMap(({ prices }) => amounts(prices));
    const [low, high] = [Math.min(...all.map(({ amount }) => Number(amount))), Math.max(...all.map(({ amount }) => Number(amount)))];

    return oneCurrency(all) && high > low ? { low, high } : null;
});
const plainOf = (prices) => Object.fromEntries(['list', 'offer', 'from', 'to'].map((key) => [key, prices[key]?.amount.amount ?? null]));
const day = (value) => (value ? formatDate(value, locale.value) : null);
const columns = computed(() => ({
    items: [['name', { primary: true }], ...(scale.value ? [['scale', { sentence: true }]] : []), ['list', { figure: true }], ['offer'], ['range'], ['last']],
    offers: [['name', { primary: true }], ...(scale.value ? [['scale', { sentence: true }]] : []), ['list'], ['offer', { figure: true }], ['until']],
}[props.shows].filter(([key]) => key !== 'range' || list.rows.value.some(({ prices }) => prices.from || prices.to)).map(([key, more]) => ({ key, label: word(`columns.${key}`), ...more }))));
const rows = computed(() => list.rows.value.map((one) => ({
    ...one, one, name: inLocale(one, 'name', locale.value), about: [labelOf({ label: one.kind_label }, locale.value), sentenceOf(one.size?.said, locale.value), one.period ? labelOf(one.period, locale.value) : null, one.category ? asWritten(one.category) : null].filter(Boolean).join('. '),
    beside: one.is_beside_ours ? word('besideOurs') : null, last: one.gone_since ? word('goneSince', { day: day(one.gone_since) }) : day(one.last_seen_on),
    until: one.prices.offer?.valid_until ? day(one.prices.offer.valid_until) : word('noEnd'),
})));
const some = (family) => [{ value: '', label: t('strategy.rivals.all') }, { value: '1', label: word(`${family}.yes`) }, { value: '0', label: word(`${family}.no`) }];
const mayAdd = computed(() => auth.can('strategy.evaluate_sources') && ['suggested', 'confirmed'].includes(props.rival.state.value));
const add = () => dialog.ask(() => ({ title: word('add'), body: word('addNote'), size: 'lg', action: word('add'), fields: fields.item.value, send: (body) => center.post(`/rivals/${props.rival.id}/items`, itemBody(body)) }));
</script>

<template>
  <CenterRegion :title="word(`titles.${shows}`)" :subtitle="[word(`notes.${shows}`), shows === 'items' ? word('notes.prices') : null].filter(Boolean).join(' ')" :resource="resource" :rows="6">
    <template v-if="mayAdd" #actions><UiButton size="sm" @click="add">{{ word('add') }}</UiButton></template>
    <FilterBar class="narrow" :hidden="[filters.gone, filters.beside_ours].filter(Boolean).length">
      <SearchField id="items-search" :label="word('search')" :model-value="filters.words" @update:model-value="set({ words: $event })" />
      <UiField :label="word('kind')" for-id="items-kind"><UiSelect id="items-kind" :options="choices('item_kinds', ['product', 'service', 'plan', 'app'])" :model-value="filters.kind" @update:model-value="set({ kind: $event })" /></UiField>
      <template #more>
        <UiField :label="word('columns.beside')" for-id="items-beside"><UiSelect id="items-beside" :options="some('beside')" :model-value="filters.beside_ours" @update:model-value="set({ beside_ours: $event })" /></UiField>
        <UiField :label="word('goneToo')" for-id="items-gone"><UiSelect id="items-gone" :options="[{ value: '', label: word('gone.no') }, { value: '1', label: word('gone.yes') }]" :model-value="filters.gone" @update:model-value="set({ gone: $event })" /></UiField>
      </template>
    </FilterBar>
    <DataTable v-if="rows.length > 0" :columns="columns" :rows="rows" :row-to="(row) => `/strategy/competitors/${rival.id}?tab=${shows}&item=${row.id}`">
      <template #cell-name="{ row }"><bdi class="name">{{ row.name }}</bdi><span class="about">{{ row.about }}</span><span v-if="row.beside" class="about about--ours"><i aria-hidden="true" />{{ row.beside }}</span></template>
      <template #cell-scale="{ row }"><PriceTrack v-if="amounts(row.prices).length > 0" :prices="plainOf(row.prices)" :low="scale.low" :high="scale.high" /></template>
      <template #cell-list="{ row }"><RivalPrice :price="row.prices.list" plain /></template>
      <template #cell-offer="{ row }"><RivalPrice :price="row.prices.offer" plain /></template>
      <template #cell-range="{ row }">
        <template v-if="row.prices.from || row.prices.to"><RivalPrice v-if="row.prices.from" :price="row.prices.from" plain /><RivalPrice v-if="row.prices.to" :price="row.prices.to" plain /></template>
        <span v-else class="about">{{ word('noRange') }}</span>
      </template>
    </DataTable>
    <NothingHere v-else :list="list" :none="word(`none.${shows}`)" :opens-with="t('strategy.rivals.stillThere')" />
    <TablePager v-if="meta && meta.last_page > 1" :meta="meta" @page="set({ page: $event })" @per-page="set({ per_page: $event })" />
    <LegalDialog :dialog="dialog" />
  </CenterRegion>
</template>

<style scoped>
.narrow { margin-block-end: var(--space-3); }
.name { font-weight: 500; overflow-wrap: anywhere; }
.about--ours { display: flex !important; align-items: center; gap: var(--space-2); color: var(--text-2) !important; }
.about--ours i { inline-size: 9px; block-size: 9px; border-radius: 50%; background: var(--teal-hue); }
.about { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
