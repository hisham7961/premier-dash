<script setup>
/* The places whose law reaches into this one, from the nearest outwards, each with the way to its page. */
import OpenableName from '../../OpenableName.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ places: { type: Array, required: true } });

const { t, locale } = useI18n();
</script>

<template>
  <p v-if="places.length > 0" class="around">
    {{ t('legal.place.alsoAbove') }}
    <template v-for="(one, index) in places" :key="one.id">{{ index > 0 ? (locale === 'ar' ? '، ' : ', ') : ' ' }}<OpenableName :to="{ name: 'legal.jurisdiction', params: { place: one.id } }"><bdi>{{ inLocale(one, 'name', locale) }}</bdi></OpenableName></template>
  </p>
</template>

<style scoped>
.around { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.around a { font-weight: var(--weight-name); color: var(--text); }
</style>
