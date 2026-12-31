<script setup>
/* What a requirement asks in its own words, where that is written, and the entry it is about. */
import RequirementSource from './RequirementSource.vue';
import { recordPlace, said } from '../../../lib/compliance.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    asked: { type: Object, required: true },
    words: { type: Object, required: true },
    workspace: { type: String, required: true },
    entity: { type: Number, required: true },
});
const { t, locale } = useI18n();
</script>

<template>
  <p v-if="said(asked, locale, 'detail')" class="where__detail"><bdi>{{ said(asked, locale, 'detail') }}</bdi></p>
  <RequirementSource :requirement="asked" :words="words" :workspace="workspace" :entity="entity" />
  <p v-if="asked.about" class="where__about">
    {{ t('legal.compliance.requirement.about') }}
    <router-link :to="recordPlace(workspace, asked.module, asked.about.id, entity)" class="where__link"><bdi>{{ said(asked.about, locale) }}</bdi></router-link>
  </p>
</template>

<style scoped>
.where__detail { margin: 0; max-inline-size: 46rem; font-size: var(--type-2); line-height: var(--leading-read); white-space: pre-line; color: var(--text); }
.where__about { margin: 0; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-2); }
.where__link { color: var(--text); text-decoration-line: underline; }
</style>
