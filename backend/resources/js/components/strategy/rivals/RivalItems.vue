<script setup>
/*
 * What they offer, as a range, as prices or as what is on offer at the moment. One list with three sets
 * of columns: an offer price never stands in the column of list prices.
 */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import DataTable from '../../DataTable.vue';
import FilterBar from '../../legal/FilterBar.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import NothingYet from '../../legal/NothingYet.vue';
import RivalPrice from './RivalPrice.vue';
import SearchField from '../../legal/SearchField.vue';
import TablePager from '../../TablePager.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { formatDate } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { labelOf } from '../../../lib/strategy/rivals.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useRivalForms } from '../../../composables/useRivalForms.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

const props = defineProps({
    rival: { type: Object, required: true },
    /** items | prices | offers */
    shows: { type: String, required: true },
});
const emit = defineEmits(['changed']);
const { t, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const { choices, fields, itemBody } = useRivalForms();
const word = (key, values) => t(`strategy.rivals.items.${key}`, values);

const list = useStrategyList((ask, params) => ask(`/rivals/${props.rival.id}/items`, { ...params, ...(props.shows === 'offers' ? { offers: 1 } : {}) }), ['kind', 'words', 'gone', 'beside_ours'], { also: () => [props.rival.id, props.shows] });
const { resource, meta, filters, set, clear, isNarrowed } = list;
const dialog = useDialog(() => { list.resource.load(); emit('changed'); });

const day = (value) => (value ? formatDate(value, locale.value) : null);
const columns = computed(() => ({
    items: [['name', true], ['category'], ['beside'], ['first'], ['last']],
    prices: [['name', true], ['list'], ['offer'], ['range'], ['last']],
    offers: [['name', true], ['list'], ['offer'], ['until'], ['beside']],
}[props.shows].map(([key, primary]) => ({ key, label: word(`columns.${key}`), primary }))));
const rows = computed(() => list.rows.value.map((one) => ({
    ...one, one, name: inLocale(one, 'name', locale.value), about: [labelOf({ label: one.kind_label }, locale.value), sentenceOf(one.size?.said, locale.value), one.period ? labelOf(one.period, locale.value) : null].filter(Boolean).join('. '),
    beside: one.is_beside_ours ? word('besideOurs') : word('besideNone'), first: day(one.first_seen_on), last: one.gone_since ? word('goneSince', { day: day(one.gone_since) }) : day(one.last_seen_on),
    until: one.prices.offer?.valid_until ? day(one.prices.offer.valid_until) : word('noEnd'),
})));
const some = (family) => [{ value: '', label: t('strategy.rivals.all') }, { value: '1', label: word(`${family}.yes`) }, { value: '0', label: word(`${family}.no`) }];
const mayAdd = computed(() => auth.can('strategy.evaluate_sources') && ['suggested', 'confirmed'].includes(props.rival.state.value));
const add = () => dialog.ask(() => ({ title: word('add'), body: word('addNote'), size: 'lg', action: word('add'), fields: fields.item.value, send: (body) => center.post(`/rivals/${props.rival.id}/items`, itemBody(body)) }));
</script>

<template>
  <CenterRegion :title="word(`titles.${shows}`)" :subtitle="word(`notes.${shows}`)" :resource="resource" :rows="6">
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
      <template #cell-name="{ row }"><bdi class="name">{{ row.name }}</bdi><span class="about">{{ row.about }}</span></template>
      <template #cell-list="{ row }"><RivalPrice :price="row.prices.list" plain /></template>
      <template #cell-offer="{ row }"><RivalPrice :price="row.prices.offer" plain /></template>
      <template #cell-range="{ row }">
        <template v-if="row.prices.from || row.prices.to"><RivalPrice v-if="row.prices.from" :price="row.prices.from" plain /><RivalPrice v-if="row.prices.to" :price="row.prices.to" plain /></template>
        <span v-else class="about">{{ word('noRange') }}</span>
      </template>
    </DataTable>
    <NothingYet v-else :text="isNarrowed ? t('strategy.parts.region.narrowed') : word(`none.${shows}`)"><UiButton v-if="isNarrowed" size="sm" @click="clear()">{{ t('strategy.rivals.showAll') }}</UiButton></NothingYet>
    <TablePager v-if="meta && meta.last_page > 1" :meta="meta" @page="set({ page: $event })" @per-page="set({ per_page: $event })" />
    <LegalDialog :dialog="dialog" />
  </CenterRegion>
</template>

<style scoped>
.narrow { margin-block-end: 12px; }
.name { font-weight: 600; overflow-wrap: anywhere; }
.about { display: block; font-size: 13px; line-height: 1.6; color: var(--text-muted); }
</style>
