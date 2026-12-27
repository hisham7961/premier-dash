<script setup>
/*
 * Everybody's work: who has each piece and by when, and what nobody has.
 *
 * For whoever gives the work out. It is given to somebody else from here or from the page of what it
 * is about, and it is finished by whoever has it, on their own list.
 */
import FirstFew from '../../components/FirstFew.vue';
import { computed } from 'vue';
import FilterBar from '../../components/legal/FilterBar.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import ResourceState from '../../components/ResourceState.vue';
import StateBlock from '../../components/StateBlock.vue';
import TablePager from '../../components/TablePager.vue';
import UiField from '../../components/UiField.vue';
import UiSelect from '../../components/UiSelect.vue';
import WorkRow from '../../components/legal/work/WorkRow.vue';
import WorkTabs from '../../components/legal/work/WorkTabs.vue';
import { legalWork as api } from '../../api/endpoints.js';
import { isolateFigures } from '../../components/figureText.js';
import { calledApart } from '../../lib/bilingual.js';
import { formatNumber } from '../../lib/format.js';
import { counted, said } from '../../lib/legalDuty.js';
import { byDue, NOBODY, whoseWork } from '../../lib/legalWork.js';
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

const lines = computed(() => ['unassigned', 'overdue', 'blocked', 'next_7_days'].filter((code) => meta.value.counts[code] > 0)
    .map((code) => isolateFigures(tn(`legal.${['unassigned', 'blocked'].includes(code) ? 'everybody' : 'inbox'}.count.${code}`, meta.value.counts[code]))));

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

const cut = computed(() => (meta.value?.is_cut
    ? [t('legal.everybody.latestOnly', { n: formatNumber(meta.value.limit, { locale: locale.value }) })]
    : []));
</script>

<template>
  <LegalPage :title="t('legal.everybody.title')" :subtitle="t('legal.everybody.subtitle')" :follows="['place']">
    <WorkTabs />

    <LeadFigure v-if="answer && meta.counts.total > 0" :label="t('legal.everybody.stillToDo')" :metric="counted(meta.counts.total)" kind="count">
      <ul class="lines figures"><li v-for="line in lines" :key="line">{{ line }}</li></ul>
    </LeadFigure>

    <div v-if="answer && (meta.counts.total > 0 || narrowed > 0)" class="narrow">
      <FilterBar class="menus" :hidden="tuckedAway">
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
      <button v-if="narrowed > 0" type="button" class="clear" @click="list.clear()">{{ t('legal.frame.clearFilters') }}</button>
    </div>

    <ResourceState :resource="list.resource" :rows="6">
      <StateBlock
        v-if="items.length === 0"
        state="empty"
        :title="t(narrowed > 0 ? 'legal.inbox.noneMatch' : 'legal.everybody.none')"
        :body="narrowed > 0 ? null : t('legal.everybody.noneBody')"
        :retryable="false"
      />
      <div v-else>
        <div class="waiting">
          <section v-for="group in groups" :key="group.code" class="waiting__group" :aria-label="group.words ? said(group.words, locale) : t('legal.everybody.title')">
            <h2 v-if="group.words" class="waiting__name" :class="{ 'waiting__name--late': group.code === 'overdue' }">{{ said(group.words, locale) }}</h2>
            <FirstFew v-slot="{ rows: shown }" :rows="group.items" :most="group.code === 'overdue' ? group.items.length : 6" inset><ul>
              <li v-for="item in shown" :key="item.key">
                <WorkRow :item="item" :whose="whose" everybodys @changed="list.resource.load()" />
              </li>
            </ul></FirstFew>
          </section>
        </div>
        <ListNotes :notes="cut" />
        <TablePager v-if="meta.last_page > 1" :meta="meta" @page="list.set({ page: String($event) })" @per-page="ask({ per_page: String($event) })" />
      </div>
    </ResourceState>
  </LegalPage>
</template>

<style scoped>
.lines { margin: 0; padding: 0; list-style: none; }
.narrow { display: grid; gap: var(--space-1); justify-items: start; }
.menus { width: 100%; max-width: 62rem; }
.menus :deep(.filters__row > :first-child) { grid-column: auto; }
.clear { min-height: 32px; padding: 0; font: inherit; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); background: none; border: 0; cursor: pointer; }
.clear:hover { text-decoration: underline; }
.waiting { background: var(--surface); border-radius: var(--radius-lg); overflow: hidden; }
.waiting__group + .waiting__group { border-block-start: 1px solid var(--border); }
.waiting__name { margin: 0; padding: var(--space-3) var(--space-4) 0; font-size: var(--type-1); font-weight: 500; line-height: var(--leading-body); color: var(--text-muted); }
.waiting__name--late { color: var(--danger-text); }
.waiting ul { margin: 0; padding: 0; list-style: none; }
.waiting li + li { border-block-start: 1px solid var(--border); }
@media (min-width: 720px) {
    .waiting__name { padding-inline: var(--space-5); }
}
</style>
