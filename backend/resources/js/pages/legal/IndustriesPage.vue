<script setup>
/*
 * What a business does, where, and what each activity brings with it.
 *
 * It leads with the activities themselves, each as one line of two halves, and with how many requirements they bring: an
 * activity nobody has confirmed is one no rule has read, so the one to confirm stands beside them on the signal. Under them a
 * piece for each country the business answers to, with what is asked of it there.
 */
import { computed } from 'vue';
import ActivityRows from '../../components/legal/industries/ActivityRows.vue';
import DatedRecords from '../../components/legal/DatedRecords.vue';
import DotCount from '../../components/layout/DotCount.vue';
import FigureText from '../../components/ui/FigureText.vue';
import Gripping from '../../components/layout/Gripping.vue';
import IndustryTabs from '../../components/legal/industries/IndustryTabs.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import PlaceAsks from '../../components/legal/industries/PlaceAsks.vue';
import ResourceState from '../../components/ResourceState.vue';
import SeeToFirst from '../../components/legal/products/SeeToFirst.vue';
import Tile from '../../components/layout/Tile.vue';
import TileGrid from '../../components/layout/TileGrid.vue';
import UiButton from '../../components/UiButton.vue';
import { industries as api } from '../../api/endpoints.js';
import { useDialog } from '../../composables/useDialog.js';
import { useEntityResource, useLegalEntity, useLegalView } from '../../composables/useLegalScope.js';
import { useIndustryActs } from '../../components/legal/industries/useIndustryActs.js';
import { useI18n } from '../../i18n/index.js';
import { useAuthStore } from '../../stores/auth.js';
import { isolateFigures } from '../../components/figureText.js';
import { counted } from '../../lib/legalRisk.js';
import { countryName } from '../../lib/countries.js';
import { formatList } from '../../lib/format.js';
import { periodText } from '../../lib/records.js';
import { inLocale } from '../../lib/bilingual.js';
import { activityNames, requirementCounts } from '../../lib/legalIndustries.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const mayWrite = computed(() => auth.can('legal.manage_entities'));

const { entityId } = useLegalEntity();
const { view, viewed } = useLegalView(['place', 'activity', 'day']);
const resource = useEntityResource((entity, signal) => api.scope(entity, view.value, signal), () => JSON.stringify(view.value));
const scope = computed(() => resource.data.value?.data ?? null);
const listed = computed(() => resource.data.value?.meta.activities ?? []);

const dialog = useDialog(() => resource.load());
const acts = useIndustryActs(dialog, entityId, listed);

const counts = computed(() => requirementCounts(scope.value?.requirements));
const standing = (which) => scope.value.activities.filter((one) => one.standing === which).length;

/** What is asked of it, each with its own dots: the first is on the piece that leads. */
const asked = computed(() => [
    { key: 'open', label: t('legal.industries.open'), count: counts.value.unknown, hue: 'amber' },
    { key: 'regardless', label: t('legal.industries.regardless'), count: counts.value.regardless, hue: 'sky' },
    { key: 'exempt', label: t('legal.industries.letOff'), count: counts.value.exempt, hue: 'chalk' },
]);

/** The activities nobody has confirmed, each with the first of its records that waits. */
const waiting = computed(() => scope.value.activities.filter((one) => one.standing === 'not_confirmed').map((one) => ({
    ...one,
    record: [...one.licensed, ...one.actual].find((fact) => !fact.is_confirmed) ?? null,
})));
const unlicensed = computed(() => scope.value.activities.filter((one) => one.standing === 'no_licence_on_record'));
const nameOf = (one) => inLocale(one, 'label', locale.value);
const saidOf = ({ record }) => [
    t(record.kind === 'licensed_activity' ? 'legal.industries.licences' : 'legal.industries.practice'),
    periodText(record, { t, locale: locale.value }),
].join(' · ');

const readFrom = computed(() => t('legal.industries.readFrom', {
    activities: tn('legal.industries.activitiesRead', scope.value.activities.length - standing('not_confirmed')),
    places: tn('legal.industries.placesRead', scope.value.jurisdictions.length),
}));

