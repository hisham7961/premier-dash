<script setup>
/* Statements about the company as a list: narrowed in the address, many decided in one press. */
import { computed, useId } from 'vue';
import ConflictPairs from './ConflictPairs.vue';
import DataTable from '../../DataTable.vue';
import DecideChosen from './DecideChosen.vue';
import FilterBar from '../../legal/FilterBar.vue';
import NothingHere from '../NothingHere.vue';
import ResourceState from '../../ResourceState.vue';
import StandingChip from '../StandingChip.vue';
import StatusChip from '../../StatusChip.vue';
import TablePager from '../../TablePager.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { NEVER_OUTSIDE, WRITTEN } from '../../../lib/strategy/know.js';
import { formatDate, formatFacts } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useChosen, useDecisions } from '../../../composables/useDecisions.js';
import { useI18n } from '../../../i18n/index.js';
import { useKnow, useOpened } from '../../../composables/useKnow.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

const emit = defineEmits(['changed']);
const { t, locale } = useI18n();
const know = useKnow();
const ids = useId();
const opened = useOpened('fact');
const list = useStrategyList((ask, params) => ask('/facts', params), ['state', 'section', 'origin'], { opens: { state: 'all' } });
const { busy, refusals, decide } = useDecisions(() => { list.resource.load(); emit('changed'); });

const word = (key) => t(`strategy.know.waiting.${key}`);
const state = computed(() => list.filters.value.state || 'proposed');
const states = computed(() => [{ value: 'proposed', label: know.nameOf('fact_states', 'proposed') }, { value: 'conflicts', label: word('conflicts') },
    ...know.optionsOf('fact_states').filter(({ value }) => value !== 'proposed'), { value: 'all', label: word('all') }]);
const sections = computed(() => [{ value: '', label: word('everySection') }, ...know.optionsOf('sections').filter(({ value }) => WRITTEN.includes(value))]);
const origins = computed(() => [{ value: '', label: word('everyOrigin') }, ...know.optionsOf('origins')]);

const { chosen, isAll, all, tick } = useChosen(() => list.rows.value, (one) => one.state === 'proposed');
const mayDecide = computed(() => know.may.value.profile && list.rows.value.some((one) => one.state === 'proposed'));
const mayBePublic = computed(() => list.rows.value.filter(({ id }) => chosen.value.includes(id)).every(({ section }) => !NEVER_OUTSIDE.includes(section)));

const rows = computed(() => list.rows.value.map((one) => {
    const words = know.wordsOf(one);

    return { ...one, title: words.title, says: words.text ?? t('strategy.parts.notKnown'), notes: formatFacts([...words.notes, sentenceOf(one.found_as, locale.value)], locale.value) };
}));
const columns = computed(() => [
    ...(mayDecide.value ? [{ key: 'chosen', label: word('choose'), pick: true, width: '64px' }] : []),
    { key: 'title', label: word('about') }, { key: 'says', label: word('says'), prose: true, primary: true },
    { key: 'standing', label: word('standing') }, { key: 'said_on', label: word('on'), nowrap: true },
    ...(state.value === 'proposed' ? [] : [{ key: 'state', label: word('state') }]),
]);
const TONES = { proposed: 'warning', confirmed: 'positive' };
</script>

<template>
  <div class="list">
    <FilterBar :hidden="list.filters.value.origin ? 1 : 0">
      <UiField :label="word('state')" :for-id="`${ids}-state`"><UiSelect :id="`${ids}-state`" :options="states" :model-value="state" @update:model-value="list.set({ state: $event === 'proposed' ? '' : $event })" /></UiField>
      <UiField :label="word('section')" :for-id="`${ids}-section`"><UiSelect :id="`${ids}-section`" :options="sections" :model-value="list.filters.value.section" @update:model-value="list.set({ section: $event })" /></UiField>
      <template #more><UiField :label="word('origin')" :for-id="`${ids}-origin`"><UiSelect :id="`${ids}-origin`" :options="origins" :model-value="list.filters.value.origin" @update:model-value="list.set({ origin: $event })" /></UiField></template>
    </FilterBar>
    <ResourceState :resource="list.resource">
      <NothingHere v-if="list.rows.value.length === 0" :list="list" :none="word('nothing')" :none-so="word(state === 'conflicts' ? 'noConflicts' : state === 'proposed' && !list.filters.value.section && !list.filters.value.origin ? 'nothing' : 'noneSo')" :opens-with="know.nameOf('fact_states', 'proposed')" />
      <ConflictPairs v-else-if="state === 'conflicts'" :facts="list.rows.value" @changed="list.resource.load(); emit('changed')" />
      <template v-else>
        <DecideChosen v-if="mayDecide" :count="chosen.length" :is-all="isAll" :may-be-public="mayBePublic" :busy="busy" :refusals="refusals" @all="all" @confirm="decide('/facts', chosen, 'confirm', { is_public: $event })" @refuse="decide('/facts', chosen, 'refuse')" />
        <DataTable framed :columns="columns" :rows="rows" :row-to="(row) => opened.at(row.id)">
          <template #cell-chosen="{ row }"><input v-if="row.state === 'proposed'" type="checkbox" class="tick" :aria-label="`${word('choose')}: ${row.says}`" :checked="chosen.includes(row.id)" @click.stop @change="tick(row.id, $event.target.checked)" /></template>
          <template #cell-title="{ row }"><bdi>{{ row.title }}</bdi></template>
          <template #cell-says="{ row }">
            <router-link class="says" :to="opened.at(row.id)" @click.stop><bdi>{{ row.says }}</bdi></router-link>
            <span v-if="row.notes" class="notes">{{ isolateFigures(row.notes) }}</span>
          </template>
          <template #cell-standing="{ row }"><StandingChip :standing="row.is_disputed ? 'conflicting' : row.standing" /></template>
          <template #cell-said_on="{ row }">{{ formatDate(row.last_found_on, locale) }}</template>
          <template #cell-state="{ row }"><StatusChip :tone="TONES[row.state] ?? 'neutral'" :label="know.nameOf('fact_states', row.state)" /></template>
        </DataTable>
      </template>
      <TablePager v-if="list.meta.value?.last_page > 1" :meta="list.meta.value" :per-page-options="[list.meta.value.per_page]" @page="list.set({ page: $event })" />
    </ResourceState>
  </div>
</template>

<style scoped>
.list { display: grid; gap: var(--space-3); min-width: 0; }
.tick { width: 18px; height: 18px; accent-color: var(--brand-600); }
.says { font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
.notes { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
