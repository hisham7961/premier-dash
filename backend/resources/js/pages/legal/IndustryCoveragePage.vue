<script setup>
/*
 * Which activities have been researched in which country.
 *
 * It exists for what has nothing in it: the empty part of the board leads, and beside it stand the activities nobody has read
 * about anywhere and the countries nothing at all is held for. An absence nobody shows is the one somebody relies on.
 */
import { computed, watch } from 'vue';
import CoverageBoard from '../../components/legal/industries/CoverageBoard.vue';
import DotCount from '../../components/layout/DotCount.vue';
import FigureText from '../../components/ui/FigureText.vue';
import Gripping from '../../components/layout/Gripping.vue';
import IndustryTabs from '../../components/legal/industries/IndustryTabs.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ResourceState from '../../components/ResourceState.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import TablePager from '../../components/TablePager.vue';
import Tile from '../../components/layout/Tile.vue';
import { industries as api } from '../../api/endpoints.js';
import { useCompanyResource, useLegalView } from '../../composables/useLegalScope.js';
import { useFilterStore } from '../../stores/filters.js';
import { useListQuery } from '../../composables/useListQuery.js';
import { useI18n } from '../../i18n/index.js';
import { isolateFigures } from '../../components/figureText.js';
import { counted } from '../../lib/legalRisk.js';
import { formatList } from '../../lib/format.js';
import { inLocale } from '../../lib/bilingual.js';

const { t, tn, locale } = useI18n();

const { query, setPage, setPerPage } = useListQuery({
    defaults: { per_page: 50 },
    onChange: () => resource.load(),
});
// Every activity comes with every country, so which one is read is decided here and not asked for.
const selection = useFilterStore();
const { view } = useLegalView(['place', 'day']);
const resource = useCompanyResource((signal) => api.coverage({ ...view.value, page: query.page, per_page: query.per_page }, signal), () => JSON.stringify(view.value));
watch(view, () => { if (query.page > 1) setPage(1); });

const meta = computed(() => resource.data.value?.meta ?? null);
const places = computed(() => resource.data.value?.data ?? []);
const activities = computed(() => meta.value?.activities ?? []);
const chosen = computed(() => activities.value.find((one) => one.code === selection.activity) ?? null);
const nameOf = (one) => inLocale(one, 'label', locale.value);

const approved = (place) => Object.values(place.activities).filter((one) => one.coverage === 'rules_approved').length;
const covered = computed(() => places.value.filter((place) => (chosen.value
    ? place.activities[chosen.value.code].coverage === 'rules_approved'
    : approved(place) > 0)).length);

/** Whether every country on record is on this page: only then can it be said of all of them. */
const isWhole = computed(() => meta.value?.last_page === 1 && places.value.length > 0);
const isBare = ({ reason }) => reason === 'no_rules_researched';
/** What is missing, by name: of one activity the countries, of all of them the activities no country has anything about. */
const missing = computed(() => (chosen.value
    ? places.value.filter((place) => isBare(place.activities[chosen.value.code])).map((place) => inLocale(place, 'name', locale.value))
    : activities.value.filter(({ code }) => places.value.every((place) => isBare(place.activities[code]))).map(nameOf)));
const lawless = computed(() => places.value.filter((place) => place.rules_for_everybody === 0 && Object.values(place.activities).every(isBare)).map((place) => inLocale(place, 'name', locale.value)));
</script>

<template>
  <LegalPage :title="t('legal.industries.title')" :subtitle="t('legal.industries.subtitle')" :follows="['place', 'activity', 'day']">
    <IndustryTabs />

    <ResourceState :resource="resource" :rows="6">
      <Gripping form="step" :wide="8" beside-first>
        <template #lead="{ grips }">
          <Tile rank="lead" :title="chosen ? t('legal.industries.coverage.leadFor', { activity: nameOf(chosen) }) : t('legal.industries.coverage.lead')" :wide="12" :grips="grips">
            <p v-if="places.length === 0" class="nothing">{{ t('legal.industries.coverage.none') }}</p>
            <template v-else>
              <p v-if="isWhole" class="count"><FigureText class="big" :metric="counted(covered)" kind="count" /></p>
              <p class="says">{{ isolateFigures(tn('legal.industries.coverage.ofTotal', meta.total)) }}</p>
              <CoverageBoard :places="places" :activities="activities" :chosen="chosen" />
              <TablePager v-if="meta.last_page > 1" :meta="meta" @page="setPage" @per-page="setPerPage" />
            </template>
          </Tile>
        </template>
        <template v-if="isWhole && missing.length > 0" #beside="{ grips }">
          <Tile hue="amber" :title="t(chosen ? 'legal.industries.reason.no_rules_researched' : 'legal.industries.coverage.nowhere')" :wide="12" :grips="grips">
            <p class="count"><FigureText class="big" :metric="counted(missing.length)" kind="count" /></p>
            <ul class="names"><li v-for="name in missing" :key="name"><bdi>{{ name }}</bdi></li></ul>
            <p class="says says--last">{{ t('legal.industries.coverage.note') }}</p>
          </Tile>
        </template>
        <template v-if="isWhole && !chosen && lawless.length > 0" #default><Tile :title="t('legal.industries.coverage.lawless')">
          <p class="count count--less"><FigureText class="big" :metric="counted(lawless.length)" kind="count" /></p>
          <DotCount :count="lawless.length" :of="meta.total" :lines="2" />
          <p class="lawless"><bdi>{{ formatList(lawless, locale) }}</bdi></p>
        </Tile></template>
      </Gripping>
      <ListNotes :notes="[inLocale(meta, 'note', locale)]" />
    </ResourceState>
  </LegalPage>
</template>

<style scoped>
.count { margin: 0; font-size: var(--type-7); line-height: var(--leading-tight); }
.count--less { font-size: var(--type-6); }
.says { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.says--last { margin-block-start: auto; padding-block-start: var(--space-4); }
.nothing { margin: 0; font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
.names { display: grid; gap: var(--space-2); margin: var(--space-4) 0 0; padding: 0; list-style: none; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.lawless { margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
</style>
