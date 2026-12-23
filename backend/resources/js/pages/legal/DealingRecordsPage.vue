<script setup>
/*
 * The documents or payments one line of the entity's dealings was added up from.
 *
 * A list adds nothing up, so it is of every set of books behind the entity that the reader holds,
 * in the currency each record is in.
 */
import { computed } from 'vue';
import DataTable from '../../components/DataTable.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import MoneyText from '../../components/MoneyText.vue';
import ResourceState from '../../components/ResourceState.vue';
import TablePager from '../../components/TablePager.vue';
import { crossBorder as api } from '../../api/endpoints.js';
import { useEntityResource, useFilingPeriod, useLegalEntity } from '../../composables/useLegalScope.js';
import { useListQuery } from '../../composables/useListQuery.js';
import { useI18n } from '../../i18n/index.js';
import { saidIn } from '../../lib/bilingual.js';
import { ofItsBooks, withoutBooks } from '../../lib/crossBorder.js';
import { titleOf } from '../../lib/dealings.js';
import { formatDate, formatList } from '../../lib/format.js';
import { unavailableText } from '../../lib/metric.js';

const { t, tn, locale } = useI18n();

const { entityId } = useLegalEntity();
const { period } = useFilingPeriod();
const { query, params, setPage, setPerPage } = useListQuery({
    defaults: { of: 'sales', side: null, country: null, state: null, customer: null, other: null, company: null },
    onChange: () => records.load(),
});
const records = useEntityResource(
    (entity, signal) => api.dealingRecords(entity, { ...params(), from: period.value.from, to: period.value.to }, signal),
    () => period.value.key,
);

const meta = computed(() => records.data.value?.meta ?? null);
const rows = computed(() => (records.data.value?.data ?? []).map((row) => ({ ...row, key: `${row.what}-${row.id}` })));
const title = computed(() => titleOf(query, meta.value?.entity, { t, tn, locale: locale.value }));

/* Which company it was is worth a column only where the page shows more than one. */
const several = computed(() => new Set(rows.value.map(({ company }) => company.id)).size > 1);
const columns = computed(() => [
    { key: 'name', label: t(`legal.crossBorder.dealing.${query.of === 'payments' ? 'payment' : 'document'}`), primary: true },
    { key: 'on', label: t('legal.shared.date'), nowrap: true },
    ...(meta.value?.names_withheld || query.of === 'own_entities' ? [] : [{ key: 'party', label: t('legal.crossBorder.supply.party') }]),
    ...(several.value ? [{ key: 'company', label: t('legal.shared.company') }] : []),
    { key: 'amount', label: t(`legal.crossBorder.dealing.${query.of === 'payments' ? 'amount' : 'beforeTax'}`), numeric: true, nowrap: true },
]);

/** The state and the country of the other party, without whichever the page is titled by. */
const whereOf = (row) => formatList([query.state ? null : row.state, row.country && !query.country ? saidIn(row.country, locale.value) : null], locale.value);

const bookless = computed(() => withoutBooks(meta.value));
const notes = computed(() => [
    bookless.value ? null : ofItsBooks(meta.value, { t, locale: locale.value }),
    meta.value?.names_withheld && query.of !== 'own_entities' ? t('legal.shared.namesWithheld') : null,
].filter(Boolean));
</script>

<template>
  <LegalPage :title="title" :subtitle="t(`legal.crossBorder.dealing.from.${query.of}`)" entity period>
    <ResourceState :resource="records" :rows="6">
      <div class="framed">
        <DataTable :columns="columns" :rows="rows" row-key="key" :empty-text="bookless ? unavailableText(bookless, t, locale) : t('legal.crossBorder.dealing.noRecords')">
          <template #cell-name="{ row }">
            <router-link v-if="row.what === 'document'" :to="{ path: `/legal/cross-border/documents/${row.id}`, query: { entity: entityId } }" class="record"><bdi>{{ row.name }}</bdi></router-link>
            <bdi v-else class="record">{{ row.name }}</bdi>
            <span v-if="row.reference" class="under"><bdi>{{ row.reference }}</bdi></span>
            <span v-if="row.reverses" class="under">{{ t('legal.crossBorder.party.reverses') }}</span>
          </template>
          <template #cell-on="{ row }">{{ formatDate(row.on, locale) }}</template>
          <template #cell-party="{ row }">
            <bdi>{{ row.party ?? t('legal.shared.notRecorded') }}</bdi>
            <span v-if="whereOf(row)" class="under">{{ whereOf(row) }}</span>
            <span v-if="row.customer && !query.customer" class="under">{{ t(`legal.crossBorder.dealing.customer.${row.customer}`) }}</span>
          </template>
          <template #cell-company="{ row }"><bdi>{{ row.company.name }}</bdi></template>
          <template #cell-amount="{ row }"><MoneyText :metric="row.amount" /></template>
        </DataTable>
      </div>
      <TablePager v-if="meta.total > 0" :meta="meta" @page="setPage" @per-page="setPerPage" />
      <ListNotes :notes="notes" />
    </ResourceState>
  </LegalPage>
</template>

<style scoped>
.record { color: var(--text); font-weight: 600; text-decoration: none; }
a.record:hover { color: var(--brand-ink); text-decoration: underline; }
.under { display: block; font-size: 12.5px; line-height: 1.6; color: var(--text-muted); }
@media (min-width: 641px) {
    .framed {
        overflow: hidden;
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: var(--radius-lg);
    }
}
</style>
