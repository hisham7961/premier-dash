<script setup>
/* What was seen of them beside items and prices, each with its day and what it rests on. What they or others say of themselves stays a claim, and a rating never stands without how many gave one. */
import { computed, ref } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import EvidenceDialog from '../EvidenceDialog.vue';
import FilterBar from '../../legal/FilterBar.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import NothingYet from '../../legal/NothingYet.vue';
import RowList from '../../legal/RowList.vue';
import StatusChip from '../../StatusChip.vue';
import TablePager from '../../TablePager.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { countryName } from '../../../lib/countries.js';
import { DIMENSIONS, labelOf } from '../../../lib/strategy/rivals.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { sentenceOf, sentencesOf } from '../../../lib/strategy/words.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useRivalForms } from '../../../composables/useRivalForms.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

const props = defineProps({
    rival: { type: Object, required: true },
    /** One side of them only, where the page is about that side. */
    only: { type: String, default: null },
});
const emit = defineEmits(['changed']);
const { t, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const { choices, fields, sightingBody } = useRivalForms();
const word = (key, values) => t(`strategy.rivals.seen.${key}`, values);
const names = props.only ? [] : ['dimension', 'gone'];
const list = useStrategyList((ask, params) => ask(`/rivals/${props.rival.id}/sightings`, { ...params, ...(props.only ? { dimension: props.only } : {}) }), names, { also: () => props.rival.id, under: props.only ? 'seen' : '' });
const { resource, meta, filters, set, clear, isNarrowed } = list;
const dialog = useDialog(() => { resource.load(); emit('changed'); });
const evidence = ref(null);

const day = (value) => formatDate(value, locale.value);
const count = (value) => formatNumber(value, { locale: locale.value });
const saysOf = (one) => sentenceOf(one.value_label, locale.value) ?? (one.kind === 'rating' && one.number ? word(one.unit ? 'ratingOf' : 'rating', { n: figureOf(one.number), of: one.unit }) : asWritten(one.value));
const figureOf = (value) => formatNumber(value, { locale: locale.value, decimals: String(value).split('.')[1]?.length ?? 0 });
const rows = computed(() => list.rows.value.map((one) => ({
    key: one.id, one,
    name: saysOf(one),
    about: [
        [labelOf({ label: one.kind_label }, locale.value), one.topic ? labelOf(one.topic, locale.value) : null, one.item ? asWritten(one.item.name) : null, one.place ? countryName(one.place, locale.value) : null].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', '),
        one.kind === 'rating' ? (one.sample === null ? word('noSample') : word('sample', { n: count(one.sample) })) : null,
        one.is_a_claim ? { text: sentenceOf(one.claim_note, locale.value) } : null,
        [one.published_on ? word('published', { day: day(one.published_on) }) : null, one.happened_on ? word('happened', { day: day(one.happened_on) }) : null, one.valid_until ? word('until', { day: day(one.valid_until) }) : null,
            one.seen_on === one.last_seen_on ? word('on', { day: day(one.seen_on) }) : word('between', { from: day(one.seen_on), to: day(one.last_seen_on) }), one.gone_since ? word('goneSince', { day: day(one.gone_since) }) : null].filter(Boolean).join(' '),
        ...sentencesOf(one.doubts, locale.value).map((text) => ({ text, tone: 'danger' })),
    ],
})));
const mayAdd = computed(() => auth.can('strategy.evaluate_sources') && ['suggested', 'confirmed'].includes(props.rival.state.value));
const add = () => dialog.ask(() => ({ title: word('add'), body: word('addNote'), size: 'lg', action: word('add'), fields: fields.sighting.value, send: (body) => center.post(`/rivals/${props.rival.id}/sightings`, sightingBody(body)) }));
</script>

<template>
  <CenterRegion :title="word(only ? 'onlyTitle' : 'title')" :subtitle="word(only ? 'onlyNote' : 'note')" :resource="resource">
    <template v-if="mayAdd" #actions><UiButton size="sm" @click="add">{{ word('add') }}</UiButton></template>
    <FilterBar class="narrow" v-if="!only">
      <UiField :label="word('side')" for-id="seen-side"><UiSelect id="seen-side" :options="choices('dimensions', DIMENSIONS.filter((one) => one !== 'price'))" :model-value="filters.dimension" @update:model-value="set({ dimension: $event })" /></UiField>
      <UiField :label="word('gone')" for-id="seen-gone"><UiSelect id="seen-gone" :options="[{ value: '', label: word('nowOnly') }, { value: '1', label: word('goneToo') }]" :model-value="filters.gone" @update:model-value="set({ gone: $event })" /></UiField>
    </FilterBar>
    <RowList v-if="rows.length > 0" :rows="rows">
      <template #within="{ row }"><div v-if="row.one.is_a_claim || row.one.is_by_hand" class="chips"><StatusChip v-if="row.one.is_a_claim" tone="warning" :label="t('strategy.rivals.words.sightings.claim')" /><StatusChip v-if="row.one.is_by_hand" :label="word('byHand')" /></div></template>
      <template #acts="{ row }"><UiButton size="sm" variant="ghost" :aria-label="t('strategy.parts.evidence.openOf', { what: row.name })" @click="evidence = row">{{ t('strategy.parts.evidence.open') }}</UiButton></template>
    </RowList>
    <NothingYet v-else :text="isNarrowed ? t('strategy.parts.region.narrowed') : word(only ? 'onlyNone' : 'none')"><UiButton v-if="isNarrowed" size="sm" @click="clear()">{{ t('strategy.rivals.showAll') }}</UiButton></NothingYet>
    <TablePager v-if="meta && meta.last_page > 1" :meta="meta" @page="set({ page: $event })" @per-page="set({ per_page: $event })" />
    <LegalDialog :dialog="dialog" />
    <EvidenceDialog :path="evidence ? `/rivals/${rival.id}/evidence?of=sighting&id=${evidence.one.id}` : null" :what="evidence?.name ?? null" @close="evidence = null" />
  </CenterRegion>
</template>

<style scoped>
.narrow { margin-block-end: 12px; }
.chips { display: flex; flex-wrap: wrap; gap: 6px; margin-block-start: 6px; }
</style>
