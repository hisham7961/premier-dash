<script setup>
/*
 * Registrations with a tax authority, each as the plate it is known by: the tax and the place, its number large enough to be read out
 * over the telephone, and under it since when, and whatever is not in order with it. A registration in force has no word for that.
 *
 *     <RegistrationPlates :rows="[{ key, name, to, whose, number, with, about, state }]" />
 */
import OpenableName from '../../OpenableName.vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ rows: { type: Array, required: true } });
const { t } = useI18n();
const lines = (row) => row.about.filter(Boolean).map((line) => (typeof line === 'string' ? { text: line } : line));
</script>

<template>
  <ul class="plates">
    <li v-for="row in rows" :key="row.key">
      <p class="name"><OpenableName v-if="row.to" :to="row.to"><bdi>{{ row.name }}</bdi></OpenableName><bdi v-else>{{ row.name }}</bdi> <span v-if="row.state" class="state">{{ row.state }}</span></p>
      <p v-if="row.whose" class="says"><bdi>{{ row.whose }}</bdi></p>
      <p v-if="row.number" class="number"><span class="of">{{ t('legal.taxRegister.numberOf') }}</span> <bdi class="num" dir="ltr">{{ row.number }}</bdi></p>
      <p v-else class="number number--none">{{ t('legal.taxRegister.noNumber') }}</p>
      <p v-if="row.with" class="says"><bdi>{{ row.with }}</bdi></p>
      <p v-for="line in lines(row)" :key="line.text" class="says" :class="{ 'says--late': line.tone === 'danger' }">{{ isolateFigures(line.text) }}</p>
    </li>
  </ul>
</template>

<style scoped>
.plates { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 280px), 1fr)); gap: var(--space-6) var(--space-7); margin: 0; padding: 0; list-style: none; }
.plates li { min-width: 0; }
.plates p { margin: 0; }
.name { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); font-size: var(--type-2); font-weight: var(--weight-name); }
.state { font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-2); }
.plates .number { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); margin-block: var(--space-1) var(--space-2); font-size: var(--figure-middle); font-weight: var(--weight-lead); line-height: var(--leading-head); overflow-wrap: anywhere; }
.of { font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-2); }
.number--none { font-size: var(--type-3); font-weight: var(--weight-name); color: var(--text-2); }
.says { max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.says--late { color: var(--critical); font-weight: var(--weight-word); }
</style>
