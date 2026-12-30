<script setup>
/*
 * Which pairs of countries somebody has looked at for a treaty, and the treaties on record.
 *
 * A pair with nothing on record is one nobody has looked at. The page never says that two countries
 * have no treaty, and a treaty that is recorded and not yet in force is told apart from both.
 */
import { computed } from 'vue';
import ApprovalStep from '../../components/legal/ApprovalStep.vue';
import BarField from '../../components/frame/BarField.vue';
import CrossBorderTabs from '../../components/legal/crossBorder/CrossBorderTabs.vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NoteLine from '../../components/ui/NoteLine.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import OpeningRows from '../../components/legal/OpeningRows.vue';
import ResourceState from '../../components/ResourceState.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import Tile from '../../components/layout/Tile.vue';
import TreatyVersions from '../../components/legal/crossBorder/TreatyVersions.vue';
import TreatyWays from '../../components/legal/crossBorder/TreatyWays.vue';
import StateBlock from '../../components/StateBlock.vue';
import UiButton from '../../components/UiButton.vue';
import UiSelect from '../../components/UiSelect.vue';
import { crossBorder as api, legalChoices } from '../../api/endpoints.js';
import { useDialog } from '../../composables/useDialog.js';
import { useCompanyResource, useLegalEntity } from '../../composables/useLegalScope.js';
import { useTreatyActs } from '../../components/legal/crossBorder/useTreatyActs.js';
import { onSignal } from '../../lib/signal.js';
import { useFilterStore } from '../../stores/filters.js';
import { useI18n } from '../../i18n/index.js';
import { useNamedRow } from '../../composables/useNamedRow.js';
import { useLegalPlaceStore } from '../../stores/legalPlaces.js';
import { useAuthStore } from '../../stores/auth.js';
import { isolateFigures } from '../../components/figureText.js';
import { counted } from '../../lib/legalRisk.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { percentText } from '../../lib/agreements.js';
import { formatList, formatNumber } from '../../lib/format.js';
import { VERSION_TONES } from '../../lib/crossBorder.js';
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
/** Neither a treaty nor a country to ask about: the page begins with the first one. */
const isFirst = computed(() => register.state.value === 'ready' && treaties.value.length === 0 && (coverage.data.value?.data ?? []).length === 0 && coverage.state.value !== 'loading');
const treaties = computed(() => register.data.value?.data ?? []);

const dialog = useDialog(() => Promise.all([register.load(), coverage.load()]));
const { opening } = dialog;
const acts = useTreatyActs(dialog);

const named = (row) => inLocale(row, 'name', locale.value);
const options = computed(() => placeOptions(countries.value, locale.value));

