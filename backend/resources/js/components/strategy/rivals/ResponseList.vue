<script setup>
/* What somebody chose to do about something a competitor did, and how far it is. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import FilterBar from '../../legal/FilterBar.vue';
import NothingYet from '../../legal/NothingYet.vue';
import RowList from '../../legal/RowList.vue';
import TablePager from '../../TablePager.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { labelOf, RESPONSE_TONES } from '../../../lib/strategy/rivals.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useRivalForms } from '../../../composables/useRivalForms.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

const { t, locale } = useI18n();
const { choices } = useRivalForms();
const word = (key, values) => t(`strategy.rivals.answers.${key}`, values);
const { resource, rows: found, meta, filters, set, clear, isNarrowed } = useStrategyList((ask, params) => ask('/rival-responses', params), ['state'], { under: 'answers' });
const day = (value) => formatDate(value, locale.value);
const rows = computed(() => found.value.map((one) => ({
    key: one.id, name: labelOf(one.chosen, locale.value), to: `/strategy/changes?view=answers&response=${one.id}`, state: labelOf(one.state, locale.value), tone: RESPONSE_TONES[one.state.value],
    about: [sentenceOf(one.about, locale.value), one.chosen_by ? word('chosenBy', { name: asWritten(one.chosen_by), day: day(one.chosen_at) }) : null, ['chosen', 'carried_out'].includes(one.state.value) ? word('looksOn', { day: day(one.review_on) }) : null],
    quote: one.because,
})));
</script>

<template>
  <CenterRegion :title="word('listTitle')" :subtitle="word('listNote')" :resource="resource" :withheld="(answer) => answer.meta.withheld">
    <FilterBar class="narrow"><UiField :label="word('state')" for-id="answers-state"><UiSelect id="answers-state" :options="choices('response_states', ['chosen', 'carried_out', 'looked_at', 'dropped'])" :model-value="filters.state" @update:model-value="set({ state: $event })" /></UiField></FilterBar>
    <RowList v-if="rows.length > 0" :rows="rows" />
    <NothingYet v-else :text="isNarrowed ? t('strategy.parts.region.narrowed') : word('none')"><UiButton v-if="isNarrowed" size="sm" @click="clear()">{{ t('strategy.rivals.showAll') }}</UiButton></NothingYet>
    <TablePager v-if="meta && meta.last_page > 1" :meta="meta" @page="set({ page: $event })" @per-page="set({ per_page: $event })" />
  </CenterRegion>
</template>

<style scoped>
.narrow { margin-block-end: var(--space-3); }
</style>
