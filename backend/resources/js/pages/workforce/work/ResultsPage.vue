<script setup>
/* What came of the work: the last result of each piece of it, those that count told apart from the drafts. */
import { computed } from 'vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import LineRows from '../../../components/workforce/shared/LineRows.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import Register from '../../../components/layout/Register.vue';
import ResourceState from '../../../components/ResourceState.vue';
import ResultRow from '../../../components/workforce/work/ResultRow.vue';
import StateMark from '../../../components/workforce/shared/StateMark.vue';
import SearchField from '../../../components/legal/SearchField.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiInput from '../../../components/UiInput.vue';
import UiSelect from '../../../components/UiSelect.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import { isolateFigures } from '../../../components/figureText.js';
import { RESULT_STATES } from '../../../lib/workforce/work.js';
import { clockInView, formatDate } from '../../../lib/format.js';
import { daysIn } from '../../../lib/intl.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceList } from '../../../composables/useWorkforceList.js';

const { t, tn, locale } = useI18n();
const word = (key) => t(`workforce.work.results.${key}`);
const NAMES = ['state', 'q', 'form', 'who', 'order', 'from', 'to'];
const list = useWorkforceList(async (ask, { q, page, per_page: size, ...own }) => {
    const { data, meta } = await ask('/results', { ...own, ...(q ? { words: q } : {}), ...(page ? { page } : {}), ...(size ? { per_page: size } : {}) });

    return { data, meta: { ...meta, last_page: meta.pages, per_page: Number(size ?? 25) } };
}, NAMES);
const { filters, rows, meta, set } = list;

const states = computed(() => [{ value: '', label: word('all') }, ...RESULT_STATES.map((value) => ({ value, label: t(`workforce.parts.states.result.${value}`) }))]);
const forms = computed(() => [{ value: '', label: word('anyForm') }, ...['answer', 'report', 'table', 'draft', 'list', 'decision_paper'].map((value) => ({ value, label: t(`workforce.work.form.${value}`) }))]);
const withheld = computed(() => meta.value?.withheld ?? 0);
/** What came out is read by its day; how nearly all of them stand is said once under them. */
const said = (at, how) => daysIn(locale.value === 'ar' ? 'ar-u-nu-latn-ca-gregory' : 'en-GB', { timeZone: clockInView(), ...how }).format(new Date(at));
const days = computed(() => [...Map.groupBy(rows.value, ({ at }) => formatDate(at, 'en')).values()].map((some) => ({ on: some[0].at, number: said(some[0].at, { day: 'numeric' }), month: said(some[0].at, { month: 'long', year: 'numeric' }), rows: some })));
const usual = computed(() => { const [most] = [...Map.groupBy(rows.value, ({ state }) => state)].sort(([, one], [, other]) => other.length - one.length); return most && rows.value.length > 3 && most[1].length * 2 > rows.value.length ? most[0] : null; });
</script>

<template>
  <WorkforcePage :title="t('workforce.work.pages.results')" :subtitle="word('subtitle')">
    <!-- Before the first result nothing is counted and nothing narrowed: the way to one is to give work. -->
    <NothingYet v-if="list.isFirst.value" shape="rows" :text="word('none')"><OpenableLink to="/workforce/work">{{ t('workforce.work.result.toWork') }}</OpenableLink></NothingYet>
    <Register v-else :label="word('title')" :noun="word('title')" :held="meta?.total ?? null" opening="band">
      <template #bar>
        <FilterBar :hidden="['form', 'from', 'to'].filter((name) => filters[name] !== '').length">
          <SearchField id="results-q" :model-value="filters.q" :label="word('find')" @update:model-value="set({ q: $event })" />
          <UiField :label="t('workforce.work.result.stands')" for-id="results-state"><UiSelect id="results-state" :model-value="filters.state" :options="states" @update:model-value="set({ state: $event })" /></UiField>
          <template #more>
            <UiField :label="word('form')" for-id="results-form"><UiSelect id="results-form" :model-value="filters.form" :options="forms" @update:model-value="set({ form: $event })" /></UiField>
            <UiField :label="word('from')" for-id="results-from"><UiInput id="results-from" type="date" :model-value="filters.from" @change="set({ from: $event.target.value })" /></UiField>
            <UiField :label="word('to')" for-id="results-to"><UiInput id="results-to" type="date" :model-value="filters.to" @change="set({ to: $event.target.value })" /></UiField>
          </template>
        </FilterBar>
      </template>
      <ResourceState :resource="list.resource" :rows="6">
        <NothingYet v-if="rows.length === 0" class="none" :text="list.isNarrowed.value ? word('noneFits') : word('none')"><UiButton v-if="list.isNarrowed.value" size="sm" @click="list.clear()">{{ word('showAll') }}</UiButton></NothingYet>
        <div v-else class="days">
          <section v-for="day in days" :key="day.on" class="day" :aria-label="formatDate(day.on, locale)">
            <h2><strong class="num">{{ day.number }}</strong><span>{{ day.month }}</span></h2>
            <LineRows :label="formatDate(day.on, locale)"><ResultRow v-for="one in day.rows" :key="one.id" :result="one" of-day :usual="usual" /></LineRows>
          </section>
          <p v-if="usual" class="days__usual">{{ t(`workforce.ops.list.${rows.every(({ state }) => state === usual) ? 'eachIs' : 'mostAre'}`) }} <StateMark of="result" :state="usual" /></p>
        </div>
      </ResourceState>
      <template v-if="meta && meta.total > 25" #foot><TablePager :meta="meta" @page="(page) => set({ page })" @per-page="(size) => set({ per_page: size })" /></template>
    </Register>
    <p v-if="withheld > 0" class="withheld">{{ isolateFigures(tn('workforce.work.results.withheld', withheld)) }}</p>
  </WorkforcePage>
</template>

<style scoped>
.none { background: none; }
.withheld { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.days { padding: var(--space-2) var(--space-5) var(--space-4); }
.day { --table-inset: 0; }
.day { display: grid; grid-template-columns: 132px minmax(0, 1fr); gap: var(--space-4) var(--space-5); padding-block: var(--space-4); }
.day + .day { border-block-start: 1px solid var(--line); }
.day h2 { position: sticky; inset-block-start: var(--space-4); align-self: start; display: grid; margin: 0; padding-block-start: var(--space-2); font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-2); }
.day h2 strong { font-size: var(--type-6); line-height: var(--leading-tight); font-weight: var(--weight-lead); color: var(--text); }
.days__usual { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-2); margin: var(--space-3) 0 0; font-size: var(--type-1); color: var(--text-2); }
@media (max-width: 760px) { .day { grid-template-columns: minmax(0, 1fr); gap: 0; } .day h2 { position: static; display: flex; align-items: baseline; gap: var(--space-2); } .day h2 strong { font-size: var(--type-5); } }
</style>
