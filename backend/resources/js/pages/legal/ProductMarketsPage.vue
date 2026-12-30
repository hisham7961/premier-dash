<script setup>
/*
 * One product: where it is sold and whether anything is on file for it there.
 *
 * The places lead, each with its bar and the state of its file. What waits stands beside them: a country with no file of it on lime, where
 * the file is opened with the country already chosen; what is open against the product on coral; the papers that run out along their days.
 * Under them what it is made of, what is said about it and its batches, and in one quiet piece what nobody has recorded yet.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import DataTable from '../../components/DataTable.vue';
import HappenedRows from '../../components/legal/products/HappenedRows.vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import MadeOf from '../../components/legal/products/MadeOf.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import RecordState from '../../components/legal/RecordState.vue';
import ResourceState from '../../components/ResourceState.vue';
import SellsWhere from '../../components/legal/products/SellsWhere.vue';
import StatusChip from '../../components/StatusChip.vue';
import Tile from '../../components/layout/Tile.vue';
import TileGrid from '../../components/layout/TileGrid.vue';
import UiButton from '../../components/UiButton.vue';
import WaitsBeside from '../../components/legal/products/WaitsBeside.vue';
import { productFiles as api } from '../../api/endpoints.js';
import { useCompanyResource } from '../../composables/useLegalScope.js';
import { useCaseActs } from '../../components/legal/products/useCaseActs.js';
import { useDialog } from '../../composables/useDialog.js';
import { useProductActs } from '../../components/legal/products/useProductActs.js';
import { useAuthStore } from '../../stores/auth.js';
import { useI18n } from '../../i18n/index.js';
import { isolateFigures } from '../../components/figureText.js';
import { formatDate, formatList, formatNumber } from '../../lib/format.js';
import { asWritten, calledBy, inLocale, inOneLine } from '../../lib/bilingual.js';
import { counted } from '../../lib/legalRisk.js';
import { paperName, severityTone, verdictTone } from '../../lib/legalProducts.js';
import { soldWithout, tradeNotes } from '../../lib/productTrade.js';

const { t, locale } = useI18n();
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


/** What is told of it in the row of the way back: how the books name it. */
const told = computed(() => (one.value
    ? inOneLine([one.value.reference && t('legal.products.one.code', { code: asWritten(one.value.reference) }), one.value.brand, one.value.category].filter(Boolean), locale.value)
    : null));

const flagged = computed(() => soldWithout(one.value.trade.countries));
/** The countries it is sold to with no file at all: what this reader can put right from here. */
const missing = computed(() => (mayWrite.value ? flagged.value.filter(({ flag }) => flag === 'no_file') : []));
const inForce = computed(() => one.value.files.filter(({ status }) => status.permits_marketing).length);
const countries = computed(() => new Set(one.value.trade.countries.filter(({ country }) => country).map(({ country }) => country.code)).size);
/** Where it is sold with nothing in force; where there is no such place, how many of its files are in force. */
const lead = computed(() => (flagged.value.length > 0
    ? { label: t('legal.products.trade.flagged'), metric: counted(new Set(flagged.value.map(({ country }) => country.code)).size) }
    : { label: t('legal.products.one.inForce'), metric: counted(inForce.value) }));
const beside = computed(() => [
    one.value.trade.sales.withheld === null && { key: 'countries', label: t('legal.products.one.soldIn'), metric: counted(countries.value), kind: 'count' },
    { key: 'files', label: t('legal.products.one.filesOpen'), metric: counted(one.value.files.length), kind: 'count' },
    flagged.value.length > 0 && { key: 'force', label: t('legal.products.one.inForce'), metric: counted(inForce.value), kind: 'count' },
].filter(Boolean));
const entities = computed(() => [...new Set(one.value.files.map(({ legal_entity: entity }) => entity))]);
const notes = computed(() => [
    flagged.value.length > 0 && t('legal.products.trade.flaggedNote'),
    ...tradeNotes(one.value.trade, one.value.files, { t, locale: locale.value }),
    entities.value.length === 1 && t('legal.products.one.entityOfAll', { name: asWritten(entities.value[0]) }),
].filter(Boolean));

const ends = computed(() => one.value.files.filter(({ next_expiry: next }) => next).map(({ id: file, market, next_expiry: next }) => ({
    key: String(file), name: paperName(next, t), under: inLocale(market, 'name', locale.value), days: next.days, on: next.on, to: `/legal/products/files/${file}`,
})).sort((a, b) => a.days - b.days));
const ahead = computed(() => Math.max(90, ...ends.value.map(({ days }) => days)));

/** What its companies hold, a company once: its files all say the same figure. */
const holds = computed(() => [...new Map(one.value.files.filter(({ trade }) => trade.stock).map(({ company_id: company, legal_entity: entity, trade }) => [company, { company, entity, metric: trade.stock }])).values()]);

