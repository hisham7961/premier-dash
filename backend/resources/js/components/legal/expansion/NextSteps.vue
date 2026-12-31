<script setup>
/*
 * Remarks one under the other in the order they matter, each with what it rests on folded under it, so that
 * a reader can check it before doing it.
 */
import FirstFew from '../../../components/FirstFew.vue';
import RestsOn from './RestsOn.vue';
import { isolateFigures } from '../../figureText.js';
import { formatNumber } from '../../../lib/format.js';
import { inLanguage } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';
import { useNarrow } from '../../../composables/useNarrow.js';

defineProps({
    /** `{ key, statement, statement_ar, rests_on }`. */
    remarks: { type: Array, required: true },
    company: { type: Number, default: null },
});

const { t, locale } = useI18n();
/** In a hand the first two of each place are read, or the second place begins screens further down. */
const narrow = useNarrow();
</script>

<template>
  <FirstFew v-slot="{ rows }" :rows="remarks" :most="narrow ? 2 : 4">
  <ol class="steps">
    <li v-for="remark in rows" :key="remark.key">
      <p class="steps__says">{{ isolateFigures(inLanguage(locale, remark.statement, remark.statement_ar)) }}</p>
      <details v-if="remark.rests_on.length > 0" class="steps__rests">
        <summary>{{ t('legal.expansion.next.restsOn') }} <span>{{ formatNumber(remark.rests_on.length, { locale }) }}</span></summary>
        <RestsOn :on="remark.rests_on" :company="company" />
      </details>
    </li>
  </ol>
  </FirstFew>
</template>

<style scoped>
.steps {
    container-type: inline-size;
    margin: 0;
    padding: 0;
    list-style: none;
}
.steps > li { display: grid; gap: var(--space-2) var(--space-5); padding: var(--space-3) 0; }
.steps__says { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text); overflow-wrap: anywhere; }
.steps__rests { font-size: var(--type-1); color: var(--text-2); }
.steps__rests summary { width: fit-content; padding-block: var(--space-1); cursor: pointer; }
.steps__rests summary:hover { color: var(--text); }
.steps__rests[open] summary { margin-block-end: var(--space-2); }
</style>