const known = computed(() => scope.value.activities.filter((one) => one.code !== null));
const noneBrought = computed(() => !scope.value.requirements.some((row) => row.group === 'brought_by_activity'));
const noneRegardless = computed(() => !scope.value.requirements.some((row) => row.group === 'regardless'));
/** A country for each of its pieces, the one that asks for most first. A requirement of a country the answer does not list keeps its own. */
const places = computed(() => {
    const listedHere = new Map(scope.value.jurisdictions.map((place) => [place.id, { place, requirements: [] }]));
    for (const row of scope.value.requirements) {
        if (!listedHere.has(row.jurisdiction_id)) listedHere.set(row.jurisdiction_id, { place: { ...row.jurisdiction, id: row.jurisdiction_id, reached_through: row.reached_through, rules_for_everybody: 0 }, requirements: [] });
        listedHere.get(row.jurisdiction_id).requirements.push(row);
    }

    return [...listedHere.values()].sort((a, b) => b.requirements.length - a.requirements.length);
});
/** Of twelve: two beside each other, and an odd last one, or a lone one, has its row. One that asks nothing is one low row. */
const asking = computed(() => places.value.filter(({ requirements }) => requirements.length > 0).length);
const wideOf = (at) => (at >= asking.value || (at === asking.value - 1 && at % 2 === 0) ? 12 : 6);

/** The countries nobody holds anything for come first: no page lists them. */
const markets = computed(() => scope.value.markets.toSorted((a, b) => (a.jurisdiction_id !== null) - (b.jurisdiction_id !== null)).map((fact) => ({
    ...fact,
    says: `${countryName(fact.value.country, locale.value)}: ${t(`legal.industries.reached.${fact.kind}`)}`,
    // It stands in no list of places, so this row is where a reader is told.
    note: fact.jurisdiction_id === null ? t('legal.industries.nothingHeld') : fact.source_note,
})));

/** Why a group of what is asked holds nothing: nothing in this view, or nothing at all. */
const noneOf = (group) => t(viewed.value ? 'legal.view.nothing' : `legal.industries.groupEmpty.${group}`);

/** What holds for the whole page, once. */
const notes = computed(() => [
    t('legal.industries.askedNote'),
    inLocale(resource.data.value.meta, 'note', locale.value),
    noneRegardless.value && noneOf('regardless'),
    dashboardOnly.value.length > 0 && tn('legal.industries.dashboardOnly', dashboardOnly.value.length, { activities: activityNames(dashboardOnly.value.map((one) => one.code), dashboardOnly.value, locale.value) }),
].filter(Boolean));
const dashboardOnly = computed(() => scope.value.dashboard.only_on_the_dashboard);
</script>

