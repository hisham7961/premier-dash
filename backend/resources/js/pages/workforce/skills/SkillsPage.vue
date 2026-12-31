<script setup>
/*
 * The library of what an employee can do, as it stands in the office in view: the shelves first, with what waits to be read and what nobody
 * has yet, then every skill on its shelf with whatever is in its way.
 */
import { computed } from 'vue';
import DotCount from '../../../components/layout/DotCount.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import FigureText from '../../../components/ui/FigureText.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import SearchField from '../../../components/legal/SearchField.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import ShelfOfSkills from '../../../components/workforce/skills/ShelfOfSkills.vue';
import SkillShelves from '../../../components/workforce/skills/SkillShelves.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { formatNumber } from '../../../lib/format.js';
import { EFFECTS, SHELVES, STANDS, byShelf, narrowed, standingOf, standsAmong } from '../../../lib/workforce/skills.js';
import { useAddressFilters } from '../../../composables/useAddressFilters.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';
import { useNarrow } from '../../../composables/useNarrow.js';
import { useOpenable } from '../../../composables/useOpenable.js';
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

const narrow = useNarrow('row');
const openable = useOpenable();
const mayReview = computed(() => waiting.value > 0 && Boolean(openable('/workforce/skills/review')));
const unheld = computed(() => all.value.filter(({ held_by }) => held_by === 0).length);
</script>

<template>
  <WorkforcePage :title="word('pages.skills')" :subtitle="word('subtitle')">
    <template v-if="all.length > 0">
      <Gripping :form="mayReview ? 'step' : 'plain'" :wide="8" :rows="[186, 176]">
        <template #lead="{ grips }"><SkillShelves :skills="all" :chosen="filters.shelf" :grips="grips" @choose="(shelf) => set({ shelf })" /></template>
        <template v-if="mayReview" #beside="{ grips }"><Tile rank="signal" :title="word('list.review')" to="/workforce/skills/review" :grips="grips"><p class="big waits"><FigureText :value="waiting" kind="count" /></p><p class="sr-only">{{ tn('workforce.skills.list.toReview', waiting) }}</p></Tile></template>
        <Tile v-if="unheld > 0" hue="orchid" :title="word('list.unheld')"><p class="big waits"><FigureText :value="unheld" kind="count" /></p><DotCount class="unheld" :count="unheld" :of="all.length" :lines="4" /></Tile>
      </Gripping>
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
      v-if="answer === null || shelves.length === 0" quiet :plain="answer === null" :title="word('pages.skills')" :resource="library" :rows="8" :is-empty="() => shelves.length === 0"
      :empty="word(isNarrowed ? 'list.noneFits' : 'list.none')"
    >
      <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" :wide="8" :rows="[186, 176]" @retry="again" /></template>
      <template #empty><UiButton v-if="isNarrowed" size="sm" @click="clear">{{ word('filters.clear') }}</UiButton></template>
    </WorkforceRegion>
    <WorkforceRegion v-for="shelf in shelves" v-else :key="shelf.key" class="shelf" :title="word(`shelves.${shelf.key}`)">
      <ShelfOfSkills :skills="shelf.skills" :most="isNarrowed ? null : narrow ? 3 : 8" />
    </WorkforceRegion>
  </WorkforcePage>
</template>

<style scoped>
.unheld { margin-block-start: auto; padding-block-start: var(--space-3); }
.waits { margin: 0; font-size: var(--figure-lead); line-height: var(--leading-head); }
.filters { margin-block: var(--space-5) var(--space-3); }
.tabs { margin-block-end: var(--space-4); max-width: 100%; overflow-x: auto; }
.shelf + .shelf { margin-block-start: var(--frame-gap); }
</style>
