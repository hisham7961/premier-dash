<script setup>
/*
 * Which countries this entity sold to, was paid from and paid into, and what it did with the owner's
 * other legal entities.
 *
 * It leads with sales abroad. A customer with no country in Odoo may be anywhere, so where there is
 * one the figure is a span; and a payment nobody entered in Odoo is not in Odoo, so what was paid is
 * at least what is shown. Every line opens the documents it was added up from.
 */
import { computed } from 'vue';
import CrossBorderTabs from '../../components/legal/crossBorder/CrossBorderTabs.vue';
import DataTable from '../../components/DataTable.vue';
import FigureStrip from '../../components/FigureStrip.vue';
import FigureValue from '../../components/FigureValue.vue';
import FilterBar from '../../components/legal/FilterBar.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageSection from '../../components/PageSection.vue';
import ResourceState from '../../components/ResourceState.vue';
import UiField from '../../components/UiField.vue';
import UiSelect from '../../components/UiSelect.vue';
import { crossBorder as api } from '../../api/endpoints.js';
import { useEntityResource, useFilingPeriod } from '../../composables/useLegalScope.js';
import { useListQuery } from '../../composables/useListQuery.js';
import { useI18n } from '../../i18n/index.js';
import { isolateFigures } from '../../components/figureText.js';
import { MOVEMENTS, linkBehind, missingAmounts, partsClosed, partsOpen, stripOf } from '../../lib/dealings.js';
import { formatDateRange } from '../../lib/format.js';
import { inLocale } from '../../lib/bilingual.js';

const { t, tn, locale } = useI18n();
const say = computed(() => ({ t, tn, locale: locale.value }));

const { period } = useFilingPeriod();
const { query, setFilter } = useListQuery({ defaults: { company: null }, onChange: () => dealings.load() });
const dealings = useEntityResource(
    (entity, signal) => api.dealings(entity, { from: period.value.from, to: period.value.to, company: query.company ?? undefined }, signal),
    () => period.value.key,
);

const data = computed(() => dealings.data.value?.data ?? null);
const meta = computed(() => dealings.data.value?.meta ?? null);
const parts = computed(() => data.value?.parts ?? {});
const open = computed(() => partsOpen(parts.value));
const home = computed(() => (data.value?.home ? inLocale(data.value.home, 'en', locale.value) : null));

/* The page's question is about whichever part of the books this reader may open first. */
const lead = computed(() => open.value.find((part) => part !== 'own_entities') ?? null);
const leading = computed(() => parts.value[lead.value]);
const leadLabel = computed(() => (home.value
    ? t(`legal.crossBorder.dealing.lead.${lead.value}`, { country: home.value })
    : t(`legal.crossBorder.dealing.leadAbroad.${lead.value}`)));

const figures = computed(() => stripOf(parts.value, lead.value, say.value));

const books = computed(() => [
    { value: '', label: t('legal.crossBorder.dealing.allBooks') },
    ...(meta.value?.companies ?? []).map((company) => ({ value: company.id, label: company.name })),
]);

const columns = computed(() => [
    { key: 'country', label: t('legal.shared.country'), primary: true },
    ...MOVEMENTS.filter((part) => open.value.includes(part) && !parts.value[part].why)
        .map((key) => ({ key, label: t(`legal.crossBorder.dealing.${key}`), numeric: true, sentence: true })),
]);
const countries = computed(() => (data.value?.countries ?? []).map((row) => ({ ...row, id: row.country?.code ?? 'none' })));
const ownColumns = computed(() => [
    { key: 'entity', label: t('legal.shared.entity'), primary: true },
    { key: 'sold', label: t('legal.crossBorder.dealing.sold'), numeric: true, sentence: true },
    { key: 'bought', label: t('legal.crossBorder.dealing.bought'), numeric: true, sentence: true },
]);
const own = computed(() => (data.value?.own_entities ?? []).map((row) => ({ ...row, id: row.entity.id })));

const behind = (part, row) => linkBehind(part, row, query.company);
const counted = (part, cell) => isolateFigures(tn(`legal.crossBorder.dealing.${['received', 'paid'].includes(part) ? 'payments' : 'documents'}`, cell.documents));

const notes = computed(() => {
    const unsorted = ['received', 'paid'].reduce((sum, part) => sum + (parts.value[part]?.unsorted ?? 0), 0);

    return [
        inLocale(meta.value, 'note', locale.value),
        unsorted > 0 ? tn('legal.crossBorder.dealing.unsorted', unsorted) : null,
        ...missingAmounts([...countries.value, ...own.value], say.value),
        partsClosed(parts.value, say.value),
    ].filter(Boolean);
});
</script>

