<script setup>
/* Templates, a row each: what it is, how it stands and what is still open, and who wrote last. */
import StatusChip from '../../StatusChip.vue';
import { formatDateTime, formatList, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { titleOf } from '../../../lib/legalWords.js';
import { toneOf } from '../../../lib/contractTexts.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ rows: { type: Array, required: true } });

const { t, tn, locale } = useI18n();
const open = (row) => ({ name: 'legal.contractText', params: { text: row.id }, query: { entity: row.legal_entity_id } });
const number = (value) => formatNumber(value, { locale: locale.value });

const about = (row) => [
    inLocale(row.contract_type_label, 'name', locale.value),
    inLocale(row.language_label, 'name', locale.value),
].filter(Boolean);
const still = (row) => [
    row.version_in_use !== null && row.version_in_use !== row.version && t('legal.contractText.says.stillUsed', { n: number(row.version_in_use) }),
    row.by_model > 0 && tn('legal.contractText.modelCount', row.by_model),
].filter(Boolean);
</script>

<template>
  <ul class="rows">
    <li v-for="row in rows" :key="row.id">
      <div class="rows__top">
        <router-link :to="open(row)" class="rows__name"><bdi>{{ titleOf(row, locale) ?? t('legal.document.nameWithheld') }}</bdi></router-link>
        <StatusChip :tone="toneOf(row)" :label="inLocale(row.state_label, 'name', locale)" />
      </div>
      <p v-for="line in still(row)" :key="line" class="rows__still">{{ isolateFigures(line) }}</p>
      <p>{{ isolateFigures(formatList(about(row), locale)) }}</p>
      <p class="rows__last"><template v-if="row.by_the_officer">{{ t('legal.officer.title') }}</template><bdi v-else-if="row.written_by">{{ row.written_by }}</bdi> {{ isolateFigures(formatDateTime(row.written_at, locale)) }}</p>
    </li>
  </ul>
</template>

<style scoped>
.rows { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 20rem), 1fr)); gap: var(--space-4) var(--space-6); margin: 0; padding: 0; list-style: none; }
.rows li { min-width: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); overflow-wrap: anywhere; }
.rows p { margin: 0; }
.rows__top { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 0 var(--space-3); }
.rows__name { font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); text-decoration: none; }
.rows__name:hover { text-decoration: underline; }
.rows__still { color: var(--text-2); }
</style>
