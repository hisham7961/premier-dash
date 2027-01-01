<script setup>
/*
 * Everybody's work: who has each piece and by when, and what nobody has.
 *
 * For whoever gives the work out. It is given to somebody else from here or from the page of what it
 * is about, and it is finished by whoever has it, on their own list. What nobody has stands on the signal.
 */
import { computed } from 'vue';
import DueGroups from '../../components/legal/work/DueGroups.vue';
import HeadFigure from '../../components/records/HeadFigure.vue';
import Shelves from '../../components/records/Shelves.vue';
import FilterBar from '../../components/legal/FilterBar.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import Register from '../../components/layout/Register.vue';
import PageComing from '../../components/layout/PageComing.vue';
import ResourceState from '../../components/ResourceState.vue';
import StateBlock from '../../components/StateBlock.vue';
import TablePager from '../../components/TablePager.vue';
import UiField from '../../components/UiField.vue';
import UiSelect from '../../components/UiSelect.vue';
import WorkRow from '../../components/legal/work/WorkRow.vue';
import WorkTabs from '../../components/legal/work/WorkTabs.vue';
import { legalWork as api } from '../../api/endpoints.js';
import { calledApart } from '../../lib/bilingual.js';
import { formatNumber } from '../../lib/format.js';
import { said } from '../../lib/legalDuty.js';
import { byDue, DUE_STATES, NOBODY, whoseWork } from '../../lib/legalWork.js';
import { useAcrossEntities } from '../../composables/useAcrossEntities.js';
import { useAuthStore } from '../../stores/auth.js';
import { useFilterStore } from '../../stores/filters.js';
import { useI18n } from '../../i18n/index.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const selection = useFilterStore();

const list = useAcrossEntities((params, signal) => api.everybodys(whoseWork(params), signal),
    ['entity', 'company', 'person', 'work', 'due', 'state', 'page', 'per_page'], ['place']);
const { filters, answer } = list;

const items = computed(() => answer.value?.data ?? []);
const meta = computed(() => answer.value?.meta);
const whose = computed(() => filters.value.entity === '' && list.entities.value.length > 0);
/** What is over is listed by when it ended, so it falls into no groups by its day. */
const isOver = computed(() => ['done', 'cancelled'].includes(filters.value.state));
const groups = computed(() => (isOver.value ? [{ code: 'over', items: items.value, words: null }] : byDue(items.value)));

const counts = computed(() => meta.value?.counts ?? { total: 0 });
const unassigned = computed(() => ({ key: 'nobody', lens: 'nobody', label: t('legal.everybody.nobody'), held: counts.value.unassigned }));
/** The three things that go wrong with work: nobody has it, it is late, it is stopped. */
const lenses = computed(() => [
    { key: 'all', label: t('legal.everybody.stillToDo'), shows: {} },
    { key: 'nobody', label: t('legal.everybody.nobody'), shows: { person: NOBODY }, when: counts.value.unassigned },
    ...['overdue', 'next_7_days'].map((due) => ({ key: due, label: named(meta.value?.due_states, due), shows: { due }, when: counts.value[due], held: isDrawn.value ? undefined : counts.value[due] })),
    { key: 'blocked', label: named(meta.value?.states, 'blocked'), shows: { state: 'blocked' }, when: counts.value.blocked, held: isDrawn.value ? undefined : counts.value.blocked },
].filter(({ when = 1, shows }) => when > 0 || isOn(shows)));
const named = (rows, code) => said(rows?.find((row) => row.code === code) ?? { en: code, ar: code }, locale.value);
/** When it falls due, a board for each time with a box for each piece: what is late, what comes, and what nobody gave a day. */
const falls = computed(() => DUE_STATES.filter((code) => counts.value[code] !== undefined).map((code) => ({ key: code, name: named(meta.value?.due_states, code), held: counts.value[code] })));
/** One time alone, or fewer pieces than there are shelves, needs no drawing, and then the lenses say how many. */
const isDrawn = computed(() => falls.value.filter(({ held }) => held > 0).length > 1 && counts.value.total > falls.value.length);
const due = computed({ get: () => filters.value.due || null, set: (code) => ask({ due: code ?? '' }) });
const isOn = (shows) => ['person', 'due', 'state'].every((name) => (filters.value[name] || '') === (shows[name] ?? ''));
const look = (key) => ask({ person: '', due: '', state: '', ...lenses.value.find((lens) => lens.key === key)?.shows });

/* ── Narrowing it ──────────────────────────────────────────────────────────────────────── */

/** Another question starts at its first page. */
const ask = (changes) => list.set({ ...changes, page: '' });
const narrowed = computed(() => list.narrowed.value - ['page', 'per_page'].filter((name) => filters.value[name] !== '').length);

const menu = (all, rows) => [{ value: '', label: t(all) }, ...(rows ?? []).map((row) => ({ value: row.code, label: said(row, locale.value) }))];
const people = computed(() => [
    { value: '', label: t('legal.everybody.anybody') },
    { value: NOBODY, label: t('legal.everybody.nobody') },
    ...(meta.value?.people ?? []).map((person) => ({ value: String(person.id), label: calledApart(person) })),
]);
const works = computed(() => menu('legal.everybody.anyWork', meta.value?.works));
const days = computed(() => menu('legal.inbox.anyTime', meta.value?.due_states));
const states = computed(() => menu('legal.everybody.stillToDo', meta.value?.states));

