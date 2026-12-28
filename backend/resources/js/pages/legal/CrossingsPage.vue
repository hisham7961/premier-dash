<script setup>
/*
 * Supplies with a party in another country, and what is still to be said about each.
 *
 * It leads with how many have no direction yet. A foreign address on an invoice is not an export,
 * and most of these have nothing else on record. A company that is not on Odoo has no documents to
 * list: the lead says so, nothing stands at nought, and what it supplies is described by hand.
 */
import { computed } from 'vue';
import CrossBorderTabs from '../../components/legal/crossBorder/CrossBorderTabs.vue';
import DataTable from '../../components/DataTable.vue';
import FigureStrip from '../../components/FigureStrip.vue';
import FilterBar from '../../components/legal/FilterBar.vue';
import FindingRows from '../../components/legal/FindingRows.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import MoneyText from '../../components/MoneyText.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageSection from '../../components/PageSection.vue';
import ResourceState from '../../components/ResourceState.vue';
import SearchField from '../../components/legal/SearchField.vue';
import StatusChip from '../../components/StatusChip.vue';
import TablePager from '../../components/TablePager.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiSelect from '../../components/UiSelect.vue';
import { crossBorder as api } from '../../api/endpoints.js';
import { useDialog } from '../../composables/useDialog.js';
import { useEntityResource, useFilingPeriod, useLegalEntity } from '../../composables/useLegalScope.js';
import { useListQuery } from '../../composables/useListQuery.js';
import { useSupplyActs } from '../../components/legal/crossBorder/useSupplyActs.js';
import { useI18n } from '../../i18n/index.js';
import { useAuthStore } from '../../stores/auth.js';
import { isolateFigures } from '../../components/figureText.js';
import { counted } from '../../lib/legalRisk.js';
import { formatDate, formatDateRange } from '../../lib/format.js';
import { inLocale } from '../../lib/bilingual.js';
import { DIRECTIONS, asFigure, directionTone, missingText, ofItsBooks, routeText, withoutBooks } from '../../lib/crossBorder.js';
import { periodText } from '../../lib/records.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const mayWrite = computed(() => auth.can('legal.manage_obligations'));
const say = computed(() => ({ t, locale: locale.value }));

const { entityId } = useLegalEntity();
const { period } = useFilingPeriod();
const { query, params, setPage, setPerPage, setFilter } = useListQuery({
    defaults: { search: null, direction: null },
    onChange: () => list.load(),
});
const list = useEntityResource(
    (entity, signal) => api.crossings(entity, { ...params(), from: period.value.from, to: period.value.to }, signal),
    () => period.value.key,
);

const rows = computed(() => list.data.value?.data ?? []);
const classes = computed(() => list.data.value?.classes ?? []);
const meta = computed(() => list.data.value?.meta ?? null);
const every = computed(() => DIRECTIONS.reduce((sum, key) => sum + (meta.value?.directions[key] ?? 0), 0));
const bookless = computed(() => withoutBooks(meta.value));
/* How many there are of how many, and what is known to be missing from that. */
const scope = computed(() => {
    const covered = formatDateRange(meta.value.from, meta.value.to, locale.value);

    return bookless.value
        ? [covered, t('legal.crossBorder.supply.byHand')]
        : [tn('legal.crossBorder.supply.outOf', every.value, { period: covered }), ofItsBooks(meta.value, say.value)].filter(Boolean);
});

const dialog = useDialog(() => list.load());
const acts = useSupplyActs(dialog, entityId);

const figures = computed(() => ['export', 'import', 'domestic', 'between_other_countries'].map((key) => ({
    key, label: t(`legal.crossBorder.direction.${key}`), metric: counted(meta.value.directions[key]), kind: 'count',
    to: { path: '/legal/cross-border', query: { direction: key } },
})));

const directions = computed(() => [
    { value: '', label: t('legal.crossBorder.supply.anyDirection') },
    ...DIRECTIONS.map((value) => ({ value, label: t(`legal.crossBorder.direction.${value}`) })),
]);

const columns = computed(() => [
    { key: 'document', label: t('legal.crossBorder.supply.document'), primary: true },
    { key: 'date', label: t('legal.shared.date'), nowrap: true },
    /* What this reader may not see is said once, below, and not in every row. */
    ...(meta.value?.names_withheld ? [] : [{ key: 'party', label: t('legal.crossBorder.supply.party') }]),
    ...(meta.value?.amounts_withheld ? [] : [{ key: 'amount', label: t('legal.crossBorder.supply.amount'), numeric: true, nowrap: true }]),
    { key: 'route', label: t('legal.crossBorder.supply.route') },
    { key: 'direction', label: t('legal.crossBorder.supply.directionLabel') },
]);

