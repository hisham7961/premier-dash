<script setup>
/* Who opened this paper or changed it, closed until somebody asks. */
import { formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ document: { type: Object, required: true } });

const { t, locale } = useI18n();
const did = (row) => t(`legal.document.history.${row.action.split('.').pop()}`, {}, t('legal.document.history.other'));
</script>

<template>
  <details v-if="document.access_history.length > 0" class="history">
    <summary>{{ t('legal.document.history.title') }}</summary>
    <ol>
      <li v-for="(row, index) in document.access_history" :key="index">
        <span>{{ did(row) }}</span>
        <span class="history__who"><bdi>{{ row.actor }}</bdi> <time :datetime="row.at">{{ isolateFigures(formatDateTime(row.at, locale)) }}</time></span>
      </li>
    </ol>
  </details>
</template>

<style scoped>
.history { font-size: 14px; }
.history summary { padding-block: 4px; font-size: 16px; font-weight: 600; color: var(--text); cursor: pointer; }
.history ol { margin: 6px 0 0; padding: 0; list-style: none; }
.history li {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    gap: 0 14px;
    padding-block: 7px;
    line-height: 1.7;
    border-block-end: 1px solid var(--border);
}
.history li:last-child { border-block-end: 0; }
.history__who { display: inline-flex; flex-wrap: wrap; gap: 0 10px; min-width: 0; font-size: 13px; color: var(--text-muted); overflow-wrap: anywhere; }
</style>
