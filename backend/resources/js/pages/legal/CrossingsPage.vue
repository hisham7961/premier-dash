<script setup>
/*
 * Supplies with a party in another country, and what is still to be said about each.
 *
 * It leads with how many have no direction yet, over the documents of the period as they stand at the border: a foreign address on
 * an invoice is not an export. The first of those waits on lime and is described from here; once it is, the next one takes its place.
 * What repeats without a document of its own stands beside them as a kind. A company that is not on Odoo has no documents to list:
 * the lead says so, nothing stands at nought, and its kinds are all there is.
 */
import { computed, ref, watch } from 'vue';
import BorderGate from '../../components/legal/crossBorder/BorderGate.vue';
import CrossBorderTabs from '../../components/legal/crossBorder/CrossBorderTabs.vue';
import DataTable from '../../components/DataTable.vue';
import FilterBar from '../../components/legal/FilterBar.vue';
import FigureText from '../../components/ui/FigureText.vue';
import Gripping from '../../components/layout/Gripping.vue';
import KindsDescribed from '../../components/legal/crossBorder/KindsDescribed.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import MoneyText from '../../components/MoneyText.vue';
import NextToDescribe from '../../components/legal/crossBorder/NextToDescribe.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import NoteLine from '../../components/ui/NoteLine.vue';
import ResourceState from '../../components/ResourceState.vue';
import SearchField from '../../components/legal/SearchField.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import TablePager from '../../components/TablePager.vue';
import Tile from '../../components/layout/Tile.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiSelect from '../../components/UiSelect.vue';
import WayMark from '../../components/legal/crossBorder/WayMark.vue';
import { crossBorder as api } from '../../api/endpoints.js';
import { useDialog } from '../../composables/useDialog.js';
import { useEntityResource, useFilingPeriod, useLegalEntity } from '../../composables/useLegalScope.js';
import { useListQuery } from '../../composables/useListQuery.js';
import { useSupplyActs } from '../../components/legal/crossBorder/useSupplyActs.js';
import { useUsualState } from '../../composables/useUsualState.js';
import { useI18n } from '../../i18n/index.js';
import { useAuthStore } from '../../stores/auth.js';
import { isolateFigures } from '../../components/figureText.js';
import { counted } from '../../lib/legalRisk.js';
import { countryName } from '../../lib/countries.js';
import { formatDate, formatDateRange } from '../../lib/format.js';
import { inLocale, inOneLine } from '../../lib/bilingual.js';
import { DIRECTIONS, asFigure, missingText, ofItsBooks, routeText, wayOf, withoutBooks } from '../../lib/crossBorder.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const mayWrite = computed(() => auth.can('legal.manage_obligations'));
const say = computed(() => ({ t, locale: locale.value }));

const { entity, entityId } = useLegalEntity();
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

/** Whose border it is: the country of the entity, and the whole of it where the entity stands in a part of one. */
const home = computed(() => countryName(entity.value?.jurisdiction?.country_code ?? entity.value?.country_code, locale.value));
const rowsOf = (direction) => ({ path: '/legal/cross-border', query: { ...(entityId.value ? { entity: entityId.value } : {}), ...(query.direction === direction ? {} : { direction }) } });
const recordOf = (row) => ({ path: `/legal/cross-border/documents/${row.id}`, query: { entity: entityId.value } });

/** The first document nobody has said anything of. A search and a direction leave some out, so it is read while neither is set. */
const next = ref(null);
const isWhole = computed(() => !query.search && !query.direction && meta.value?.current_page === 1);
watch([rows, isWhole], () => { if (isWhole.value) next.value = rows.value.find((row) => row.direction === 'undetermined' && !row.is_described) ?? null; }, { immediate: true });
watch(() => [entityId.value, period.value.key], () => { next.value = null; });

const dialog = useDialog(() => list.load());
const acts = useSupplyActs(dialog, entityId);

const directions = computed(() => [
    { value: '', label: t('legal.crossBorder.supply.anyDirection') },
    ...DIRECTIONS.map((value) => ({ value, label: t(`legal.crossBorder.direction.${value}`) })),
]);

const columns = computed(() => [
    { key: 'document', label: t('legal.crossBorder.supply.document'), primary: true },
    /* What this reader may not see is said once, below, and not in every row. */
    ...(meta.value?.names_withheld ? [] : [{ key: 'party', label: t('legal.crossBorder.supply.party') }]),
    { key: 'route', label: t('legal.crossBorder.supply.route'), sentence: true },
    ...(meta.value?.amounts_withheld ? [] : [{ key: 'amount', label: t('legal.crossBorder.supply.amount'), numeric: true, nowrap: true }]),
]);
/** Most of them are not settled. That is said once under the rows, and a row says only what is otherwise. */
const wordOf = (row) => t(`legal.crossBorder.direction.${row.direction}`);
const standing = computed(() => rows.value.map((row) => ({ key: row.id, state: wordOf(row), tone: 'neutral' })));
const { isSaid, usual } = useUsualState(() => standing.value);
const saysWay = (row) => isSaid({ state: wordOf(row), tone: 'neutral' });

const notes = computed(() => [
    ...usual.value,
    meta.value.same_country > 0 ? tn('legal.crossBorder.supply.sameCountry', meta.value.same_country) : null,
    meta.value.names_withheld ? t('legal.shared.namesWithheld') : null,
    meta.value.amounts_withheld ? t('legal.shared.amountsWithheld') : null,
].filter(Boolean));
</script>

