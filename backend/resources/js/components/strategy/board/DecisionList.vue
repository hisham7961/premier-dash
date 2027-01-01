<script setup>
/*
 * The questions of a company: what is not settled along its days, what waits for a yes beside it, then all of them with where each stands, the gravest and the soonest first: how grave is a press, the others are
 * in the bar, and what holds of every one of them is said once over the rows.
 */
import { computed } from 'vue';
import AlongDays from './AlongDays.vue';
import CenterRegister from '../CenterRegister.vue';
import CountUnder from './CountUnder.vue';
import DataTable from '../../DataTable.vue';
import FilterBar from '../../legal/FilterBar.vue';
import FirstToAnswer from './FirstToAnswer.vue';
import Gripping from '../../layout/Gripping.vue';
import NothingHere from '../NothingHere.vue';
import SeverityChip from '../SeverityChip.vue';
import StatusChip from '../../StatusChip.vue';
import Tile from '../../layout/Tile.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { decisionAt, DECISION_STATES, isSettled, DECISION_TONES, SEVERITIES, titleOf } from '../../../lib/strategy/board.js';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate, formatFacts } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useComing } from '../../../composables/useComing.js';
import { useTellApart } from '../../../composables/useTellApart.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';
import PageComing from '../../layout/PageComing.vue';

defineProps({ kinds: { type: Array, default: () => [] } });
const { t, locale } = useI18n();
const auth = useAuthStore();
const word = (key) => t(`strategy.board.list.${key}`);
const list = useStrategyList((ask, params) => ask('/decisions', params), ['state', 'kind', 'severity', 'whose'], { opens: { state: 'all' } });
const isComing = useComing(list.resource);
const { rows: found, meta, filters, set } = list;

const every = computed(() => ({ value: '', label: t('strategy.board.all') }));
const states = computed(() => [{ value: '', label: word('live') }, { value: 'all', label: word('everything') }, ...DECISION_STATES.map((value) => ({ value, label: t(`strategy.board.states.${value}`) }))]);
const lenses = computed(() => [{ key: 'all', label: t('strategy.board.all') }, ...SEVERITIES.map((key) => ({ key, label: t(`strategy.parts.severity.${key}`) }))]);
const whose = computed(() => [every.value, ...['mine', 'nobody'].map((value) => ({ value, label: word(value) }))]);
const columns = computed(() => ['title', 'severity', 'state', 'holder', 'by'].map((key) => ({ key, label: word(key), primary: key === 'title', prose: key === 'title' })));
const rows = computed(() => found.value.map((one) => ({
    id: one.id, one, title: titleOf(one, locale.value), kind: sentenceOf(one.kind_name, locale.value), state: sentenceOf(one.state_name, locale.value),
    holder: asWritten(one.holder?.name) || word('nobody'), by: one.deferred_until ? t('strategy.board.list.until', { day: formatDate(one.deferred_until, locale.value) }) : one.decide_by ? formatDate(one.decide_by, locale.value) : word('noDay'),
    severity: t(`strategy.parts.severity.${one.severity}`),
})));
/** What is not settled, by its day: five of them, what has none last. */
const live = computed(() => rows.value.filter(({ one }) => !isSettled(one)).sort((a, b) => (a.one.decide_by ?? '9999').localeCompare(b.one.decide_by ?? '9999')).slice(0, 5).map(({ id, one, title, by, holder }) => ({ key: id, name: title, to: decisionAt(id), from: one.opened_at, by: one.decide_by, says: formatFacts([by, holder], locale.value) })));
/** What waits for a yes comes first, then what has the nearest day. */
const first = computed(() => { const open = rows.value.filter(({ one }) => !isSettled(one)); return open.find(({ one }) => one.state === 'awaiting_approval') ?? open.find(({ one }) => one.id === live.value[0]?.key) ?? null; });
const canMove = (one) => auth.can(one.state === 'awaiting_approval' ? 'strategy.approve' : 'strategy.prepare');
/** Those nobody has taken, said only while every question of the list is here. */
const untaken = computed(() => (meta.value?.last_page === 1 && !filters.whose ? rows.value.filter(({ one }) => !isSettled(one) && !one.holder).length : 0));
const grid = useTellApart(columns, rows, { keep: ['title'] });
</script>

