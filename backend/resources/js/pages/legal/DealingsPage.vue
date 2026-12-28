<script setup>
/*
 * Which countries this entity sold to, was paid from and paid into, what it did with the owner's
 * other legal entities, and beneath that what it sold and bought over the same days.
 *
 * It leads with sales abroad. A customer with no country in Odoo may be anywhere, so where there is
 * one the figure is a span; and a payment nobody entered in Odoo is not in Odoo, so what was paid is
 * at least what is shown. Sales are cut once more by whom they went to and by state, with whoever Odoo
 * says too little about in a column or a line of their own. Every line opens the documents it was
 * added up from.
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
import WhatIsTraded from '../../components/legal/crossBorder/WhatIsTraded.vue';
import { crossBorder as api } from '../../api/endpoints.js';
import { useEntityResource, useFilingPeriod } from '../../composables/useLegalScope.js';
import { useListQuery } from '../../composables/useListQuery.js';
import { useI18n } from '../../i18n/index.js';
import { isolateFigures } from '../../components/figureText.js';
import { CUSTOMERS, MOVEMENTS, countedIn, linkBehind, missingAmounts, partsClosed, partsOpen, stripOf } from '../../lib/dealings.js';
import { formatDateRange } from '../../lib/format.js';
import { inLocale, saidIn } from '../../lib/bilingual.js';
import { unavailableText } from '../../lib/metric.js';

const { t, tn, locale } = useI18n();
const say = computed(() => ({ t, tn, locale: locale.value }));

const { period } = useFilingPeriod();
const { query, setFilter } = useListQuery({ defaults: { company: null }, onChange: () => dealings.load() });
const dealings = useEntityResource(
    (entity, signal) => api.dealings(entity, { from: period.value.from, to: period.value.to, company: query.company ?? undefined }, signal),
    () => period.value.key,
);

/* What it traded is asked for beside this, and not where this was refused: one refusal is said once. */
const isAsked = computed(() => ['idle', 'loading', 'ready'].includes(dealings.state.value));

const data = computed(() => dealings.data.value?.data ?? null);
const meta = computed(() => dealings.data.value?.meta ?? null);
const parts = computed(() => data.value?.parts ?? {});
const open = computed(() => partsOpen(parts.value));
const home = computed(() => saidIn(data.value?.home, locale.value));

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

/* The same sales once more: whom they went to in each country, and the state on the address. */
const sold = computed(() => (parts.value.sales?.is_open && !parts.value.sales.why ? parts.value.sales : null));
const soldTo = computed(() => countries.value.filter(({ sales }) => sales).map((row) => ({ ...row, ...row.sales.customers })));
const customerColumns = computed(() => [
    { key: 'country', label: t('legal.shared.country'), primary: true },
    ...CUSTOMERS.map((key) => ({ key, label: t(`legal.crossBorder.dealing.customers.${key}`), numeric: true, sentence: true })),
]);
const everywhere = computed(() => (soldTo.value.length > 1 ? { isEverywhere: true, ...sold.value.customers } : null));
const soldToNotes = computed(() => {
    const unknown = sold.value?.customers.not_known;

    return unknown ? [tn('legal.crossBorder.dealing.unknownCustomers', unknown.documents)] : [];
});

const states = computed(() => (data.value?.states.rows ?? []).map((row) => ({ ...row, id: `${row.country.code} ${row.state ?? ''}` })));
const stateColumns = computed(() => [
    { key: 'state', label: t('legal.crossBorder.dealing.state'), primary: true },
    { key: 'sales', label: t('legal.crossBorder.dealing.sales'), numeric: true, sentence: true },
]);

const behind = (part, row, customer) => linkBehind(part, row, query.company, customer);
const counted = (part, cell) => isolateFigures(countedIn(part, cell, say.value));

const notes = computed(() => {
    const unsorted = ['received', 'paid'].reduce((sum, part) => sum + (parts.value[part]?.unsorted ?? 0), 0);

    return [
        // How a country was found, where one was: a company that is not on Odoo has no contacts there.
        columns.value.length > 1 ? inLocale(meta.value, 'note', locale.value) : null,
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
        <p v-if="!leading.why" class="scope">{{ inLocale(leading, 'source', locale) }}</p>
        <p v-if="!leading.why && leading.abroad.because && leading.abroad.at_least" class="scope">{{ saidIn(leading.abroad.because, locale) }}</p>
      </LeadFigure>

      <FigureStrip v-if="figures.length > 0" :figures="figures" />

      <PageSection v-if="columns.length > 1" :title="t('legal.crossBorder.dealing.byCountry')" :framed="countries.length > 0">
        <DataTable v-if="countries.length > 0" :columns="columns" :rows="countries">
          <template #cell-country="{ row }">
            <bdi class="record">{{ row.country ? saidIn(row.country, locale) : t('legal.crossBorder.dealing.noCountry') }}</bdi>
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

      <template v-if="soldTo.length > 0">
        <PageSection :title="t('legal.crossBorder.dealing.toWhom')" :subtitle="t('legal.crossBorder.dealing.toWhomNote')" framed>
          <DataTable :columns="customerColumns" :rows="soldTo" :totals="everywhere" :totals-label="t('legal.crossBorder.dealing.everywhere')">
            <template #cell-country="{ row }">
              <bdi class="record">{{ row.country ? saidIn(row.country, locale) : t('legal.crossBorder.dealing.noCountry') }}</bdi>
            </template>
            <template v-for="who in CUSTOMERS" :key="who" #[`cell-${who}`]="{ row }">
              <template v-if="row[who]">
                <FigureValue :metric="row[who].amount" />
                <router-link :to="behind('sales', row, who)" class="behind">{{ counted('sales', row[who]) }}</router-link>
              </template>
              <span v-else class="under">{{ t('legal.crossBorder.dealing.none') }}</span>
            </template>
          </DataTable>
          <ListNotes :notes="soldToNotes" />
        </PageSection>

        <PageSection :title="t('legal.crossBorder.dealing.byState')" :subtitle="t('legal.crossBorder.dealing.byStateNote')" :framed="states.length > 0">
          <DataTable v-if="states.length > 0" :columns="stateColumns" :rows="states">
            <template #cell-state="{ row }">
              <bdi class="record">{{ row.state ?? t('legal.crossBorder.dealing.noState') }}</bdi>
              <span class="under">{{ saidIn(row.country, locale) }}</span>
            </template>
            <template #cell-sales="{ row }">
              <FigureValue :metric="row.amount" />
              <router-link :to="behind('sales', row)" class="behind">{{ counted('sales', row) }}</router-link>
            </template>
          </DataTable>
          <NothingYet v-else :text="data.states.why ? unavailableText(data.states.why, t, locale) : t('legal.crossBorder.dealing.noStates')" />
        </PageSection>
      </template>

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

    <WhatIsTraded v-if="isAsked" :company="query.company" />
  </LegalPage>
</template>

<style scoped>
.scope { margin: 0 0 var(--space-2); }
.filters { margin-block-end: var(--space-3); }
.record { color: var(--text); font-weight: 500; }
.under { display: block; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
.behind { display: block; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); text-decoration: underline; text-underline-offset: 2px; }
.behind:hover { color: var(--brand-ink); }
.more { font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
</style>