<template>
  <LegalPage :title="t('legal.crossBorder.title')" :subtitle="t('legal.crossBorder.subtitle')" entity period>
    <CrossBorderTabs />

    <FilterBar v-if="books.length > 2" class="filters">
      <UiField :label="t('legal.crossBorder.dealing.books')" for-id="dealings-books">
        <UiSelect id="dealings-books" :model-value="query.company ?? ''" :options="books" @update:model-value="setFilter('company', $event || null)" />
      </UiField>
    </FilterBar>

    <ResourceState :resource="dealings" :rows="6">
      <NothingYet v-if="lead === null" :text="t('legal.crossBorder.dealing.closed')" />
      <LeadFigure v-else :label="leadLabel" :metric="leading.why ?? leading.abroad.amount">
        <p class="scope">{{ isolateFigures(formatDateRange(meta.from, meta.to, locale)) }}</p>
        <p class="scope">{{ inLocale(leading, 'source', locale) }}</p>
        <p v-if="!leading.why && leading.abroad.because && leading.abroad.at_least" class="scope">{{ inLocale(leading.abroad.because, 'en', locale) }}</p>
      </LeadFigure>

      <FigureStrip v-if="figures.length > 0" :figures="figures" />

      <PageSection v-if="columns.length > 1" :title="t('legal.crossBorder.dealing.byCountry')" :framed="countries.length > 0">
        <DataTable v-if="countries.length > 0" :columns="columns" :rows="countries">
          <template #cell-country="{ row }">
            <bdi class="record">{{ row.country ? inLocale(row.country, 'en', locale) : t('legal.crossBorder.dealing.noCountry') }}</bdi>
            <span v-if="row.is_home" class="under">{{ t('legal.crossBorder.dealing.home') }}</span>
          </template>
          <template v-for="part in MOVEMENTS" :key="part" #[`cell-${part}`]="{ row }">
            <template v-if="row[part]">
              <FigureValue :metric="row[part].amount" />
              <router-link :to="behind(part, row)" class="behind">{{ counted(part, row[part]) }}</router-link>
            </template>
            <span v-else class="under">{{ t('legal.crossBorder.dealing.none') }}</span>
          </template>
        </DataTable>
        <NothingYet v-else :text="t('legal.crossBorder.dealing.nothing')" />
        <ListNotes :notes="notes" />
      </PageSection>
      <ListNotes v-else-if="lead !== null" :notes="notes" />

      <PageSection v-if="open.includes('own_entities') && !parts.own_entities.why" :title="t('legal.crossBorder.dealing.withOwn')" :subtitle="inLocale(parts.own_entities, 'source', locale)" :framed="own.length > 0">
        <DataTable v-if="own.length > 0" :columns="ownColumns" :rows="own">
          <template #cell-entity="{ row }"><bdi class="record">{{ inLocale(row.entity, 'name', locale) }}</bdi></template>
          <template v-for="side in ['sold', 'bought']" :key="side" #[`cell-${side}`]="{ row }">
            <template v-if="row[side]">
              <FigureValue :metric="row[side].amount" />
              <router-link :to="behind(side, row)" class="behind">{{ counted(side, row[side]) }}</router-link>
            </template>
            <span v-else class="under">{{ t('legal.crossBorder.dealing.none') }}</span>
          </template>
        </DataTable>
        <NothingYet v-else :text="t('legal.crossBorder.dealing.noneWithOwn')">
          <router-link to="/legal/cross-border/related-parties" class="more">{{ t('legal.crossBorder.dealing.toRegister') }}</router-link>
        </NothingYet>
      </PageSection>
    </ResourceState>
  </LegalPage>
</template>

<style scoped>
.scope { margin: 0 0 6px; }
.filters { margin-block-end: 12px; }
.record { color: var(--text); font-weight: 600; }
.under { display: block; font-size: 12.5px; line-height: 1.6; color: var(--text-muted); }
.behind { display: block; font-size: 12.5px; line-height: 1.6; color: var(--text-muted); text-decoration: underline; text-underline-offset: 2px; }
.behind:hover { color: var(--brand-ink); }
.more { font-size: 13.5px; font-weight: 600; color: var(--brand-ink); }
</style>