/** Those chosen at the top of the page. One of them alone is no choice. */
const companies = computed(() => auth.companies.filter(({ id }) => selection.companies.includes(id)));
const tuckedAway = computed(() => ['due', 'state', 'company'].filter((name) => filters.value[name] !== '').length);

/** How many the head counts: what is late, stopped or with nobody has a count of its own there, so all that is still to do keeps its own beside it. */
const held = computed(() => {
    const inView = narrowed.value > 0 ? meta.value.total ?? items.value.length : counts.value.total;

    return lenses.value.some(({ shows, when }) => when === inView && isOn(shows)) || (due.value && counts.value[due.value] === inView) ? counts.value.total : inView;
});

const cut = computed(() => (meta.value?.is_cut
    ? [t('legal.everybody.latestOnly', { n: formatNumber(meta.value.limit, { locale: locale.value }) })]
    : []));
</script>

<template>
  <LegalPage :title="t('legal.everybody.title')" :subtitle="t('legal.everybody.subtitle')" :follows="['place']">
    <WorkTabs />

    <Register
      v-if="answer && (counts.total > 0 || narrowed > 0)"
      :label="t('legal.everybody.title')"
      :noun="t('legal.everybody.stillToDo')"
      :held="held"
      :exception="unassigned.held > 0 ? unassigned : null"
      :opening="isDrawn ? 'corner' : 'band'"
      :lenses="lenses"
      :on="lenses.find(({ shows }) => isOn(shows))?.key ?? null"
      @lens="look"
    >
      <template v-if="isDrawn" #drawing>
        <Shelves v-model="due" :label="t('legal.inbox.due')" :places="falls" :each="(n) => tn('legal.everybody.eachBox', n)" hue="sky" />
      </template>
      <template v-if="isDrawn && counts.blocked !== undefined" #second><HeadFigure :label="named(meta.states, 'blocked')" :metric="{ state: 'ok', value: counts.blocked }" kind="count" /></template>
      <template #bar>
        <FilterBar :clear="narrowed > 0 ? () => list.clear() : null" :hidden="tuckedAway">
          <UiField v-if="list.entities.value.length > 0" :label="t('legal.frame.entity')" for-id="everybody-entity">
            <UiSelect id="everybody-entity" :model-value="filters.entity" :options="list.entities.value" @update:model-value="ask({ entity: $event })" />
          </UiField>
          <UiField :label="t('legal.everybody.person')" for-id="everybody-person">
            <UiSelect id="everybody-person" :model-value="filters.person" :options="people" @update:model-value="ask({ person: $event })" />
          </UiField>
          <UiField :label="t('legal.everybody.work')" for-id="everybody-work">
            <UiSelect id="everybody-work" :model-value="filters.work" :options="works" @update:model-value="ask({ work: $event })" />
          </UiField>
          <template #more>
            <UiField :label="t('legal.inbox.due')" for-id="everybody-due">
              <UiSelect id="everybody-due" :model-value="filters.due" :options="days" @update:model-value="ask({ due: $event })" />
            </UiField>
            <UiField :label="t('legal.inbox.state')" for-id="everybody-state">
              <UiSelect id="everybody-state" :model-value="filters.state" :options="states" @update:model-value="ask({ state: $event })" />
            </UiField>
            <UiField v-if="companies.length > 1" :label="t('legal.inbox.company')" for-id="everybody-company">
              <UiSelect
                id="everybody-company"
                :model-value="filters.company"
                :options="[{ value: '', label: t('legal.inbox.everyCompany') }, ...companies.map(({ id, name }) => ({ value: String(id), label: name }))]"
                @update:model-value="ask({ company: $event })"
              />
            </UiField>
          </template>
        </FilterBar>
      </template>
      <ResourceState :resource="list.resource" :rows="6">
        <StateBlock v-if="items.length === 0" state="empty" :title="t('legal.inbox.noneMatch')" :retryable="false" />
        <DueGroups v-else v-slot="{ item, state }" :groups="groups" :label="t('legal.everybody.title')" :notes="cut">
          <WorkRow :item="item" :whose="whose" :state="state" everybodys @changed="list.resource.load()" />
        </DueGroups>
      </ResourceState>
      <template v-if="meta.last_page > 1" #foot><TablePager :meta="meta" @page="list.set({ page: String($event) })" @per-page="ask({ per_page: String($event) })" /></template>
    </Register>
    <ResourceState v-else :resource="list.resource">
      <template #coming="{ state, closed, again }"><PageComing style="--coming-lead: 240px" :state="state" :told="closed" form="step" :rows="[160, 120]" @retry="again" /></template>
      <StateBlock state="empty" :title="t('legal.everybody.none')" :body="t('legal.everybody.noneBody')" :retryable="false" />
    </ResourceState>
  </LegalPage>
</template>

<style scoped>
</style>
