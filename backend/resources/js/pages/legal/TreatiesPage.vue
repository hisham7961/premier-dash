<script setup>
/*
 * Which pairs of countries somebody has looked at for a treaty, and the treaties on record.
 *
 * A pair with nothing on record is one nobody has looked at. The page never says that two countries
 * have no treaty, and a treaty that is recorded and not yet in force is told apart from both.
 */
import { computed } from 'vue';
import CrossBorderTabs from '../../components/legal/crossBorder/CrossBorderTabs.vue';
import FilterBar from '../../components/legal/FilterBar.vue';
import FindingRows from '../../components/legal/FindingRows.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import OpeningRows from '../../components/legal/OpeningRows.vue';
import PageSection from '../../components/PageSection.vue';
import ResourceState from '../../components/ResourceState.vue';
import TreatyVersions from '../../components/legal/crossBorder/TreatyVersions.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiSelect from '../../components/UiSelect.vue';
import { crossBorder as api, legalChoices } from '../../api/endpoints.js';
import { useDialog } from '../../composables/useDialog.js';
import { useCompanyResource, useLegalEntity } from '../../composables/useLegalScope.js';
import { useTreatyActs } from '../../components/legal/crossBorder/useTreatyActs.js';
import { useFilterStore } from '../../stores/filters.js';
import { useI18n } from '../../i18n/index.js';
import { useNamedRow } from '../../composables/useNamedRow.js';
import { useLegalPlaceStore } from '../../stores/legalPlaces.js';
import { useAuthStore } from '../../stores/auth.js';
import { isolateFigures } from '../../components/figureText.js';
import { counted } from '../../lib/legalRisk.js';
import { formatList } from '../../lib/format.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { COVERAGE_TONES, VERSION_TONES } from '../../lib/crossBorder.js';
import { placeOptions } from '../../lib/legalPlaces.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const mayWrite = computed(() => auth.can('legal.manage_jurisdictions'));
const mayApprove = computed(() => auth.can('legal.approve_rules'));

const places = useCompanyResource((signal) => legalChoices.places(signal));
const countries = computed(() => (places.data.value?.data ?? []).filter((place) => place.level === 'country'));

/* An entity can sit in a part of a country, and a treaty binds the whole of it. */
const { entity } = useLegalEntity();
const home = computed(() => countries.value.find((place) => place.country_code === entity.value?.jurisdiction?.country_code)?.id ?? null);
const selection = useFilterStore();
const directory = useLegalPlaceStore();
directory.ensure();
const from = computed(() => directory.countryOf(selection.jurisdiction)?.id ?? home.value);

const coverage = useCompanyResource((signal) => (from.value === null ? null : api.treatyCoverage({ jurisdiction_id: from.value }, signal)), () => from.value);
const register = useCompanyResource((signal) => api.treaties({}, signal));
const treaties = computed(() => register.data.value?.data ?? []);

const dialog = useDialog(() => Promise.all([register.load(), coverage.load()]));
const { opening } = dialog;
const acts = useTreatyActs(dialog);

const named = (row) => inLocale(row, 'name', locale.value);
const options = computed(() => placeOptions(countries.value, locale.value));

const pairs = computed(() => coverage.data.value.data.map((row) => ({
    key: row.country.id,
    name: named(row.country),
    state: t(`legal.crossBorder.treaty.state.${row.coverage}`),
    tone: COVERAGE_TONES[row.coverage],
    says: formatList(row.treaties.map((one) => asWritten(inLocale(one, 'title', locale.value))), locale.value),
})));
/** The treaty a search or a link was about stands open. */
const { named: followed } = useNamedRow('treaty', () => treaties.value.map(({ id }) => `treaty:${id}`));
const recorded = computed(() => treaties.value.map((treaty) => {
    // The version that counts is the one in force, or else the one nearest to it.
    const version = treaty.versions.find((one) => one.state === 'active') ?? treaty.versions[0] ?? null;

    return {
        key: treaty.id,
        id: `treaty:${treaty.id}`,
        open: followed.value === `treaty:${treaty.id}`,
        treaty,
        name: inLocale(treaty, 'title', locale.value),
        about: formatList(treaty.countries.map((country) => asWritten(named(country))), locale.value),
        state: version && t(`legal.crossBorder.treaty.versionState.${version.state}`),
        tone: version && VERSION_TONES[version.state],
    };
}));
</script>

<template>
  <LegalPage :title="t('legal.crossBorder.title')" :subtitle="t('legal.crossBorder.subtitle')">
    <CrossBorderTabs />

    <FilterBar>
      <UiField :label="t('legal.crossBorder.treaty.seenFrom')" for-id="treaties-from">
        <UiSelect id="treaties-from" :model-value="from ?? ''" :options="options" @update:model-value="selection.setLegalView({ jurisdiction: Number($event) })" />
      </UiField>
    </FilterBar>

    <ResourceState v-if="from !== null" :resource="coverage" :rows="4">
      <LeadFigure :label="t('legal.crossBorder.treaty.lead')" :metric="counted(coverage.data.value.meta.counts.in_force)" kind="count">
        <p class="scope">{{ isolateFigures(tn('legal.crossBorder.treaty.outOf', pairs.length)) }}</p>
        <p class="scope">{{ inLocale(coverage.data.value.meta, 'note', locale) }}</p>
      </LeadFigure>
      <PageSection v-if="pairs.length > 0" :title="t('legal.crossBorder.treaty.coverage')">
        <FindingRows :rows="pairs" />
      </PageSection>
    </ResourceState>

    <PageSection :title="t('legal.crossBorder.treaty.register')" :subtitle="inLocale(register.data.value?.meta, 'note', locale)">
      <template #actions>
        <UiButton v-if="mayWrite && treaties.length > 0" size="sm" :loading="opening === 'treaty'" @click="acts.record()">{{ t('legal.crossBorder.treaty.record') }}</UiButton>
      </template>
      <ResourceState :resource="register" :rows="3">
        <OpeningRows v-if="treaties.length > 0" :rows="recorded">
          <template #default="{ row }">
            <TreatyVersions :treaty="row.treaty" :acts="acts" :may-write="mayWrite" :may-approve="mayApprove" />
            <UiButton v-if="mayWrite" size="sm" @click="acts.draft(row.treaty)">{{ t('legal.crossBorder.treaty.addVersion') }}</UiButton>
          </template>
        </OpeningRows>
        <NothingYet v-else :text="t('legal.crossBorder.treaty.none')">
          <UiButton v-if="mayWrite" size="sm" :loading="opening === 'treaty'" @click="acts.record()">{{ t('legal.crossBorder.treaty.record') }}</UiButton>
        </NothingYet>
      </ResourceState>
    </PageSection>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.scope { margin: 0 0 var(--space-2); }
</style>
