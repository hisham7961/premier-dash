<script setup>
/*
 * What each thing sold is for tax and customs, beside the type the books give it.
 *
 * The two are shown together because they are often taken for one another: the books' type settles a
 * stock question, and the other is read in a law and rests on a text.
 */
import { computed, ref, watch } from 'vue';
import CrossBorderTabs from '../../components/legal/crossBorder/CrossBorderTabs.vue';
import DataTable from '../../components/DataTable.vue';
import FigureText from '../../components/ui/FigureText.vue';
import FilterBar from '../../components/legal/FilterBar.vue';
import KindsSaid from '../../components/legal/crossBorder/KindsSaid.vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import NoteLine from '../../components/ui/NoteLine.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import ResourceState from '../../components/ResourceState.vue';
import SearchField from '../../components/legal/SearchField.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import StatusChip from '../../components/StatusChip.vue';
import TablePager from '../../components/TablePager.vue';
import Tile from '../../components/layout/Tile.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiSelect from '../../components/UiSelect.vue';
import { crossBorder as api } from '../../api/endpoints.js';
import { useDialog } from '../../composables/useDialog.js';
import { useEntityResource, useLegalEntity } from '../../composables/useLegalScope.js';
import { useQuietColumns } from '../../composables/useQuietColumns.js';
import { useListQuery } from '../../composables/useListQuery.js';
import { useSupplyActs } from '../../components/legal/crossBorder/useSupplyActs.js';
import { useI18n } from '../../i18n/index.js';
import { useAuthStore } from '../../stores/auth.js';
import { useTerminologyStore } from '../../stores/terminology.js';
import { isolateFigures } from '../../components/figureText.js';
import { asWritten } from '../../lib/bilingual.js';
import { counted } from '../../lib/legalRisk.js';
import { periodText, provenanceOf, provenanceTone } from '../../lib/records.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const terminology = useTerminologyStore();
terminology.load();
const mayWrite = computed(() => auth.can('legal.manage_obligations'));

const { entityId } = useLegalEntity();
const { query, params, setPage, setPerPage, setFilter } = useListQuery({
    defaults: { search: null, only: null },
    onChange: () => list.load(),
});
const list = useEntityResource((entity, signal) => api.classifications(entity, params(), signal));
const rows = computed(() => (list.data.value?.data ?? []).map((row) => ({ ...row, key: row.product_id })));
const meta = computed(() => list.data.value?.meta ?? null);

/** How many things are sold at all. A search and the choice of what is shown leave some out, so it is read while neither is set. */
const everything = ref(null);
watch(meta, (now) => { if (now && !query.search && !query.only) everything.value = now.total; }, { immediate: true });
watch(entityId, () => { everything.value = null; });
const without = computed(() => (everything.value === null ? null : everything.value - meta.value.classified));
/** The first that waits for a word: one whose kind was stated and not confirmed, or else one nobody has said anything of. */
const first = computed(() => rows.value.find(({ classification }) => classification && !classification.is_confirmed) ?? rows.value.find(({ classification }) => !classification) ?? null);

const dialog = useDialog(() => list.load());
const acts = useSupplyActs(dialog, entityId);

const shown = computed(() => [
    { value: '', label: t('legal.crossBorder.kinds.all') },
    { value: 'unclassified', label: t('legal.crossBorder.kinds.unclassified') },
    { value: 'classified', label: t('legal.crossBorder.kinds.classified') },
]);

/** What the books call a thing, and that nobody has said its kind, stands once under the list where most of the page has it. */
const booksName = (row) => t(`legal.crossBorder.kinds.books.${row.books_type}`, {}, row.books_type);
const { columns, same, isUsual } = useQuietColumns(() => [
    { key: 'name', label: terminology.term('product', t('legal.products.product')), primary: true, width: '30%' },
    { key: 'books', label: t('legal.crossBorder.kinds.inBooks'), usual: true, of: booksName },
    { key: 'kind', label: t('legal.crossBorder.kinds.forTax'), sentence: true, usual: true, of: (row) => (row.classification ? null : t('legal.crossBorder.supply.notClassified')) },
    ...(mayWrite.value ? [{ key: 'act', label: '' }] : []),
], () => rows.value);
</script>

