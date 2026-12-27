<script setup>
/*
 * The library of what an employee can do, as it stands in the office in view: every skill on its shelf, what it
 * leaves behind, what it costs, who looks at the result, and whether it can be used here now or why not.
 */
import { computed } from 'vue';
import DataTable from '../../../components/DataTable.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import SearchField from '../../../components/legal/SearchField.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import StateMark from '../../../components/workforce/shared/StateMark.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { formatList, formatNumber } from '../../../lib/format.js';
import { EFFECTS, SHELVES, STANDS, byShelf, narrowed, standingOf, standsAmong } from '../../../lib/workforce/skills.js';
import { useAddressFilters } from '../../../composables/useAddressFilters.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';
import { useI18n } from '../../../i18n/index.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.skills.${key}`, values);
const library = useWorkforceResource((ask) => ask('/skills'));
const { asked, filters, set, clear } = useAddressFilters(['q', 'shelf', 'field', 'leaves', 'stands']);

const answer = computed(() => library.data.value?.data ?? null);
const all = computed(() => answer.value?.skills ?? []);
/** What the filters leave, before whether it can be used is asked: the tabs count among these. */
const among = computed(() => narrowed(all.value, filters.value));
const shelves = computed(() => byShelf(among.value.filter((one) => standsAmong(one, filters.value.stands))));
const isNarrowed = computed(() => Object.keys(asked.value).length > 0);
const waiting = computed(() => all.value.filter((one) => ['waiting', 'failed'].includes(standingOf(one))).length);

const count = (key) => formatNumber(among.value.filter((one) => standsAmong(one, key)).length, { locale: locale.value });
const tabs = computed(() => ['', ...Object.keys(STANDS)].map((key) => ({ value: key, label: `${word(`stands.${key || 'all'}`)} (${count(key)})` })));

const any = (key) => ({ value: '', label: word(`filters.any.${key}`) });
const shelfChoices = computed(() => [any('shelf'), ...SHELVES.map((value) => ({ value, label: word(`shelves.${value}`) }))]);
const fieldChoices = computed(() => [any('field'), ...(answer.value?.departments ?? []).map((one) => ({ value: one.key, label: inLocale(one, 'name', locale.value) }))]);
const leavesChoices = computed(() => [any('leaves'), ...EFFECTS.map((value) => ({ value, label: word(`leaves.${value}`) }))]);
const hidden = computed(() => ['field', 'leaves'].filter((key) => filters.value[key]).length);

const columns = computed(() => [
    { key: 'skill', label: word('list.skill'), primary: true, prose: true, width: '42%' },
    { key: 'stands', label: word('list.stands'), prose: true },
    { key: 'leaves', label: word('terms.leaves'), prose: true },
    { key: 'held', label: word('list.held'), sentence: true, numeric: true },
]);
/** What is missing, by name; any other reason in the server's sentence. */
const whyNot = (row) => (row.missing.length > 0 ? formatList(row.missing.map(({ said }) => saidIn(said, locale.value)), locale.value) : null);
/** What it costs and who looks at its result, where that is more than nothing and the automatic checks. */
const terms = (row) => [
    row.cost === 'none' ? null : word('list.costs', { what: word(`costs.${row.cost}`) }),
    ['none', 'checks'].includes(row.review) ? null : word('list.looks', { who: word(`looks.${row.review}`) }),
].filter(Boolean);
const held = (row) => (row.held_by === 0 ? word('list.nobody') : tn('workforce.skills.list.holders', row.held_by));
</script>

<template>
  <WorkforcePage :title="word('pages.skills')" :subtitle="word('subtitle')">
    <template v-if="waiting > 0" #actions><OpenableLink class="review" to="/workforce/skills/review">{{ tn('workforce.skills.list.toReview', waiting) }}</OpenableLink></template>

    <template v-if="all.length > 0">
      <FilterBar class="filters" :hidden="hidden">
        <SearchField id="skills-q" :model-value="filters.q" :label="word('filters.q')" @update:model-value="(q) => set({ q })" />
        <UiField :label="word('filters.shelf')" for-id="skills-shelf"><UiSelect id="skills-shelf" :model-value="filters.shelf" :options="shelfChoices" @update:model-value="(shelf) => set({ shelf })" /></UiField>
        <template #more>
          <UiField :label="word('filters.field')" for-id="skills-field"><UiSelect id="skills-field" :model-value="filters.field" :options="fieldChoices" @update:model-value="(field) => set({ field })" /></UiField>
          <UiField :label="word('terms.leaves')" for-id="skills-leaves"><UiSelect id="skills-leaves" :model-value="filters.leaves" :options="leavesChoices" @update:model-value="(leaves) => set({ leaves })" /></UiField>
        </template>
      </FilterBar>
      <div class="tabs"><SegmentedTabs :options="tabs" :model-value="filters.stands" :aria-label="word('stands.label')" @update:model-value="(stands) => set({ stands })" /></div>
    </template>

    <WorkforceRegion
      v-if="answer === null || shelves.length === 0" quiet :title="word('pages.skills')" :resource="library" :rows="8" :is-empty="() => shelves.length === 0"
      :empty="word(isNarrowed ? 'list.noneFits' : 'list.none')"
    >
      <template #empty><UiButton v-if="isNarrowed" size="sm" @click="clear">{{ word('filters.clear') }}</UiButton></template>
    </WorkforceRegion>
    <WorkforceRegion v-for="shelf in shelves" v-else :key="shelf.key" framed :title="word(`shelves.${shelf.key}`)">
      <DataTable :columns="columns" :rows="shelf.skills" row-key="key" :most="isNarrowed ? null : 6" :row-to="(row) => `/workforce/skills/${row.key}`">
        <template #cell-skill="{ row }">
          <router-link class="skill" :to="`/workforce/skills/${row.key}`" @click.stop><bdi>{{ inLocale(row, 'name', locale) }}</bdi></router-link>
          <span class="purpose">{{ inLocale(row, 'purpose', locale) }}</span>
        </template>
        <template #cell-stands="{ row }"><StateMark of="skill" :state="standingOf(row)" :why="whyNot(row)" /></template>
        <template #cell-leaves="{ row }">{{ word(`leaves.${row.effect}`) }}<span v-for="line in terms(row)" :key="line" class="purpose">{{ line }}</span></template>
        <template #cell-held="{ row }">{{ held(row) }}</template>
      </DataTable>
    </WorkforceRegion>
  </WorkforcePage>
</template>

<style scoped>
.filters { margin-block-end: var(--space-3); }
.tabs { margin-block-end: var(--space-4); max-width: 100%; overflow-x: auto; }
.review { display: inline-flex; align-items: center; min-height: 40px; color: var(--brand-ink); font-weight: 500; }
.skill { font-weight: 500; color: var(--text); }
.skill:hover { color: var(--brand-ink); text-decoration: underline; }
.purpose { display: block; font-size: var(--type-1); font-weight: 400; line-height: var(--leading-body); color: var(--text-muted); }
</style>