const kinds = computed(() => classes.value.map((one) => ({
    key: one.id,
    name: one.title,
    about: periodText(one, say.value),
    to: { path: `/legal/cross-border/classes/${one.id}`, query: { entity: entityId.value } },
    state: t(`legal.crossBorder.direction.${one.direction}`),
    tone: directionTone(one.direction),
    says: missingText(one.missing, say.value) ?? routeText(one.countries, say.value),
})));

const notes = computed(() => [
    meta.value.same_country > 0 ? tn('legal.crossBorder.supply.sameCountry', meta.value.same_country) : null,
    meta.value.names_withheld ? t('legal.shared.namesWithheld') : null,
    meta.value.amounts_withheld ? t('legal.shared.amountsWithheld') : null,
].filter(Boolean));
</script>

<template>
  <LegalPage :title="t('legal.crossBorder.title')" :subtitle="t('legal.crossBorder.subtitle')" entity period>
    <CrossBorderTabs />

    <ResourceState :resource="list" :rows="6">
      <LeadFigure :label="t('legal.crossBorder.supply.lead')" :metric="bookless ?? counted(meta.directions.undetermined)" kind="count">
        <p v-for="line in scope" :key="line" class="scope">{{ isolateFigures(line) }}</p>
      </LeadFigure>

      <FigureStrip v-if="!bookless" :figures="figures" />

      <PageSection v-if="!bookless" :title="t('legal.crossBorder.supply.list')" :subtitle="t('legal.crossBorder.supply.listNote')">
        <FilterBar class="filters">
          <SearchField id="crossings-search" :model-value="query.search" :label="t('app.search')" :placeholder="t('legal.crossBorder.supply.search')" @update:model-value="setFilter('search', $event)" />
          <UiField :label="t('legal.crossBorder.supply.directionLabel')" for-id="crossings-direction">
            <UiSelect id="crossings-direction" :model-value="query.direction ?? ''" :options="directions" @update:model-value="setFilter('direction', $event || null)" />
          </UiField>
        </FilterBar>

        <div class="framed">
          <DataTable :columns="columns" :rows="rows" :empty-text="t('legal.crossBorder.supply.none')" :row-to="(row) => ({ path: `/legal/cross-border/documents/${row.id}`, query: { entity: entityId } })">
            <template #cell-document="{ row }">
              <router-link :to="{ path: `/legal/cross-border/documents/${row.id}`, query: { entity: entityId } }" class="record" @click.stop><bdi>{{ row.document.name }}</bdi></router-link>
              <span class="under">{{ t(`legal.crossBorder.supply.type.${row.document.type}`) }}</span>
            </template>
            <template #cell-date="{ row }">{{ formatDate(row.document.date, locale) }}</template>
            <template #cell-party="{ row }">
              <bdi v-if="row.document.counterparty">{{ row.document.counterparty }}</bdi>
              <span v-else class="under">{{ t('legal.shared.notRecorded') }}</span>
            </template>
            <template #cell-amount="{ row }"><MoneyText :metric="asFigure(row.document.amount)" /></template>
            <template #cell-route="{ row }">{{ routeText(row.countries, { t, locale }) }}</template>
            <template #cell-direction="{ row }">
              <div>
                <StatusChip :tone="directionTone(row.direction)" :label="t(`legal.crossBorder.direction.${row.direction}`)" />
                <span v-if="row.is_described && row.missing.length > 0" class="under">{{ missingText(row.missing, { t, locale }) }}</span>
              </div>
            </template>
          </DataTable>
        </div>
        <TablePager v-if="meta.total > 0" :meta="meta" @page="setPage" @per-page="setPerPage" />
        <ListNotes :notes="notes" />
      </PageSection>

      <PageSection :title="t('legal.crossBorder.supply.classes')" :subtitle="t('legal.crossBorder.supply.classesNote')">
        <template #actions>
          <UiButton v-if="mayWrite && classes.length > 0" size="sm" @click="acts.describeClass()">{{ t('legal.crossBorder.supply.describeClass') }}</UiButton>
        </template>
        <FindingRows v-if="classes.length > 0" :rows="kinds" />
        <NothingYet v-else :text="t('legal.crossBorder.supply.noClasses')">
          <UiButton v-if="mayWrite" size="sm" @click="acts.describeClass()">{{ t('legal.crossBorder.supply.describeClass') }}</UiButton>
        </NothingYet>
      </PageSection>

      <p class="note">{{ inLocale(meta, 'note', locale) }}</p>
    </ResourceState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.scope { margin: 0 0 var(--space-2); }
.filters { margin-block-end: var(--space-3); }
.record { color: var(--text); font-weight: 500; text-decoration: none; }
.record:hover { color: var(--brand-ink); text-decoration: underline; }
.under { display: block; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
.note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
@media (min-width: 641px) {
    .framed {
        overflow: hidden;
        background: var(--surface);
        border-radius: var(--radius-lg);
    }
}
</style>
