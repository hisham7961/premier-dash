<script setup>
/*
 * One product: its file in each market, what it is made of, what is said about it, its batches, and
 * what has gone wrong with it.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import DataTable from '../../components/DataTable.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageSection from '../../components/PageSection.vue';
import ProductQuantity from '../../components/legal/products/ProductQuantity.vue';
import ProductTabs from '../../components/legal/products/ProductTabs.vue';
import RecordState from '../../components/legal/RecordState.vue';
import ResourceState from '../../components/ResourceState.vue';
import SoldWithoutAFile from '../../components/legal/products/SoldWithoutAFile.vue';
import StatusChip from '../../components/StatusChip.vue';
import UiButton from '../../components/UiButton.vue';
import { productFiles as api } from '../../api/endpoints.js';
import { useCompanyResource } from '../../composables/useLegalScope.js';
import { useCaseActs } from '../../components/legal/products/useCaseActs.js';
import { useDialog } from '../../composables/useDialog.js';
import { useProductActs } from '../../components/legal/products/useProductActs.js';
import { useAuthStore } from '../../stores/auth.js';
import { useI18n } from '../../i18n/index.js';
import { isolateFigures } from '../../components/figureText.js';
import { formatDate, formatList, formatNumber } from '../../lib/format.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { daysText, daysTone, paperName, plainDecimal, severityTone, stateTone, verdictTone } from '../../lib/legalProducts.js';
import { tradeNotes } from '../../lib/productTrade.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const route = useRoute();
const id = computed(() => Number(route.params.id));

const product = useCompanyResource((signal) => api.product(id.value, signal), () => id.value);
const batches = useCompanyResource((signal) => api.batches(id.value, signal), () => id.value);
const one = computed(() => product.data.value?.data ?? null);
const stock = computed(() => batches.data.value?.data ?? null);

const dialog = useDialog(() => product.load());
const { opening } = dialog;
const acts = useProductActs(dialog, one);
const cases = useCaseActs(dialog);
const itself = computed(() => ({ id: one.value.id, name: one.value.name }));

const mayWrite = computed(() => auth.can('legal.manage_documents'));
const mayReport = computed(() => auth.can('legal.manage_obligations'));

const current = computed(() => one.value?.formulations.find((version) => version.is_current) ?? null);
const earlier = computed(() => one.value?.formulations.filter((version) => !version.is_current) ?? []);
const marketName = (jurisdictionId) => {
    const market = one.value?.files.find((file) => file.market.id === jurisdictionId)?.market;

    return market ? inLocale(market, 'name', locale.value) : '';
};

const fileColumns = computed(() => [
    { key: 'market', label: t('legal.products.market'), primary: true },
    { key: 'role', label: t('legal.products.roleLabel') },
    { key: 'entity', label: t('legal.shared.entity') },
    { key: 'status', label: t('legal.products.file.standing') },
    { key: 'next', label: t('legal.products.one.next') },
    // A figure the reader may not see has no column: why is said under the table.
    ...(one.value.trade.sales.withheld === null ? [{ key: 'sold', label: t('legal.products.trade.sold'), numeric: true, align: 'end' }] : []),
    ...(one.value.trade.stock.withheld === null ? [{ key: 'stock', label: t('legal.products.trade.stock'), numeric: true, align: 'end' }] : []),
]);
const ingredientColumns = computed(() => [
    { key: 'name', label: t('legal.products.one.ingredient'), primary: true },
    { key: 'identifier', label: t('legal.products.one.identifier'), mono: true },
    { key: 'purpose', label: t('legal.products.one.purpose') },
    { key: 'percentage', label: t('legal.products.one.shareShort'), numeric: true, align: 'end' },
]);
const claimColumns = computed(() => [
    { key: 'text', label: t('legal.products.one.claim'), primary: true, prose: true },
    { key: 'markets', label: t('legal.products.market') },
    ...(mayWrite.value ? [{ key: 'act', label: '', align: 'end' }] : []),
]);
const batchColumns = computed(() => [
    { key: 'name', label: t('legal.products.one.batch'), mono: true, primary: true },
    { key: 'expires_on', label: t('legal.products.one.expires'), nowrap: true },
    { key: 'on_hand', label: t('legal.products.one.onHand'), numeric: true, align: 'end' },
    { key: 'places', label: t('legal.products.one.places') },
    { key: 'recalls', label: t('legal.products.one.recall') },
]);

const happened = computed(() => [
    ...(one.value?.recalls ?? []).map((row) => ({
        key: `recall-${row.id}`, to: `/legal/products/recalls/${row.id}`, reference: row.reference, says: row.title,
        on: row.opened_at, chip: t(`legal.products.recalls.state.${row.state}`), tone: row.is_settled ? 'neutral' : 'danger',
    })),
    ...(one.value?.adverse_events ?? []).map((row) => ({
        key: `report-${row.id}`, to: `/legal/products/reports/${row.id}`, reference: row.reference,
        says: t(`legal.products.reports.howSerious.${row.severity}`), on: row.reported_on,
        chip: t(`legal.products.reports.state.${row.state}`), tone: row.state === 'closed' ? 'neutral' : severityTone(row.severity),
    })),
].sort((a, b) => String(b.on).localeCompare(String(a.on))));
</script>

<template>
  <LegalPage :title="one ? t('legal.products.one.titled', { name: asWritten(one.name) }) : t('legal.products.title')" :subtitle="t('legal.products.one.subtitle')">
    <template #actions>
      <router-link v-if="auth.can('products.view')" :to="`/products/${id}`" class="books">{{ t('legal.products.backToBooks') }}</router-link>
    </template>

    <ProductTabs />

    <RecordState :resource="product" :title="t('legal.products.one.missing')" :body="t('legal.products.one.missingWhy')">
      <p v-if="one.reference || one.category" class="about">
        <span v-if="one.reference">{{ t('legal.products.one.code', { code: asWritten(one.reference) }) }}</span>
        <bdi v-if="one.brand">{{ one.brand }}</bdi>
        <bdi v-if="one.category">{{ one.category }}</bdi>
      </p>

      <SoldWithoutAFile :lines="one.trade.countries" :may-open="mayWrite" @open="acts.openFile" />

      <div>
        <PageSection :title="t('legal.products.one.markets')" :framed="one.files.length > 0">
          <template v-if="mayWrite" #actions>
            <UiButton size="sm" variant="primary" :loading="opening === 'file'" @click="acts.openFile()">{{ t('legal.products.one.openFile') }}</UiButton>
          </template>
          <NothingYet v-if="one.files.length === 0" :text="t('legal.products.one.marketsNone')" />
          <DataTable v-else :columns="fileColumns" :rows="one.files" :row-to="(row) => `/legal/products/files/${row.id}`">
            <template #cell-market="{ row }">
              <router-link :to="`/legal/products/files/${row.id}`" class="record" @click.stop>{{ inLocale(row.market, 'name', locale) }}</router-link>
            </template>
            <template #cell-role="{ value }">{{ t(`legal.products.role.${value}`) }}</template>
            <template #cell-entity="{ row }"><bdi>{{ row.legal_entity }}</bdi></template>
            <template #cell-status="{ row }"><StatusChip :tone="stateTone(row.status.status)" :label="t(`legal.products.state.${row.status.status}`)" /></template>
            <template #cell-sold="{ row }"><ProductQuantity :metric="row.trade.sold" /></template>
            <template #cell-stock="{ row }"><ProductQuantity :metric="row.trade.stock" /></template>
            <template #cell-next="{ row }">
              <span v-if="!row.next_expiry" class="quiet">{{ t('app.none') }}</span>
              <div v-else>
                <StatusChip :tone="daysTone(row.next_expiry.days)" :label="daysText(row.next_expiry.days, { t, tn })" />
                <span class="paper">{{ paperName(row.next_expiry, t) }}</span>
              </div>
            </template>
          </DataTable>
        </PageSection>
        <ListNotes :notes="tradeNotes(one.trade, one.files, { t, locale })" />
      </div>

      <PageSection
        :title="t('legal.products.one.composition')"
        :subtitle="current ? isolateFigures(`${t('legal.shared.version', { v: current.version })}. ${t('legal.products.one.recordedOn', { on: formatDate(current.recorded_at, locale), who: asWritten(current.recorded_by) })}`) : null"
        :framed="current !== null"
      >
        <template v-if="mayWrite" #actions>
          <UiButton size="sm" :loading="opening === 'version'" @click="acts.recordVersion()">{{ t('legal.products.one.recordVersion') }}</UiButton>
        </template>
        <DataTable v-if="current" :columns="ingredientColumns" :rows="current.ingredients" row-key="name">
          <template #cell-percentage="{ value }">
            <span v-if="value === null" class="quiet">{{ t('legal.products.one.shareUnknown') }}</span>
            <span v-else class="num">{{ plainDecimal(value) }}%</span>
          </template>
        </DataTable>
        <NothingYet v-else :text="t('legal.products.one.compositionNone')" />
      </PageSection>
      <details v-if="earlier.length > 0" class="earlier">
        <summary>{{ t('legal.products.one.earlier') }}</summary>
        <div v-for="version in earlier" :key="version.id" class="earlier__one">
          <p class="earlier__name">{{ isolateFigures(t('legal.shared.version', { v: version.version })) }}</p>
          <p class="earlier__what">
            {{ isolateFigures(formatList(version.ingredients.map((row) => row.percentage === null ? row.name : `${asWritten(row.name)} ${plainDecimal(row.percentage)}%`), locale)) }}
          </p>
          <p v-if="version.reason" class="earlier__what">{{ version.reason }}</p>
        </div>
      </details>

      <PageSection :title="t('legal.products.one.claims')" :framed="one.claims.length > 0">
        <template v-if="mayWrite" #actions>
          <UiButton size="sm" :loading="opening === 'claim'" @click="acts.recordClaim()">{{ t('legal.products.one.recordClaim') }}</UiButton>
        </template>
        <NothingYet v-if="one.claims.length === 0" :text="t('legal.products.one.claimsNone')" />
        <DataTable v-else :columns="claimColumns" :rows="one.claims">
          <template #cell-text="{ row }">
            <span dir="auto" class="words">{{ inLocale(row, 'text', locale) }}</span>
            <span v-if="row.retired_at" class="quiet">{{ isolateFigures(t('legal.products.one.retired', { on: formatDate(row.retired_at, locale) })) }}</span>
          </template>
          <template #cell-markets="{ row }">
            <ul class="verdicts">
              <li v-for="market in row.markets" :key="market.file_id">
                <span>{{ marketName(market.jurisdiction_id) }}</span>
                <StatusChip :tone="verdictTone(market.verdict)" :label="t(`legal.products.file.verdict.${market.verdict}`)" />
              </li>
            </ul>
          </template>
          <template #cell-act="{ row }">
            <UiButton v-if="!row.retired_at" size="sm" variant="ghost" @click="acts.retireClaim(row)">{{ t('legal.products.one.retire') }}</UiButton>
            <span v-else />
          </template>
        </DataTable>
      </PageSection>

      <PageSection :title="t('legal.products.one.batches')" :subtitle="stock?.batches.length ? inLocale(stock.history, 'text', locale) : null" :framed="Boolean(stock?.batches.length)">
        <ResourceState :resource="batches" :rows="3">
          <NothingYet v-if="stock.batches.length === 0" :text="inLocale(stock, 'state_text', locale)" />
          <DataTable v-else :columns="batchColumns" :rows="stock.batches">
            <template #cell-expires_on="{ value }">{{ value ? formatDate(value, locale) : t('legal.shared.notRecorded') }}</template>
            <template #cell-on_hand="{ value }">{{ formatNumber(value, { locale }) }}</template>
            <template #cell-places="{ row }">
              <span v-for="place in row.places" :key="place.location" class="place"><bdi>{{ place.location }}</bdi> <span class="num">{{ formatNumber(place.quantity, { locale }) }}</span></span>
            </template>
            <template #cell-recalls="{ row }">
              <router-link v-for="recall in row.recalls" :key="recall.id" :to="`/legal/products/recalls/${recall.id}`" class="record num">{{ recall.reference }}</router-link>
              <span v-if="row.recalls.length === 0" class="quiet">{{ t('app.none') }}</span>
            </template>
          </DataTable>
        </ResourceState>
      </PageSection>

      <PageSection :title="t('legal.products.one.history')">
        <template v-if="mayReport" #actions>
          <div class="starts">
            <UiButton size="sm" :loading="opening === 'report'" @click="cases.recordReport(itself)">{{ t('legal.products.reports.add') }}</UiButton>
            <UiButton size="sm" :loading="opening === 'recall'" @click="cases.openRecall({ product: itself })">{{ t('legal.products.recalls.add') }}</UiButton>
          </div>
        </template>
        <NothingYet v-if="happened.length === 0" :text="t('legal.products.one.historyNone')" />
        <ul v-else class="happened">
          <li v-for="row in happened" :key="row.key">
            <router-link :to="row.to" class="happened__row">
              <span class="happened__ref"><bdi>{{ row.reference }}</bdi></span>
              <span class="happened__says" dir="auto">{{ row.says }}</span>
              <span class="quiet figures">{{ formatDate(row.on, locale) }}</span>
              <StatusChip :tone="row.tone" :label="row.chip" />
            </router-link>
          </li>
        </ul>
      </PageSection>
    </RecordState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.books { color: var(--brand-ink); font-size: var(--type-1); font-weight: 500; text-decoration-line: underline; }
.books:hover { text-decoration: underline; }
.about { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: 0; font-size: var(--type-1); color: var(--text-muted); }
.record { color: var(--text); font-weight: 500; text-decoration: none; }
.record:hover { color: var(--brand-ink); text-decoration: underline; }
.quiet { font-size: var(--type-1); color: var(--text-muted); }
.paper { display: block; margin-block-start: var(--space-1); font-size: var(--type-0); color: var(--text-muted); }
.words { display: block; }
.verdicts { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.verdicts li { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); font-size: var(--type-1); }
.place { display: block; font-size: var(--type-1); }
.earlier { font-size: var(--type-1); color: var(--text-muted); }
.earlier summary { cursor: pointer; font-weight: 500; }
.earlier__one { padding: var(--space-3) 0; border-block-end: 1px solid var(--border); }
.earlier__one:last-child { border-block-end: 0; }
.earlier__name { margin: 0; font-weight: 500; color: var(--text); }
.earlier__what { margin: var(--space-1) 0 0; line-height: var(--leading-body); }
.starts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.happened {
    margin: 0;
    padding: 0;
    list-style: none;
    background: var(--surface);
    border-radius: var(--radius-lg);
    overflow: hidden;
}
.happened li + li { border-block-start: 1px solid var(--border); }
.happened__row {
    display: grid;
    grid-template-columns: 8rem minmax(0, 1fr) auto auto;
    align-items: center;
    gap: var(--space-1) var(--space-4);
    padding: var(--space-3) var(--space-4);
    color: var(--text);
    text-decoration: none;
}
.happened__row:hover { background: var(--surface-sunken); }
.happened__ref { font-size: var(--type-1); font-weight: 500; }
.happened__says { font-size: var(--type-1); }
@media (max-width: 640px) {
    .happened__row { grid-template-columns: minmax(0, 1fr) auto; }
    .happened__says { grid-column: 1 / -1; order: 1; }
    .happened__row > .quiet { order: 2; }
}
</style>
