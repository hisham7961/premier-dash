<script setup>
/*
 * Remarks one under the other in the order they matter, each with what it rests on beside it, so that
 * a reader can check it before doing it.
 */
import FirstFew from '../../../components/FirstFew.vue';
import RestsOn from './RestsOn.vue';
import { isolateFigures } from '../../figureText.js';
import { inLanguage } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** `{ key, statement, statement_ar, rests_on }`. */
    remarks: { type: Array, required: true },
    company: { type: Number, default: null },
});

const { locale } = useI18n();
</script>

<template>
  <FirstFew v-slot="{ rows }" :rows="remarks" :most="4">
  <ol class="steps">
    <li v-for="remark in rows" :key="remark.key">
      <p class="steps__says">{{ isolateFigures(inLanguage(locale, remark.statement, remark.statement_ar)) }}</p>
      <RestsOn v-if="remark.rests_on.length > 0" :on="remark.rests_on" :company="company" />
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
    background: var(--surface);
    border-radius: var(--radius-lg);
}
.steps > li { display: grid; gap: var(--space-2) var(--space-5); padding: var(--space-3) var(--space-4); }
.steps > li + li { border-block-start: 1px solid var(--border); }
.steps__says { margin: 0; max-width: 40rem; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text); overflow-wrap: anywhere; }
@container (min-width: 46rem) {
    .steps > li { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); }
}
</style>
