<script setup>
/*
 * Every place the law is read from: whether it was read in time, when that was, and who is told when
 * it changes.
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import FilterBar from '../FilterBar.vue';
import StatusChip from '../../StatusChip.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { inOneLine, said } from '../../../lib/legalDuty.js';
import { byUrgency, choicesOf, HEALTH_TONES, placeName } from '../../../lib/legalSources.js';
import { useAddressFilters } from '../../../composables/useAddressFilters.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    sources: { type: Array, required: true },
    /** What a source can be: `{ kinds, health }`. */
    worded: { type: Object, required: true },
});

const { t, tn, locale } = useI18n();
const { filters, set } = useAddressFilters(['state', 'place', 'kind']);

const placeOf = (row) => placeName(row, locale.value);
const idOf = (row) => row.jurisdiction?.code ?? row.country_code;
const nameOf = (row) => inLocale(row, 'name', locale.value);

const places = computed(() => [
    { value: '', label: t('legal.source.everywhere') },
    ...[...new Map(props.sources.map((row) => [idOf(row), placeOf(row)]))].map(([value, label]) => ({ value, label }))
        .sort((a, b) => String(a.label).localeCompare(String(b.label), locale.value)),
]);
/** Only what some source is: a menu that finds nothing is a question nobody asked. */
const used = (options, codeOf) => options.filter(({ value }) => props.sources.some((row) => codeOf(row) === value));
const kinds = computed(() => [{ value: '', label: t('legal.source.anyKind') }, ...used(choicesOf(props.worded.kinds, locale.value), (row) => row.kind)]);
const states = computed(() => [{ value: '', label: t('legal.source.anyState') }, ...used(choicesOf(props.worded.health, locale.value), (row) => row.health.code)]);

const rows = computed(() => byUrgency(props.sources.filter((row) => (filters.value.state === '' || row.health.code === filters.value.state)
    && (filters.value.place === '' || idOf(row) === filters.value.place)
    && (filters.value.kind === '' || row.kind === filters.value.kind)), locale.value));

const columns = computed(() => [
    { key: 'name', label: t('legal.source.name'), primary: true, prose: true },
    { key: 'health', label: t('legal.source.state') },
    { key: 'last_checked_at', label: t('legal.source.lastRead'), nowrap: true },
    { key: 'reader', label: t('legal.source.reader') },
]);
const addressOf = (row) => ({ name: 'legal.source', params: { source: row.id } });
</script>

<template>
  <FilterBar class="menus">
    <UiField :label="t('legal.source.state')" for-id="source-state">
      <UiSelect id="source-state" :model-value="filters.state" :options="states" @update:model-value="set({ state: $event })" />
    </UiField>
    <UiField :label="t('legal.source.place')" for-id="source-place">
      <UiSelect id="source-place" :model-value="filters.place" :options="places" @update:model-value="set({ place: $event })" />
    </UiField>
    <UiField :label="t('legal.source.kind')" for-id="source-kind">
      <UiSelect id="source-kind" :model-value="filters.kind" :options="kinds" @update:model-value="set({ kind: $event })" />
    </UiField>
  </FilterBar>
  <div class="framed">
    <DataTable :columns="columns" :rows="rows" :row-to="addressOf" :empty-text="t('legal.source.noneMatch')">
      <template #cell-name="{ row }">
        <router-link :to="addressOf(row)" class="name" @click.stop><bdi>{{ nameOf(row) }}</bdi></router-link>
        <span class="under">{{ inOneLine([placeOf(row), said(row.worded.kind, locale)], locale) }}</span>
      </template>
      <template #cell-health="{ row }">
        <span class="cell">
          <StatusChip :tone="HEALTH_TONES[row.health.code] ?? 'neutral'" :label="said(row.worded.health, locale)" />
          <span v-if="row.undecided_changes > 0" class="under">{{ isolateFigures(tn('legal.source.changesWaiting', row.undecided_changes)) }}</span>
        </span>
      </template>
      <template #cell-last_checked_at="{ value }">
        <bdi v-if="value">{{ formatDate(value, locale) }}</bdi>
        <span v-else class="quiet">{{ t('legal.source.never') }}</span>
      </template>
      <template #cell-reader="{ row }">
        <template v-if="row.reader">{{ asWritten(row.reader.name) }}</template>
        <span v-else class="quiet">{{ t('legal.source.nobody') }}</span>
      </template>
    </DataTable>
  </div>
</template>

<style scoped>
.menus { max-width: 46rem; margin-block-end: 12px; }
.menus :deep(.filters__row > :first-child) { grid-column: auto; }
.name { font-weight: 600; color: var(--text); text-decoration: none; }
.name:hover { color: var(--brand-ink); text-decoration: underline; }
.cell { display: inline-block; }
.under { display: block; margin-block-start: 2px; font-size: 12.5px; font-weight: 450; line-height: 1.6; color: var(--text-muted); }
.quiet { color: var(--text-muted); }
@media (min-width: 641px) {
    .framed { overflow: hidden; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
}
@media (max-width: 640px) {
    .cell { text-align: end; }
}
</style>