<template>
  <LegalPage :title="t('legal.crossBorder.title')" :subtitle="t('legal.crossBorder.subtitle')" entity period>
    <CrossBorderTabs />

    <ResourceState :resource="list" :rows="6">
      <!-- Nothing to read and nothing described: the page says why, and begins with the first kind. -->
      <NothingYet v-if="bookless && classes.length === 0" :text="t('legal.crossBorder.supply.noClasses')" :means="inLocale(meta.books, 'said', locale)">
        <UiButton v-if="mayWrite" variant="primary" @click="acts.describeClass()">{{ t('legal.crossBorder.supply.describeClass') }}</UiButton>
      </NothingYet>
      <template v-else>
        <Gripping :form="next ? 'step' : 'plain'" :wide="7" :rows="next ? [176, 176] : [120, 120]">
          <template #lead="{ grips }">
            <Tile rank="lead" :title="t('legal.crossBorder.supply.lead')" :wide="12" :grips="grips">
              <template v-if="bookless">
                <p class="scope">{{ isolateFigures(inLocale(meta.books, 'said', locale)) }}</p>
                <p v-for="line in scope" :key="line" class="quiet">{{ isolateFigures(line) }}</p>
              </template>
              <template v-else>
                <div class="head">
                  <FigureText class="count" :metric="counted(meta.directions.undetermined)" kind="count" />
                  <div class="quiet"><p v-for="line in scope" :key="line">{{ isolateFigures(line) }}</p></div>
                </div>
                <BorderGate v-if="every > 0" :directions="meta.directions" :home="home" :chosen="query.direction" :to="rowsOf" />
              </template>
            </Tile>
          </template>
          <template v-if="next" #beside="{ grips }">
            <NextToDescribe :supply="next" :to="recordOf(next)" :may-write="mayWrite" :grips="grips" @describe="acts.describe(next)" />
          </template>
          <KindsDescribed v-if="next" :kinds="classes" :entity="entityId" :may-write="mayWrite" @describe="acts.describeClass()" />
        </Gripping>
        <KindsDescribed v-if="!next" :kinds="classes" :entity="entityId" :may-write="mayWrite" @describe="acts.describeClass()" />
      </template>

      <Sheet v-if="!bookless" :title="t('legal.crossBorder.supply.list')" :notes="next ? [] : [t('legal.crossBorder.supply.listNote')]">
        <template v-if="every > 0" #acts>
          <FilterBar class="narrow">
            <SearchField id="crossings-search" :model-value="query.search" :label="t('app.search')" :placeholder="t('legal.crossBorder.supply.search')" @update:model-value="setFilter('search', $event)" />
            <UiField :label="t('legal.crossBorder.supply.directionLabel')" for-id="crossings-direction">
              <UiSelect id="crossings-direction" :model-value="query.direction ?? ''" :options="directions" @update:model-value="setFilter('direction', $event || null)" />
            </UiField>
          </FilterBar>
        </template>
        <SheetPart flush>
          <DataTable :columns="columns" :rows="rows" :empty-text="t('legal.crossBorder.supply.none')" :row-to="recordOf">
            <template #cell-document="{ row }">
              <router-link :to="recordOf(row)" class="record" @click.stop><bdi>{{ row.document.name }}</bdi></router-link>
              <span class="under">{{ inOneLine([t(`legal.crossBorder.supply.type.${row.document.type}`), formatDate(row.document.date, locale)], locale) }}</span>
            </template>
            <template #cell-party="{ row }">
              <bdi v-if="row.document.counterparty">{{ row.document.counterparty }}</bdi>
              <span v-else class="under">{{ t('legal.shared.notRecorded') }}</span>
            </template>
            <template #cell-amount="{ row }"><MoneyText :metric="asFigure(row.document.amount)" /></template>
            <template #cell-route="{ row }">
              <div class="goes">
                <WayMark v-bind="wayOf(row)" />
                <div>
                  {{ routeText(row.countries, { t, locale }) }}
                  <span :class="saysWay(row) ? 'settled' : 'sr-only'">{{ wordOf(row) }}</span>
                  <span v-if="row.is_described && row.missing.length > 0" class="under">{{ missingText(row.missing, { t, locale }) }}</span>
                </div>
              </div>
            </template>
          </DataTable>
          <ListNotes :notes="notes" />
        </SheetPart>
        <template v-if="meta.total > 0" #foot><TablePager :meta="meta" @page="setPage" @per-page="setPerPage" /></template>
      </Sheet>

      <NoteLine marked :notes="[inLocale(meta, 'note', locale)]" />
    </ResourceState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.scope { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-body); }
.quiet { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.head { display: flex; flex-wrap: wrap; align-items: end; gap: var(--space-1) var(--space-5); }
.head .quiet, .quiet p { margin: 0; }
.count { font-size: var(--type-7); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.narrow { inline-size: min(100%, 34rem); }
.record { color: var(--text); font-weight: var(--weight-name); text-decoration: none; }
.record:hover { text-decoration: underline; }
.under { display: block; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-2); }
.goes { display: flex; align-items: center; gap: var(--space-3); }
.goes > div { min-inline-size: 0; }
.settled { display: block; font-size: var(--type-0); font-weight: var(--weight-word); line-height: var(--leading-body); color: var(--text); }
@media (max-width: 640px) { .goes { justify-content: flex-end; } }
</style>