<template>
  <LegalPage :title="t('legal.crossBorder.title')" :subtitle="t('legal.crossBorder.subtitle')" entity>
    <CrossBorderTabs />

    <ResourceState :resource="list" :rows="6">
      <LeadArea v-if="everything !== 0" :label="t('legal.crossBorder.kinds.lead')" :metric="counted(meta.classified)" kind="count">
        <KindsSaid v-if="everything > 0" :said="meta.classified" :all="everything" :names="[t('legal.crossBorder.kinds.classified'), t('legal.crossBorder.kinds.unclassified')]" />
        <template #beside="{ grips }">
          <Tile v-if="first" class="fills" :rank="mayWrite ? 'signal' : null" :hue="mayWrite ? null : 'graphite'" :title="first.classification ? t(`legal.shared.${provenanceOf(first.classification)}`) : t('legal.crossBorder.supply.notClassified')" :grips="grips">
            <p class="large"><bdi>{{ first.name }}</bdi></p>
            <p v-if="first.classification" class="says">{{ t(`legal.crossBorder.moves.${first.classification.kind}`) }}</p>
            <div v-if="mayWrite" class="tile-acts">
              <UiButton v-if="first.classification" size="sm" variant="primary" @click="acts.confirmKind(first.classification, first.name)">{{ t('legal.shared.confirm') }}</UiButton>
              <UiButton v-else size="sm" variant="primary" @click="acts.classify(first)">{{ t('legal.crossBorder.supply.classify') }}</UiButton>
            </div>
          </Tile>
          <Tile v-else :title="t('legal.crossBorder.kinds.unclassified')" hue="graphite" :grips="grips"><p class="large"><FigureText :metric="counted(without)" kind="count" /></p></Tile>
        </template>
      </LeadArea>
      <NoteLine marked :notes="[t('legal.crossBorder.kinds.note')]" />

      <NothingYet v-if="everything === 0" :text="t('products.empty')" />
      <Sheet v-else :title="t('legal.crossBorder.kinds.title')">
        <SheetPart>
          <FilterBar>
            <SearchField id="kinds-search" :model-value="query.search" :label="t('app.search')" :placeholder="t('legal.crossBorder.kinds.search')" @update:model-value="setFilter('search', $event)" />
            <UiField :label="t('legal.crossBorder.kinds.show')" for-id="kinds-only">
              <UiSelect id="kinds-only" :model-value="query.only ?? ''" :options="shown" @update:model-value="setFilter('only', $event || null)" />
            </UiField>
          </FilterBar>
        </SheetPart>
        <SheetPart flush>
          <DataTable :columns="columns" :rows="rows" row-key="key" :empty-text="t('legal.crossBorder.kinds.none')">
            <template #cell-name="{ row }">
              <bdi class="name">{{ row.name }}</bdi>
              <span v-if="row.reference" class="under"><bdi>{{ row.reference }}</bdi></span>
            </template>
            <template #cell-books="{ row }"><span :class="{ 'sr-only': isUsual('books', row) }">{{ booksName(row) }}</span></template>
            <template #cell-kind="{ row }">
              <div v-if="row.classification">
                {{ t(`legal.crossBorder.moves.${row.classification.kind}`) }}
                <StatusChip v-if="!row.classification.is_confirmed" class="standing" :tone="provenanceTone(row.classification)" :label="t(`legal.shared.${provenanceOf(row.classification)}`)" />
                <span class="under">{{ isolateFigures(t('legal.crossBorder.kinds.restsOnIt', { basis: asWritten(row.classification.basis) })) }}</span>
                <span v-if="!row.classification.legal_source_version_id" class="under">{{ t('legal.crossBorder.kinds.noText') }}</span>
                <span class="under">{{ isolateFigures(periodText(row.classification, { t, locale })) }}</span>
              </div>
              <span v-else class="under" :class="{ 'sr-only': isUsual('kind', row) }">{{ t('legal.crossBorder.supply.notClassified') }}</span>
            </template>
            <template #cell-act="{ row }">
              <div class="acts" :class="{ 'acts--one': !row.classification }">
                <UiButton v-if="row.classification && !row.classification.is_confirmed" size="sm" @click="acts.confirmKind(row.classification, row.name)">{{ t('legal.shared.confirm') }}</UiButton>
                <UiButton size="sm" variant="ghost" @click="acts.classify(row)">{{ t('legal.crossBorder.supply.classify') }}</UiButton>
              </div>
            </template>
          </DataTable>
          <ListNotes :notes="same" />
        </SheetPart>
        <template v-if="meta.total > 0" #foot><TablePager :meta="meta" @page="setPage" @per-page="setPerPage" /></template>
      </Sheet>
    </ResourceState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.fills { flex: 1 1 auto; }
.large { margin: 0; font-size: var(--figure-small); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.says { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.tile-acts { margin-block-start: auto; padding-block-start: var(--space-3); }
.name { font-weight: var(--weight-name); color: var(--text); }
.under { display: block; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-2); }
.standing { margin-inline-start: var(--space-2); }
.acts { display: flex; justify-content: flex-end; gap: var(--space-1); }
/* On a phone the one act of a row that has no kind stands beside its name, and the row is as high as the name. */
@media (max-width: 640px) {
    :deep(tr:has(.acts--one)) { position: relative; min-block-size: 64px; }
    :deep(tr:has(.acts--one) > :is(td, th):first-child) { padding-inline-end: calc(var(--space-7) * 2); }
    :deep(td:has(.acts--one)) { position: absolute; inset-block-start: var(--space-3); inset-inline-end: 0; inline-size: auto; padding: 0; }
}
</style>