const happened = computed(() => [
    ...one.value.recalls.map((row) => ({
        key: `recall-${row.id}`, to: `/legal/products/recalls/${row.id}`, reference: row.reference, says: row.title,
        on: row.opened_at, state: t(`legal.products.recalls.state.${row.state}`), tone: row.is_settled ? 'neutral' : 'danger', isOpen: !row.is_settled,
    })),
    ...one.value.adverse_events.map((row) => ({
        key: `report-${row.id}`, to: `/legal/products/reports/${row.id}`, reference: row.reference,
        says: t(`legal.products.reports.howSerious.${row.severity}`), on: row.reported_on,
        state: t(`legal.products.reports.state.${row.state}`), tone: row.state === 'closed' ? 'neutral' : severityTone(row.severity), isOpen: row.state !== 'closed',
    })),
].sort((a, b) => String(b.on).localeCompare(String(a.on))));
const open = computed(() => happened.value.filter(({ isOpen }) => isOpen));
const closed = computed(() => happened.value.filter(({ isOpen }) => !isOpen));

/** What can be recorded of a harm or a recall stands with what is recorded of them already. */
const reporting = computed(() => (mayReport.value ? [
    { key: 'report', label: t('legal.products.reports.add'), do: () => cases.recordReport(itself.value) },
    { key: 'recall', label: t('legal.products.recalls.add'), do: () => cases.openRecall({ product: itself.value }) },
] : []));

/** Beside the places stands what waits, the most pressing first. */
const pieces = computed(() => [
    { piece: 'missing', rows: missing.value }, { piece: 'open', rows: open.value, acts: reporting.value }, { piece: 'ends', rows: ends.value, ahead: ahead.value }, { piece: 'holds', rows: holds.value },
].filter(({ rows }) => rows.length > 0));

/** The parts that hold nothing yet, a line each in one piece, with what would fill them. */
const lacks = computed(() => [
    !current.value && { key: 'version', name: t('legal.products.one.composition'), says: t('legal.products.one.compositionNone'), acts: mayWrite.value ? [{ key: 'version', label: t('legal.products.one.recordVersion'), do: acts.recordVersion }] : [] },
    one.value.claims.length === 0 && { key: 'claim', name: t('legal.products.one.claims'), says: t('legal.products.one.claimsNone'), acts: mayWrite.value ? [{ key: 'claim', label: t('legal.products.one.recordClaim'), do: acts.recordClaim }] : [] },
    stock.value?.batches.length === 0 && { key: 'batches', name: t('legal.products.one.batches'), says: inLocale(stock.value, 'state_text', locale.value) },
    happened.value.length === 0 && { key: 'history', name: t('legal.products.one.history'), says: t('legal.products.one.historyNone'), acts: reporting.value },
].filter(Boolean));

/** What a market makes of a claim, the markets of one verdict together. */
const verdicts = (claim) => [...Map.groupBy(claim.markets, ({ verdict }) => verdict)].map(([verdict, there]) => ({
    verdict, tone: verdictTone(verdict), label: t(`legal.products.file.verdict.${verdict}`), markets: formatList(there.map(({ jurisdiction_id: place }) => marketName(place)), locale.value),
}));
const batchColumns = computed(() => [
    { key: 'name', label: t('legal.products.one.batch'), mono: true, primary: true },
    { key: 'expires_on', label: t('legal.products.one.expires'), nowrap: true },
    { key: 'on_hand', label: t('legal.products.one.onHand'), numeric: true, align: 'end' },
    { key: 'places', label: t('legal.products.one.places') },
    ...(stock.value.batches.some(({ recalls }) => recalls.length > 0) ? [{ key: 'recalls', label: t('legal.products.one.recall') }] : []),
]);
</script>

