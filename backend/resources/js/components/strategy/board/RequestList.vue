<script setup>
/* The requests of the center for a yes: those that wait along their days, the first the reader can answer beside them, then all of them. One the reader may not read is named and not opened up. */
import { computed } from 'vue';
import AlongDays from './AlongDays.vue';
import CenterRegister from '../CenterRegister.vue';
import CountUnder from './CountUnder.vue';
import DataTable from '../../DataTable.vue';
import FilterBar from '../../legal/FilterBar.vue';
import FirstToAnswer from './FirstToAnswer.vue';
import Gripping from '../../layout/Gripping.vue';
import NothingYet from '../../legal/NothingYet.vue';
import StatusChip from '../../StatusChip.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { asWritten, inLocale, saidIn } from '../../../lib/bilingual.js';
import { formatDate, formatFacts } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { requestAt, REQUEST_STATES, REQUEST_TONES } from '../../../lib/strategy/board.js';
import { useI18n } from '../../../i18n/index.js';
import { useTellApart } from '../../../composables/useTellApart.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

const { t, locale } = useI18n();
const word = (key) => t(`strategy.board.requests.${key}`);
const list = useStrategyList((ask, params) => ask('/requests', params), ['status', 'operation']);
const { rows: found, meta, filters, set, clear, isNarrowed } = list;

const every = computed(() => ({ value: '', label: t('strategy.board.all') }));
const lenses = computed(() => [{ key: 'all', label: t('strategy.board.all') }, ...REQUEST_STATES.map((key) => ({ key, label: t(`strategy.board.requests.states.${key}`) }))]);
const operations = computed(() => [every.value, ...(meta.value?.operations ?? []).map(({ key, name }) => ({ value: key, label: saidIn(name, locale.value) }))]);
const columns = computed(() => ['what', 'state', 'by', 'on', 'yours'].map((key) => ({ key, label: word(key), primary: key === 'what', prose: key === 'what' })));
const rows = computed(() => found.value.map((one) => ({
    id: one.id, one, what: one.withheld ? saidIn(one.operation_name, locale.value) : asWritten(inLocale(one, 'title', locale.value)), operation: one.withheld ? word('withheld') : saidIn(one.operation_name, locale.value), state: t(`strategy.board.requests.states.${one.status}`), by: asWritten(one.requested_by?.name) || word('itself'),
    on: formatDate(one.requested_at, locale.value), yours: one.status !== 'pending' ? '' : word(one.may_answer ? 'waitsForYou' : 'waitsForOthers'),
})));
const pending = computed(() => rows.value.filter(({ one }) => one.status === 'pending' && !one.withheld));
/** Those that wait, the longest first, each to the day it runs out where one was set. */
const waiting = computed(() => [...pending.value].sort((a, b) => a.one.requested_at.localeCompare(b.one.requested_at)).slice(0, 5).map(({ id, one, what, by, on }) => ({ key: id, name: what, to: requestAt(id), from: one.requested_at, by: one.expires_at ?? null, says: formatFacts([on, by], locale.value) })));
const first = computed(() => { const known = waiting.value.map(({ key }) => pending.value.find(({ id }) => id === key)); return pending.value.length > 0 ? known.find(({ one }) => one.may_answer) ?? known[0] : null; });
/** How many more there are, said only while every request of the list is here: five of them stand in the lead. */
const more = computed(() => { const all = pending.value.filter(({ one }) => !first.value?.one.may_answer || one.may_answer).length; return meta.value?.last_page === 1 && !filters.status && all > 1 ? all : null; });
const grid = useTellApart(columns, rows, { keep: ['what'] });
</script>

<template>
  <div class="requests">
  <Gripping v-if="waiting.length > 0" form="step" :rows="[176, 120]" beside-first>
    <template #lead="{ grips }"><Tile rank="lead" :title="word('along')" :wide="8" :grips="grips"><AlongDays :items="waiting" /></Tile></template>
    <template #beside="{ grips }"><FirstToAnswer :title="first.one.may_answer ? word('yoursFirst') : word('othersFirst')" :name="first.what" :says="formatFacts([first.operation, first.on], locale)" :to="requestAt(first.id)" :way="word('openIt')" :is-yours="first.one.may_answer" :grips="grips" /></template>
    <CountUnder v-if="more" :title="word(first.one.may_answer ? 'allYours' : 'allWaiting')" hue="amber" :count="more" :of="pending.length" />
  </Gripping>
  <CenterRegister opening="line" :label="word('title')" :list="list" :notes="[word('subtitle'), ...grid.notes]" :lenses="lenses" :on="filters.status || 'all'" @lens="set({ status: $event === 'all' ? '' : $event })">
    <template #bar>
      <FilterBar>
        <UiField :label="word('operation')" for-id="requests-operation"><UiSelect id="requests-operation" :options="operations" :model-value="filters.operation" @update:model-value="set({ operation: $event })" /></UiField>
      </FilterBar>
    </template>
    <NothingYet v-if="rows.length === 0" :text="isNarrowed ? t('strategy.parts.region.narrowed') : word('none')">
      <UiButton v-if="isNarrowed" size="sm" @click="clear()">{{ t('strategy.board.showAll') }}</UiButton>
    </NothingYet>
    <DataTable v-else :columns="grid.columns" :rows="rows" :row-to="(row) => requestAt(row.id)">
      <template #cell-what="{ row }"><span class="what"><strong>{{ isolateFigures(row.what) }}</strong><span>{{ row.operation }}</span></span></template>
      <template #cell-state="{ row }"><StatusChip :class="{ 'sr-only': grid.isQuiet(row, 'state') }" :tone="REQUEST_TONES[row.one.status]" :label="row.state" /></template>
      <template #cell-by="{ row }"><bdi :class="{ 'sr-only': grid.isQuiet(row, 'by') }">{{ row.by }}</bdi></template>
      <template #cell-yours="{ row }"><span :class="{ 'sr-only': grid.isQuiet(row, 'yours') }">{{ row.yours }}</span></template>
    </DataTable>
  </CenterRegister>
  </div>
</template>

<style scoped>
.requests { display: grid; gap: var(--space-2); min-width: 0; }
.what { display: flex; flex-direction: column; gap: var(--space-1); }
.what strong { font-weight: 500; }
.what span { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