<template>
  <div class="questions">
  <Gripping v-if="live.length > 0" form="step" :rows="[176, 120]" beside-first>
    <template #lead="{ grips }"><Tile rank="lead" :title="word('along')" :wide="8" :grips="first ? grips : {}"><AlongDays :items="live" /></Tile></template>
    <template v-if="first" #beside="{ grips }"><FirstToAnswer :title="first.state" :name="first.title" :says="first.one.deferred_until ? first.by : first.one.decide_by ? `${word('by')} ${first.by}` : word('noDay')" :to="decisionAt(first.id)" :way="word('openIt')" :is-yours="canMove(first.one)" :grips="grips" /></template>
    <CountUnder v-if="untaken > 0" :title="word('untaken')" hue="amber" :count="untaken" :of="rows.filter(({ one }) => !isSettled(one)).length" />
  </Gripping>
  <PageComing v-else-if="isComing" state="loading" form="lead" :rows="[316]" />
  <CenterRegister opening="line" :label="word('heading')" :list="list" :notes="[word('subtitle'), ...grid.notes]" :lenses="lenses" :on="filters.severity || 'all'" :withheld="meta?.some_are_withheld === true" @lens="set({ severity: $event === 'all' ? '' : $event })">
    <template #bar>
      <FilterBar>
        <UiField :label="word('state')" for-id="list-state"><UiSelect id="list-state" :options="states" :model-value="filters.state" @update:model-value="set({ state: $event })" /></UiField>
        <UiField v-if="kinds.length > 0" :label="t('strategy.board.form.kind')" for-id="list-kind"><UiSelect id="list-kind" :options="[every, ...kinds]" :model-value="filters.kind" @update:model-value="set({ kind: $event })" /></UiField>
        <UiField :label="word('whose')" for-id="list-whose"><UiSelect id="list-whose" :options="whose" :model-value="filters.whose" @update:model-value="set({ whose: $event })" /></UiField>
      </FilterBar>
    </template>
    <NothingHere v-if="rows.length === 0" :list="list" :none="word('none')" :opens-with="word('live')" />
    <DataTable v-else :columns="grid.columns" :rows="rows" :row-to="(row) => decisionAt(row.id)">
      <template #cell-title="{ row }"><span class="what"><strong>{{ isolateFigures(row.title) }}</strong><span>{{ row.kind }}</span><span v-if="row.one.has_to_be_looked_at" class="what__again">{{ word('again') }}</span></span></template>
      <template #cell-severity="{ row }"><SeverityChip :class="{ 'sr-only': grid.isQuiet(row, 'severity') }" :severity="row.one.severity" /></template>
      <template #cell-state="{ row }"><StatusChip :class="{ 'sr-only': grid.isQuiet(row, 'state') }" :tone="DECISION_TONES[row.one.state]" :label="row.state" /></template>
      <template #cell-holder="{ row }"><bdi :class="{ 'sr-only': grid.isQuiet(row, 'holder') }">{{ row.holder }}</bdi></template>
      <template #cell-by="{ row }"><span :class="{ 'sr-only': grid.isQuiet(row, 'by') }">{{ isolateFigures(row.by) }}</span></template>
    </DataTable>
  </CenterRegister>
  </div>
</template>

<style scoped>
.questions { display: grid; gap: var(--space-2); min-width: 0; }
.what { display: flex; flex-direction: column; gap: var(--space-1); }
.what strong { font-weight: 500; }
.what span { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.what .what__again { color: var(--watch); }
</style>