<template>
  <LegalPage :title="one ? t('legal.products.one.titled', { name: asWritten(one.name) }) : t('legal.products.title')" :purpose="t('legal.products.one.subtitle')" :whose="told ?? false">
    <template #actions>
      <router-link v-if="auth.can('products.view')" :to="`/products/${id}`" class="books">{{ t('legal.products.backToBooks') }}</router-link>
      <UiButton v-if="one && mayWrite" size="sm" :variant="missing.length > 0 ? 'secondary' : 'primary'" :loading="opening === 'file'" @click="acts.openFile()">{{ t('legal.products.one.openFile') }}</UiButton>
    </template>

    <RecordState :resource="product" :title="t('legal.products.one.missing')" :body="t('legal.products.one.missingWhy')">
      <LeadArea form="step" :label="lead.label" :metric="lead.metric" kind="count" :facts="beside">
        <NothingYet v-if="one.files.length === 0" :text="t('legal.products.one.marketsNone')" />
        <SellsWhere :product="one" />
        <template v-if="notes.length > 0" #foot><ListNotes :notes="notes" /></template>
        <template v-if="pieces.length > 0" #beside="{ grips }">
          <WaitsBeside v-bind="pieces[0]" :grips="grips" :opening="opening" @open="acts.openFile" @start="(act) => act.do()" />
        </template>
        <template v-if="pieces.length > 1" #others>
          <WaitsBeside v-for="piece in pieces.slice(1)" :key="piece.piece" v-bind="piece" :opening="opening" @open="acts.openFile" @start="(act) => act.do()" />
        </template>
      </LeadArea>

      <TileGrid>
        <Tile v-if="current" :title="t('legal.products.one.composition')" :wide="6">
          <template v-if="mayWrite" #acts><UiButton size="sm" :loading="opening === 'version'" @click="acts.recordVersion()">{{ t('legal.products.one.recordVersion') }}</UiButton></template>
          <MadeOf :version="current" :earlier="earlier" />
          <template #foot>
            <p class="told">{{ isolateFigures(`${t('legal.shared.version', { v: current.version })}. ${t('legal.products.one.recordedOn', { on: formatDate(current.recorded_at, locale), who: asWritten(current.recorded_by) })}`) }}</p>
          </template>
        </Tile>

        <Tile v-if="one.claims.length > 0" :title="t('legal.products.one.claims')" :wide="6">
          <template v-if="mayWrite" #acts><UiButton size="sm" :loading="opening === 'claim'" @click="acts.recordClaim()">{{ t('legal.products.one.recordClaim') }}</UiButton></template>
          <ul class="claims">
            <li v-for="claim in one.claims" :key="claim.id">
              <p class="claims__text" dir="auto">{{ inLocale(claim, 'text', locale) }}</p>
              <UiButton v-if="mayWrite && !claim.retired_at" size="sm" variant="ghost" :aria-label="calledBy(t('legal.products.one.retire'), inLocale(claim, 'text', locale))" @click="acts.retireClaim(claim)">{{ t('legal.products.one.retire') }}</UiButton>
              <p v-if="claim.retired_at" class="told">{{ isolateFigures(t('legal.products.one.retired', { on: formatDate(claim.retired_at, locale) })) }}</p>
              <p v-for="part in verdicts(claim)" :key="part.verdict" class="claims__said"><StatusChip :tone="part.tone" :label="part.label" /> <span>{{ part.markets }}</span></p>
            </li>
          </ul>
        </Tile>

        <Tile v-if="!stock || stock.batches.length > 0" :title="t('legal.products.one.batches')" :wide="closed.length > 0 ? 6 : 12">
          <ResourceState :resource="batches" :rows="3">
            <DataTable :columns="batchColumns" :rows="stock.batches">
              <template #cell-expires_on="{ value }">{{ value ? formatDate(value, locale) : t('legal.shared.notRecorded') }}</template>
              <template #cell-on_hand="{ value }">{{ formatNumber(value, { locale }) }}</template>
              <template #cell-places="{ row }">
                <span v-for="place in row.places" :key="place.location" class="place"><bdi>{{ place.location }}</bdi> <span v-if="row.places.length > 1" class="num">{{ formatNumber(place.quantity, { locale }) }}</span></span>
              </template>
              <template #cell-recalls="{ row }">
                <router-link v-for="recall in row.recalls" :key="recall.id" :to="`/legal/products/recalls/${recall.id}`" class="record num">{{ recall.reference }}</router-link>
              </template>
            </DataTable>
            <ListNotes :notes="[inLocale(stock.history, 'text', locale)]" />
          </ResourceState>
        </Tile>

        <Tile v-if="closed.length > 0" :title="t('legal.products.one.closed')" :wide="6">
          <HappenedRows :rows="closed" :label="t('legal.products.one.closed')" />
          <template v-if="open.length === 0 && mayReport" #foot><div class="starts"><UiButton v-for="act in reporting" :key="act.key" size="sm" :loading="opening === act.key" @click="act.do()">{{ act.label }}</UiButton></div></template>
        </Tile>

        <Tile v-if="lacks.length > 0" rank="quiet" :title="t('legal.products.one.notYet')" :wide="12">
          <dl class="lacks">
            <div v-for="part in lacks" :key="part.key">
              <dt>{{ part.name }}</dt>
              <dd>{{ part.says }}</dd>
              <dd v-if="part.acts?.length" class="starts"><UiButton v-for="act in part.acts" :key="act.key" size="sm" :loading="opening === act.key" @click="act.do()">{{ act.label }}</UiButton></dd>
            </div>
          </dl>
        </Tile>
      </TileGrid>
    </RecordState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.books { align-self: center; color: var(--text); font-size: var(--type-1); font-weight: var(--weight-word); text-underline-offset: 3px; }
.told { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.claims { display: grid; gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.claims li { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: start; gap: var(--space-1) var(--space-4); }
.claims__text { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.claims li > :is(.told, .claims__said) { grid-column: 1 / -1; }
.claims__said { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-2); margin: 0; font-size: var(--type-1); color: var(--text-2); }
.starts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.place { display: block; font-size: var(--type-1); }
.record { color: var(--text); font-weight: var(--weight-word); }
.lacks { display: grid; gap: var(--space-3); margin: 0; }
.lacks > div { display: grid; grid-template-columns: 10rem minmax(0, 1fr) auto; align-items: center; gap: var(--space-1) var(--space-4); }
.lacks dt { font-weight: var(--weight-name); }
.lacks dd { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
@media (max-width: 720px) { .lacks > div { grid-template-columns: minmax(0, 1fr); justify-items: start; } }
</style>
