<script setup>
/* Templates or drafts, a row each: what it is, how it stands and what is still open, and who wrote last. */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import StatusChip from '../../StatusChip.vue';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { named, titleOf } from '../../../lib/legalWords.js';
import { toneOf } from '../../../lib/contractTexts.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    rows: { type: Array, required: true },
    /** draft | template */
    kind: { type: String, required: true },
});

const { t, tn, locale } = useI18n();
const column = (key) => t(`legal.contractText.column.${key}`);

const columns = computed(() => [
    { key: 'title', label: column(props.kind), primary: true, prose: true },
    { key: 'stands', label: column('stands') },
    { key: 'changed', label: column('changed') },
]);
const open = (row) => ({ name: 'legal.contractText', params: { text: row.id }, query: { entity: row.legal_entity_id } });
const number = (value) => formatNumber(value, { locale: locale.value });

const about = (row) => [
    inLocale(row.contract_type_label, 'name', locale.value),
    inLocale(row.language_label, 'name', locale.value),
    row.template && t('legal.contractText.madeFrom', { title: named(inLocale(row.template, 'title', locale.value)), n: number(row.template.version) }),
].filter(Boolean);
const still = (row) => [
    row.version_in_use !== null && row.version_in_use !== row.version && t('legal.contractText.says.stillUsed', { n: number(row.version_in_use) }),
    row.kind === 'draft' && !['signed', 'put_aside'].includes(row.state) && row.open_places > 0 && tn('legal.contractText.openCount', row.open_places),
    row.by_model > 0 && tn('legal.contractText.modelCount', row.by_model),
].filter(Boolean);
</script>

<template>
  <DataTable :columns="columns" :rows="rows" :row-to="open">
    <template #cell-title="{ row }">
      <router-link :to="open(row)" class="name" @click.stop>
        <bdi v-if="titleOf(row, locale)">{{ titleOf(row, locale) }}</bdi>
        <template v-else>{{ t('legal.document.nameWithheld') }}</template>
      </router-link>
      <div class="about"><div v-for="line in about(row)" :key="line">{{ isolateFigures(line) }}</div></div>
    </template>
    <template #cell-stands="{ row }">
      <div class="stack">
        <StatusChip :tone="toneOf(row)" :label="inLocale(row.state_label, 'name', locale)" />
        <div v-for="line in still(row)" :key="line" class="quiet">{{ isolateFigures(line) }}</div>
      </div>
    </template>
    <template #cell-changed="{ row }">
      <div class="stack quiet">
        <div v-if="row.by_the_officer">{{ t('legal.officer.title') }}</div>
        <bdi v-else-if="row.written_by">{{ row.written_by }}</bdi>
        <div class="figures">{{ isolateFigures(formatDateTime(row.written_at, locale)) }}</div>
      </div>
    </template>
  </DataTable>
</template>

<style scoped>
.name { font-weight: var(--weight-word); color: var(--text); text-decoration: none; }
.name:hover { text-decoration: underline; }
.about { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); margin-block-start: var(--space-1); font-size: var(--type-1); font-weight: 400; line-height: var(--leading-body); color: var(--text-muted); }
.stack { display: grid; justify-items: start; gap: var(--space-1); }
.quiet { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
@media (max-width: 640px) {
    .stack { justify-items: end; text-align: end; }
}
</style>
