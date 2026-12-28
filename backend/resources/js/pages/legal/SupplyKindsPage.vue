<script setup>
/*
 * What each thing sold is for tax and customs, beside the type the books give it.
 *
 * The two are shown together because they are often taken for one another: the books' type settles a
 * stock question, and the other is read in a law and rests on a text.
 */
import { computed } from 'vue';
import CrossBorderTabs from '../../components/legal/crossBorder/CrossBorderTabs.vue';
import DataTable from '../../components/DataTable.vue';
import FilterBar from '../../components/legal/FilterBar.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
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
import { useEntityResource, useLegalEntity } from '../../composables/useLegalScope.js';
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

const dialog = useDialog(() => list.load());
const acts = useSupplyActs(dialog, entityId);

const shown = computed(() => [
    { value: '', label: t('legal.crossBorder.kinds.all') },
    { value: 'unclassified', label: t('legal.crossBorder.kinds.unclassified') },
    { value: 'classified', label: t('legal.crossBorder.kinds.classified') },
]);

const columns = computed(() => [
    { key: 'name', label: terminology.term('product', t('legal.products.product')), primary: true, width: '30%' },
    { key: 'books', label: t('legal.crossBorder.kinds.inBooks') },
    { key: 'kind', label: t('legal.crossBorder.kinds.forTax'), sentence: true },
    ...(mayWrite.value ? [{ key: 'act', label: '' }] : []),
]);
</script>

<template>
  <LegalPage :title="t('legal.crossBorder.title')" :subtitle="t('legal.crossBorder.subtitle')" entity>
    <CrossBorderTabs />

    <ResourceState :resource="list" :rows="6">
      <LeadFigure :label="t('legal.crossBorder.kinds.lead')" :metric="counted(meta.classified)" kind="count">
        <p class="scope">{{ t('legal.crossBorder.kinds.note') }}</p>
      </LeadFigure>

      <PageSection :title="t('legal.crossBorder.kinds.title')">
        <FilterBar class="filters">
          <SearchField id="kinds-search" :model-value="query.search" :label="t('app.search')" :placeholder="t('legal.crossBorder.kinds.search')" @update:model-value="setFilter('search', $event)" />
          <UiField :label="t('legal.crossBorder.kinds.show')" for-id="kinds-only">
            <UiSelect id="kinds-only" :model-value="query.only ?? ''" :options="shown" @update:model-value="setFilter('only', $event || null)" />
          </UiField>
        </FilterBar>

        <div class="framed">
          <DataTable :columns="columns" :rows="rows" row-key="key" :empty-text="t('legal.crossBorder.kinds.none')">
            <template #cell-name="{ row }">
              <bdi class="name">{{ row.name }}</bdi>
              <span v-if="row.reference" class="under"><bdi>{{ row.reference }}</bdi></span>
            </template>
            <template #cell-books="{ row }">{{ t(`legal.crossBorder.kinds.books.${row.books_type}`, {}, row.books_type) }}</template>
            <template #cell-kind="{ row }">
              <div v-if="row.classification">
                {{ t(`legal.crossBorder.moves.${row.classification.kind}`) }}
                <StatusChip v-if="!row.classification.is_confirmed" class="standing" :tone="provenanceTone(row.classification)" :label="t(`legal.shared.${provenanceOf(row.classification)}`)" />
                <span class="under">{{ isolateFigures(t('legal.crossBorder.kinds.restsOnIt', { basis: asWritten(row.classification.basis) })) }}</span>
                <span v-if="!row.classification.legal_source_version_id" class="under">{{ t('legal.crossBorder.kinds.noText') }}</span>
                <span class="under">{{ isolateFigures(periodText(row.classification, { t, locale })) }}</span>
              </div>
              <span v-else class="under">{{ t('legal.crossBorder.supply.notClassified') }}</span>
            </template>
            <template #cell-act="{ row }">
              <div class="acts">
                <UiButton v-if="row.classification && !row.classification.is_confirmed" size="sm" @click="acts.confirmKind(row.classification)">{{ t('legal.shared.confirm') }}</UiButton>
                <UiButton size="sm" variant="ghost" @click="acts.classify(row)">{{ t('legal.crossBorder.supply.classify') }}</UiButton>
              </div>
            </template>
          </DataTable>
        </div>
        <TablePager v-if="meta.total > 0" :meta="meta" @page="setPage" @per-page="setPerPage" />
      </PageSection>
    </ResourceState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.scope { margin: 0; }
.filters { margin-block-end: var(--space-3); }
.name { font-weight: 500; color: var(--text); }
.under { display: block; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
.standing { margin-inline-start: var(--space-2); }
.acts { display: flex; justify-content: flex-end; gap: var(--space-1); }
@media (min-width: 641px) {
    .framed {
        overflow: hidden;
        background: var(--surface);
        border-radius: var(--radius-lg);
    }
}
</style>
