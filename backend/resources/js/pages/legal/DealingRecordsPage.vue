<script setup>
/*
 * The documents or payments one line of the entity's dealings was added up from.
 *
 * A list adds nothing up, so it is of every set of books behind the entity that the reader holds,
 * in the currency each record is in. How many there are leads; they stand under the day each is of.
 */
import { computed } from 'vue';
import DealingLedger from '../../components/legal/crossBorder/DealingLedger.vue';
import FigureText from '../../components/ui/FigureText.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import ResourceState from '../../components/ResourceState.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import TablePager from '../../components/TablePager.vue';
import Tile from '../../components/layout/Tile.vue';
import { crossBorder as api } from '../../api/endpoints.js';
import { useEntityResource, useFilingPeriod, useLegalEntity } from '../../composables/useLegalScope.js';
import { useListQuery } from '../../composables/useListQuery.js';
import { useI18n } from '../../i18n/index.js';
import { isolateFigures } from '../../components/figureText.js';
import { ofItsBooks, withoutBooks } from '../../lib/crossBorder.js';
import { titleOf } from '../../lib/dealings.js';
import { formatDateRange } from '../../lib/format.js';
import { counted } from '../../lib/legalRisk.js';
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

const nameless = computed(() => Boolean(meta.value?.names_withheld) || query.of === 'own_entities');

const bookless = computed(() => withoutBooks(meta.value));
const notes = computed(() => [
    bookless.value ? null : ofItsBooks(meta.value, { t, locale: locale.value }),
    meta.value?.names_withheld && query.of !== 'own_entities' ? t('legal.shared.namesWithheld') : null,
].filter(Boolean));
</script>

<template>
  <LegalPage :title="title" :subtitle="t(`legal.crossBorder.dealing.from.${query.of}`)" entity period>
    <ResourceState :resource="records" :rows="6">
      <Tile v-if="meta.total > 0" rank="lead" :wide="12" :title="t(`legal.crossBorder.dealing.records.${query.of === 'payments' ? 'payments' : 'documents'}`)">
        <div class="lead">
          <p class="count"><FigureText class="big" :metric="counted(meta.total)" kind="count" /></p>
          <p>{{ isolateFigures(formatDateRange(meta.from, meta.to, locale)) }}<br>{{ t(query.of === 'payments' ? 'legal.crossBorder.dealing.records.each' : 'legal.crossBorder.dealing.records.eachBeforeTax') }}</p>
        </div>
      </Tile>
      <Sheet v-if="rows.length > 0">
        <SheetPart>
          <DealingLedger :rows="rows" :query="query" :entity="entityId" :nameless="nameless" />
          <TablePager v-if="meta.total > 0" :meta="meta" @page="setPage" @per-page="setPerPage" />
        </SheetPart>
      </Sheet>
      <NothingYet v-else :text="bookless ? unavailableText(bookless, t, locale) : t('legal.crossBorder.dealing.noRecords')" />
      <ListNotes :notes="notes" />
    </ResourceState>
  </LegalPage>
</template>

<style scoped>
.lead { display: flex; flex-wrap: wrap; align-items: end; gap: var(--space-2) var(--space-6); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.lead p { margin: 0; }
.count { font-size: var(--type-7); line-height: var(--leading-tight); color: var(--text); }
</style>
