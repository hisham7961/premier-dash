<script setup>
/* Statements about the company, together by what they are about: narrowed in the address, many decided in one press. */
import { computed, useId } from 'vue';
import ConflictPairs from './ConflictPairs.vue';
import DecideBeside from './DecideBeside.vue';
import DecideChosen from './DecideChosen.vue';
import FilterBar from '../../legal/FilterBar.vue';
import ListNotes from '../../legal/ListNotes.vue';
import NothingHere from '../NothingHere.vue';
import ResourceState from '../../ResourceState.vue';
import StandingChip from '../StandingChip.vue';
import StatusChip from '../../StatusChip.vue';
import TablePager from '../../TablePager.vue';
import TickShelves from './TickShelves.vue';
import Tile from '../../layout/Tile.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { formatDate, formatFacts } from '../../../lib/format.js';
import { NEVER_OUTSIDE, WRITTEN } from '../../../lib/strategy/know.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useChosen, useDecisions } from '../../../composables/useDecisions.js';
import { useI18n } from '../../../i18n/index.js';
import { useKnow, useOpened } from '../../../composables/useKnow.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';
import { useUsualState } from '../../../composables/useUsualState.js';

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

    return {
        ...one, title: words.title, name: words.text ?? t('strategy.parts.notKnown'), to: opened.at(one.id), isWaiting: one.state === 'proposed', notes: words.notes,
        source: formatFacts([one.is_disputed ? null : t(`strategy.parts.standing.${one.standing}`), sentenceOf(one.found_as, locale.value)], locale.value), day: one.last_found_on ? `${word('on')} ${formatDate(one.last_found_on, locale.value)}` : null,
    };
}));
/** Where several say the same kind of thing that kind is a shelf; what stands alone lies with its part of the profile. What a whole shelf rests on is said once. */
const shelves = computed(() => {
    const times = (title) => rows.value.filter((one) => one.title === title).length;
    const held = new Map();
    rows.value.forEach((one) => { const name = times(one.title) > 1 ? one.title : know.nameOf('sections', one.section); held.set(name, [...(held.get(name) ?? []), one]); });

    return [...held].map(([name, some]) => {
        const same = (key) => (some.length > 1 && some.every((one) => one[key] === some[0][key]) ? some[0][key] : null);
        const said = { source: same('source'), day: same('day') };

        return { key: name, name, note: formatFacts([said.source, said.day], locale.value), rows: some.map((one) => ({ ...one, over: one.title === name ? null : one.title, about: formatFacts([...one.notes, said.source ? null : one.source, said.day ? null : one.day], locale.value) })) };
    });
});
const TONES = { proposed: 'warning', confirmed: 'positive' };
const stateOf = (row) => ({ state: know.nameOf('fact_states', row.state), tone: TONES[row.state] ?? 'neutral' });
/** How most of them stand is said once under the table; the odd one says it beside its words. */
const { isSaid, usual } = useUsualState(() => list.rows.value.map(stateOf));
</script>

<template>
  <div class="list">
    <FilterBar slim :hidden="list.filters.value.origin ? 1 : 0">
      <UiField :label="word('state')" :for-id="`${ids}-state`"><UiSelect :id="`${ids}-state`" :options="states" :model-value="state" @update:model-value="list.set({ state: $event === 'proposed' ? '' : $event })" /></UiField>
      <UiField :label="word('section')" :for-id="`${ids}-section`"><UiSelect :id="`${ids}-section`" :options="sections" :model-value="list.filters.value.section" @update:model-value="list.set({ section: $event })" /></UiField>
      <template #more><UiField :label="word('origin')" :for-id="`${ids}-origin`"><UiSelect :id="`${ids}-origin`" :options="origins" :model-value="list.filters.value.origin" @update:model-value="list.set({ origin: $event })" /></UiField></template>
    </FilterBar>
    <ResourceState :resource="list.resource">
      <NothingHere v-if="list.rows.value.length === 0" :list="list" :none="word('nothing')" :none-so="word(state === 'conflicts' ? 'noConflicts' : state === 'proposed' && !list.filters.value.section && !list.filters.value.origin ? 'nothing' : 'noneSo')" :opens-with="know.nameOf('fact_states', 'proposed')" />
      <ConflictPairs v-else-if="state === 'conflicts'" :facts="list.rows.value" @changed="list.resource.load(); emit('changed')" />
      <template v-else>
        <DecideBeside>
          <template v-if="mayDecide" #word><DecideChosen :is-part="list.meta.value?.last_page > 1" :count="chosen.length" :waiting="list.rows.value.filter((one) => one.state === 'proposed').length" :is-all="isAll" :may-be-public="mayBePublic" :busy="busy" :refusals="refusals" @all="all" @confirm="decide('/facts', chosen, 'confirm', { is_public: $event })" @refuse="decide('/facts', chosen, 'refuse')" /></template>
          <Tile :title="state === 'all' ? word('says') : know.nameOf('fact_states', state)" :wide="12">
            <TickShelves :shelves="shelves" :choose="word('choose')" :chosen="chosen" :may="mayDecide" @tick="tick">
              <template #after="{ row }"><StatusChip v-if="isSaid(stateOf(row))" :tone="stateOf(row).tone" :label="stateOf(row).state" /><StandingChip v-if="row.is_disputed" standing="conflicting" /></template>
            </TickShelves>
          </Tile>
        </DecideBeside>
        <ListNotes v-if="usual.length > 0" :notes="usual" />
      </template>
      <TablePager v-if="list.meta.value?.last_page > 1" :meta="list.meta.value" :per-page-options="[list.meta.value.per_page]" @page="list.set({ page: $event })" />
    </ResourceState>
  </div>
</template>

<style scoped>
.list { display: flex; flex-direction: column; gap: var(--space-3); min-width: 0; }
</style>
