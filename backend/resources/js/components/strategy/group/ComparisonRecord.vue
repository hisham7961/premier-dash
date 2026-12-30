<script setup>
/*
 * A comparison of options: the proposal as it was made leads, with what is no longer so since, and under it the order as it comes out now. Before
 * anybody proposed it the order of now is all there is, and leads.
 */
import { computed } from 'vue';
import Gripping from '../../layout/Gripping.vue';
import LaidOptions from './LaidOptions.vue';
import LaidOrder from './LaidOrder.vue';
import ListNotes from '../../legal/ListNotes.vue';
import Tile from '../../layout/Tile.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { callsBy, optionAt } from '../../../lib/strategy/group.js';
import { decimalsOf } from '../../../lib/money.js';
import { formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { pointsOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ record: { type: Object, required: true }, scope: { type: Object, required: true }, forms: { type: Object, default: null } });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.group.proposal.${key}`, values);
const called = computed(() => callsBy(props.scope, locale.value));
const proposal = computed(() => props.record.proposal);
/** A proposal keeps its sums in the one currency it was laid in. */
const sumOf = (value) => (value === null || value === undefined ? null : { state: 'ok', value, currency: proposal.value.currency, decimals: decimalsOf(value) });
const rows = computed(() => (proposal.value?.order ?? []).map((one) => ({
    id: one.option_id, place: one.place, title: one.title, to: optionAt({ id: one.option_id, company_id: one.company_id }), about: [called.value(one.company_id)],
    need: sumOf(one.need), points: pointsOf(one.score, locale.value), state: one.state, why: [],
})));
// One that was asked for since stands only in the order of now.
const titles = computed(() => Object.fromEntries([...props.record.worked.rows.map(({ option }) => [option.id, option.title]), ...(proposal.value?.order ?? []).map((one) => [one.option_id, one.title])]));
const since = computed(() => (proposal.value?.since ?? []).map((one) => word(`since.${one.what}`, { option: asWritten(titles.value[one.option_id] ?? '') })));
</script>

<template>
  <template v-if="proposal">
    <Gripping form="step" :wide="8" :rows="[320, 170]">
      <template #lead="{ grips }"><Tile rank="lead" :title="word('title')" :period="isolateFigures(word('by', { by: asWritten(proposal.by), when: formatDateTime(proposal.at, locale) }))" :wide="12" :grips="grips"><LaidOrder :rows="rows" :available="sumOf(proposal.available)" /></Tile></template>
      <template #beside="{ grips }"><slot name="beside" :grips="grips" /></template>
      <Tile v-if="since.length > 0" hue="amber" :title="word('sinceTitle')" :wide="12"><ul class="since"><li v-for="line in since" :key="line">{{ isolateFigures(line) }}</li></ul></Tile>
    </Gripping>
    <ListNotes :notes="[word('stays'), word('amongThem')]" />
    <LaidOptions :worked="record.worked" :scope="scope" :forms="forms" :title="word('now')" :note="word('nowNote')" :leads="false" />
  </template>
  <LaidOptions v-else :worked="record.worked" :scope="scope" :forms="forms" :title="word('order')"><template #beside="{ grips }"><slot name="beside" :grips="grips" /></template></LaidOptions>
</template>

<style scoped>
.since { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; font-size: var(--type-2); line-height: var(--leading-body); }
</style>