const ways = computed(() => coverage.data.value.data.map((row) => ({ key: row.country.id, name: named(row.country), state: row.coverage, word: t(`legal.crossBorder.treaty.state.${row.coverage}`) })));
const counts = computed(() => coverage.data.value.meta.counts);
const homeName = computed(() => { const home = countries.value.find(({ id }) => id === from.value); return home ? named(home) : null; });
const title = (treaty) => inLocale(treaty, 'title', locale.value);
/** A version somebody has to do something with before a rate of it is used: one that was checked first, because it is nearer. */
const waits = computed(() => {
    const open = treaties.value.flatMap((treaty) => treaty.versions.filter(({ state }) => ['verified', 'draft'].includes(state)).map((version) => ({ treaty, version })));

    return open.find(({ version }) => version.state === 'verified') ?? open[0] ?? null;
});
/** The rates of the treaty in force this country is bound by, one figure to a payment. */
const gives = computed(() => {
    const treaty = treaties.value.find((one) => one.countries.some(({ id }) => id === from.value) && one.versions.some(({ state }) => state === 'active'));

    return treaty ? { treaty, rates: treaty.versions.find(({ state }) => state === 'active').rates } : null;
});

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
    <template #choices>
      <BarField :label="t('legal.crossBorder.treaty.seenFrom')" for-id="treaties-from">
        <UiSelect id="treaties-from" :model-value="from ?? ''" :options="options" @update:model-value="selection.setLegalView({ jurisdiction: Number($event) })" />
      </BarField>
    </template>
    <CrossBorderTabs />

    <ResourceState v-if="from !== null && !isFirst" :resource="coverage" :rows="4">
      <LeadArea form="step" :label="t('legal.crossBorder.treaty.lead')" :metric="counted(counts.in_force)" kind="count" :finding="tn('legal.crossBorder.treaty.outOf', ways.length)">
        <TreatyWays v-if="ways.length > 0" :home="homeName" :countries="ways" />
        <template #beside="{ grips }">
          <Tile v-if="waits" v-bind="onSignal(mayWrite || mayApprove)" :title="t(`legal.crossBorder.treaty.versionState.${waits.version.state}`)" :grips="grips">
            <p class="large"><bdi>{{ waits.version.version_label }}</bdi></p>
            <p class="says"><bdi>{{ title(waits.treaty) }}</bdi></p>
            <div class="acts">
              <ApprovalStep leads v-if="waits.version.state === 'verified'" :approval="waits.version.approval" :may="waits.version.approval ? mayApprove : mayWrite" :action="t('legal.crossBorder.treaty.activate')" @ask="acts.ask(waits.treaty, waits.version)" @carry-out="acts.activate(waits.treaty, waits.version)" />
              <UiButton v-else-if="mayWrite" size="sm" variant="primary" @click="acts.verify(waits.treaty, waits.version)">{{ t('legal.crossBorder.treaty.verify') }}</UiButton>
            </div>
          </Tile>
          <Tile v-else v-bind="onSignal(counts.none_on_record > 0 && mayWrite)" :title="t('legal.crossBorder.treaty.state.none_on_record')" :grips="grips">
            <p class="count num">{{ formatNumber(counts.none_on_record, { locale }) }}</p>
            <p class="says">{{ inLocale(coverage.data.value.meta, 'note', locale) }}</p>
          </Tile>
        </template>
        <template v-if="gives && gives.rates.length > 0" #others>
          <Tile :title="title(gives.treaty)" hue="sky">
            <dl class="gives">
              <div v-for="(rate, at) in gives.rates" :key="at"><dt>{{ t(`legal.crossBorder.payment.${rate.payment_kind}`) }}</dt> <dd class="num">{{ percentText(rate.rate_percent) }}</dd></div>
            </dl>
          </Tile>
        </template>
      </LeadArea>
      <NoteLine v-if="waits" marked :notes="[inLocale(coverage.data.value.meta, 'note', locale)]" />
    </ResourceState>

    <StateBlock v-if="isFirst" state="empty" :body="t('legal.crossBorder.treaty.none')">
      <UiButton v-if="mayWrite" :loading="opening === 'treaty'" @click="acts.record()">{{ t('legal.crossBorder.treaty.record') }}</UiButton>
    </StateBlock>
    <Sheet v-else :title="t('legal.crossBorder.treaty.register')" :notes="[inLocale(register.data.value?.meta, 'note', locale)].filter(Boolean)">
      <template #acts>
        <UiButton v-if="mayWrite && treaties.length > 0" size="sm" :loading="opening === 'treaty'" @click="acts.record()">{{ t('legal.crossBorder.treaty.record') }}</UiButton>
      </template>
      <ResourceState :resource="register" :rows="3">
        <SheetPart v-if="treaties.length > 0" class="register" flush>
          <OpeningRows :rows="recorded">
            <template #default="{ row }">
              <TreatyVersions :treaty="row.treaty" :acts="acts" :may-write="mayWrite" :may-approve="mayApprove" />
              <UiButton v-if="mayWrite" size="sm" @click="acts.draft(row.treaty)">{{ t('legal.crossBorder.treaty.addVersion') }}</UiButton>
            </template>
          </OpeningRows>
        </SheetPart>
        <SheetPart v-else>
          <NothingYet :text="t('legal.crossBorder.treaty.none')">
            <UiButton v-if="mayWrite" size="sm" :loading="opening === 'treaty'" @click="acts.record()">{{ t('legal.crossBorder.treaty.record') }}</UiButton>
          </NothingYet>
        </SheetPart>
      </ResourceState>
    </Sheet>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.large { margin: 0; font-size: var(--figure-small); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.count { margin: 0; font-size: var(--figure-large); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.says { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.acts { margin-block-start: auto; padding-block-start: var(--space-3); }
.gives { display: flex; flex-wrap: wrap; gap: var(--space-3) var(--space-6); margin: 0; }
.gives dt { font-size: var(--type-1); }
.gives dd { margin: 0; font-size: var(--figure-large); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.register { --table-ground: transparent; }
</style>
