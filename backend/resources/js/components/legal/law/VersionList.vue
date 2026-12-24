<script setup>
/* Every version of a pack: the days it covers, where it has got to, and what it waits for. */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import OpenableName from '../../OpenableName.vue';
import StatusChip from '../../StatusChip.vue';
import { isolateFigures } from '../../figureText.js';
import { formatNumber } from '../../../lib/format.js';
import { said } from '../../../lib/legalDuty.js';
import { VERSION_TONES } from '../../../lib/legalLaw.js';
import { daysCovered } from '../../../lib/legalSources.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    versions: { type: Array, required: true },
    /** The one drawn beneath the list. */
    shown: { type: Number, default: null },
    /** `(version) => address` of the page with that version open. Without it the list is only read. */
    addressOf: { type: Function, default: null },
});

const { t, locale } = useI18n();
const columns = computed(() => [
    { key: 'version_label', label: t('legal.law.version'), primary: true },
    { key: 'days', label: t('legal.source.applies') },
    { key: 'status', label: t('legal.place.standing') },
    props.addressOf && { key: 'next', label: t('legal.law.waitsFor'), prose: true },
    { key: 'rules', label: t('legal.place.rules'), numeric: true },
].filter(Boolean));
const standing = (row) => (row.withdrawn_at ? t('legal.law.withdrawn') : said(row.worded, locale.value));
</script>

<template>
  <DataTable :columns="columns" :rows="versions" :row-to="addressOf">
    <template #cell-version_label="{ row }">
      <OpenableName v-if="addressOf" :to="addressOf(row)" class="name" :aria-current="row.id === shown ? 'true' : undefined" @click.stop><bdi>{{ row.version_label }}</bdi></OpenableName>
      <bdi v-else>{{ row.version_label }}</bdi>
    </template>
    <template #cell-days="{ row }">{{ isolateFigures(daysCovered(row.effective_from, row.effective_to, { t, locale })) }}</template>
    <template #cell-status="{ row }"><StatusChip :tone="row.withdrawn_at ? 'danger' : VERSION_TONES[row.status] ?? 'neutral'" :label="standing(row)" /></template>
    <template #cell-next="{ row }">
      <span v-if="row.path?.next">{{ said(row.path.next, locale) }}</span>
      <span v-else class="quiet">{{ t('legal.law.nothingWaits') }}</span>
    </template>
    <template #cell-rules="{ row }">{{ formatNumber(row.rule_versions_count, { locale }) }}</template>
  </DataTable>
</template>

<style scoped>
.name { font-weight: 600; color: var(--text); text-decoration: none; }
.name:hover, .name[aria-current] { color: var(--brand-ink); }
.name[aria-current] { text-decoration: underline; text-underline-offset: 3px; }
.quiet { color: var(--text-muted); }
</style>