<template>
  <LegalPage :title="t('legal.industries.title')" :subtitle="t('legal.industries.subtitle')" entity :follows="['place', 'activity', 'day']">
    <IndustryTabs />

    <ResourceState :resource="resource" :rows="6">
      <Gripping form="step" :wide="8">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="t('legal.industries.brought')" :wide="12" :grips="grips">
            <p class="count"><FigureText class="big" :metric="counted(counts.brought)" kind="count" /></p>
            <p class="says">{{ isolateFigures(readFrom) }}</p>
            <ActivityRows v-if="scope.activities.length > 0" class="rows" :scope="scope" :topics="resource.data.value.meta.topics" :may-write="mayWrite" @record="acts.activity" @confirm="acts.confirm" @end="acts.end" />
            <template v-else>
              <h3 class="nothing">{{ t(viewed ? 'legal.view.nothing' : 'legal.industries.doesNothing') }}</h3>
            </template>
            <p v-if="noneBrought" class="says">{{ noneOf('brought_by_activity') }}</p>
            <div v-if="mayWrite && scope.activities.length > 0" class="acts"><UiButton size="sm" @click="acts.activity()">{{ t('legal.industries.record') }}</UiButton></div>
          </Tile>
        </template>
        <template #beside="{ grips }">
          <Tile v-if="waiting.length > 0" rank="signal" :title="t('legal.industries.toConfirm')" :wide="12" :grips="grips">
            <p class="count"><FigureText class="big" :metric="counted(waiting.length)" kind="count" /></p>
            <p class="says">{{ t('legal.industries.doesNote') }}</p>
            <ul class="waits">
              <li v-for="one in waiting" :key="one.code ?? one.label">
                <span><b><bdi>{{ nameOf(one) }}</bdi></b><span v-if="one.record">{{ isolateFigures(saidOf(one)) }}</span></span>
                <UiButton v-if="mayWrite && one.record" size="sm" @click="acts.confirm(one.record)">{{ t('legal.shared.confirm') }}</UiButton>
              </li>
            </ul>
            <div v-if="unlicensed.length > 0" class="also">
              <h3>{{ t('legal.industries.unlicensed') }} <b class="num">{{ counted(unlicensed.length).value }}</b></h3>
              <p><bdi>{{ formatList(unlicensed.map(nameOf), locale) }}</bdi></p>
            </div>
          </Tile>
          <Tile v-else-if="unlicensed.length > 0" hue="amber" :title="t('legal.industries.unlicensed')" :wide="12" :grips="grips">
            <p class="count"><FigureText class="big" :metric="counted(unlicensed.length)" kind="count" /></p>
            <p class="names"><bdi>{{ formatList(unlicensed.map(nameOf), locale) }}</bdi></p>
            <p class="says">{{ t('legal.industries.noLicences') }}</p>
          </Tile>
          <Tile v-else-if="mayWrite && scope.activities.length === 0" rank="signal" :title="t('legal.industries.does')" :wide="12" :grips="grips">
            <p class="says">{{ t('legal.industries.doesNote') }}</p>
            <div class="acts"><UiButton variant="primary" @click="acts.activity()">{{ t('legal.industries.record') }}</UiButton></div>
          </Tile>
          <Tile v-else :title="t('legal.industries.does')" :wide="12" :grips="grips"><p class="says">{{ t('legal.industries.doesNote') }}</p></Tile>
        </template>
        <Tile :title="t('legal.industries.asked')">
          <ul class="asked">
            <li v-for="one in asked" :key="one.key">
              <b class="num">{{ counted(one.count).value }}</b><span>{{ one.label }}</span>
              <DotCount v-if="one.count > 0" :count="one.count" :lines="2" :hue="one.hue" />
            </li>
          </ul>
        </Tile>
      </Gripping>

      <TileGrid>
        <PlaceAsks v-for="({ place, requirements }, at) in places" :key="place.id" :place="place" :requirements="requirements" :known="known" :activities="listed" :wide="wideOf(at)" />
        <Tile :title="t('legal.industries.placeRecords')" :wide="12">
          <template v-if="mayWrite" #acts><UiButton size="sm" variant="secondary" @click="acts.place()">{{ t('legal.industries.recordPlace') }}</UiButton></template>
          <p class="says">{{ t('legal.industries.placesNote') }}</p>
          <DatedRecords v-if="markets.length > 0" :records="markets" :may-write="mayWrite" @confirm="acts.confirm" @end="acts.end" />
          <p v-else class="says">{{ t('legal.industries.noPlaces') }}</p>
        </Tile>
      </TileGrid>

      <ListNotes :notes="notes" />
    </ResourceState>

    <SeeToFirst :entity-id="entityId">
      <template #actions><router-link to="/legal/products" class="all">{{ t('legal.products.title') }}</router-link></template>
    </SeeToFirst>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.count { margin: 0; font-size: var(--type-7); line-height: var(--leading-tight); }
.says { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.rows { margin-block-start: var(--space-5); }
.nothing { margin: var(--space-6) 0 0; max-inline-size: 30rem; font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
.acts { margin-block-start: auto; padding-block-start: var(--space-4); }
.waits, .asked { display: grid; margin: var(--space-4) 0 0; padding: 0; list-style: none; font-size: var(--type-1); }
.waits li { display: flex; align-items: center; justify-content: space-between; gap: var(--space-3); padding-block: var(--space-2); }
.waits b { display: block; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.asked { gap: var(--space-4); margin: 0; }
.asked li { display: grid; grid-template-columns: 2.2ch minmax(0, 1fr); align-items: baseline; gap: var(--space-1) var(--space-3); }
.asked b { font-size: var(--type-4); font-weight: var(--weight-figure); }
.asked li > :last-child:not(span) { grid-column: 2; }
.also { margin-block-start: auto; padding-block-start: var(--space-4); }
.also h3 { margin: 0; font-size: var(--type-1); font-weight: var(--weight-word); }
.also h3 b { font-size: var(--type-3); font-weight: var(--weight-figure); }
.also p { margin: var(--space-1) 0 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.names { margin: var(--space-2) 0 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.all { color: var(--text); font-weight: var(--weight-word); font-size: var(--type-1); text-underline-offset: 4px; }
</style>
