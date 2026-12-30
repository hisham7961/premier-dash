<script setup>
/*
 * Every place the law is read from: whether it was read in time, when that was, and who is told when
 * it changes.
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import OpenableName from '../../OpenableName.vue';
import FilterBar from '../FilterBar.vue';
import StatusChip from '../../StatusChip.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { inOneLine, said } from '../../../lib/legalDuty.js';
import { byUrgency, choicesOf, HEALTH_TONES, placeName } from '../../../lib/legalSources.js';
import { theUsual } from '../../../lib/sameForAll.js';
import { useAddressFilters } from '../../../composables/useAddressFilters.js';
import { useI18n } from '../../../i18n/index.js';

const NEVER = 'never';
const props = defineProps({
    sources: { type: Array, required: true },
    /** What a source can be: `{ kinds, health }`. */
    worded: { type: Object, required: true },
});

const { t, tn, locale } = useI18n();
const { filters, set } = useAddressFilters(['state', 'kind']);

const placeOf = (row) => placeName(row, locale.value);
const nameOf = (row) => inLocale(row, 'name', locale.value);

/** Only what some source is: a menu that finds nothing is a question nobody asked. */
const used = (options, codeOf) => options.filter(({ value }) => props.sources.some((row) => codeOf(row) === value));
const kinds = computed(() => [{ value: '', label: t('legal.source.anyKind') }, ...used(choicesOf(props.worded.kinds, locale.value), (row) => row.kind)]);
const states = computed(() => [{ value: '', label: t('legal.source.anyState') }, ...used(choicesOf(props.worded.health, locale.value), (row) => row.health.code)]);

const rows = computed(() => byUrgency(props.sources.filter((row) => (filters.value.state === '' || row.health.code === filters.value.state)
    && (filters.value.kind === '' || row.kind === filters.value.kind)), locale.value));

/** What nearly every source is stands once under the list, and a row says only where it is something else. */
const usual = computed(() => ({
    health: theUsual(rows.value.map((row) => row.health.code)),
    last_checked_at: theUsual(rows.value.map((row) => row.last_checked_at ?? NEVER)) === NEVER,
    reader: theUsual(rows.value.map((row) => row.reader?.name ?? NEVER)) === NEVER,
}));
const usually = computed(() => {
    const like = rows.value.find((row) => row.health.code === usual.value.health);

    const says = [
        like && ['legal.source.state', said(like.worded.health, locale.value)],
        usual.value.last_checked_at && ['legal.source.lastRead', t('legal.source.never')],
        usual.value.reader && ['legal.source.reader', t('legal.source.nobody')],
    ].filter(Boolean);
    if (says.length === 0) return null;
    const [[name, value], ...others] = says;

    return t('legal.frame.sameForMost', { name: t(name), value: inOneLine([value, ...others.map(([key, held]) => `${t(key)}: ${held}`)], locale.value) });
});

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
    <UiField :label="t('legal.source.kind')" for-id="source-kind">
      <UiSelect id="source-kind" :model-value="filters.kind" :options="kinds" @update:model-value="set({ kind: $event })" />
    </UiField>
  </FilterBar>
  <div class="framed">
    <DataTable :columns="columns" :rows="rows" :most="10" :row-to="addressOf" :empty-text="t('legal.source.noneMatch')">
      <template #cell-name="{ row }">
        <OpenableName :to="addressOf(row)" class="name" @click.stop><bdi>{{ nameOf(row) }}</bdi></OpenableName>
        <span class="under">{{ inOneLine([placeOf(row), said(row.worded.kind, locale)], locale) }}</span>
      </template>
      <template #cell-health="{ row }">
        <span class="cell">
          <span v-if="row.health.code === usual.health" class="sr-only">{{ said(row.worded.health, locale) }}</span>
          <StatusChip v-else :tone="HEALTH_TONES[row.health.code] ?? 'neutral'" :label="said(row.worded.health, locale)" />
          <span v-if="row.undecided_changes > 0" class="under">{{ isolateFigures(tn('legal.source.changesWaiting', row.undecided_changes)) }}</span>
        </span>
      </template>
      <template #cell-last_checked_at="{ value }">
        <bdi v-if="value">{{ formatDate(value, locale) }}</bdi>
        <span v-else :class="usual.last_checked_at ? 'sr-only' : 'quiet'">{{ t('legal.source.never') }}</span>
      </template>
      <template #cell-reader="{ row }">
        <template v-if="row.reader">{{ asWritten(row.reader.name) }}</template>
        <span v-else :class="usual.reader ? 'sr-only' : 'quiet'">{{ t('legal.source.nobody') }}</span>
      </template>
    </DataTable>
  </div>
  <p v-if="usually" class="usually">{{ usually }}</p>
</template>

<style scoped>
.menus { margin-block-end: var(--space-3); }
.name { font-weight: 500; color: var(--text); text-decoration: none; }
.name:hover { color: var(--brand-ink); text-decoration: underline; }
.cell { display: inline-block; }
.under { display: block; margin-block-start: var(--space-1); font-size: var(--type-0); font-weight: 400; line-height: var(--leading-body); color: var(--text-muted); }
.usually { margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.quiet { color: var(--text-muted); }
@media (min-width: 641px) {
    .framed { overflow: hidden; background: var(--surface); border-radius: var(--radius-lg); }
}
@media (max-width: 640px) {
    .cell { text-align: end; }
    /* A label with nothing beside it: the line under the list says it for all of them. */
    .framed :deep(td:has(> .sr-only:only-child, > .cell > .sr-only:only-child)) { display: none; }
}
</style>
