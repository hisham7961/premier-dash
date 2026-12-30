<script setup>
/* The one file with the work of a year in it, made for whoever is engaged to carry it out. */
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { useI18n } from '../../../i18n/index.js';

defineProps({ wide: { type: Number, default: 4 } });
defineEmits(['make']);
const { t } = useI18n();
</script>

<template>
  <Tile :title="t('legal.adviser.pack.title')" :wide="wide">
    <p class="file">{{ t('legal.adviser.pack.body') }}</p>
    <template #foot><UiButton size="sm" variant="secondary" @click="$emit('make')">{{ t('legal.adviser.pack.act') }}</UiButton></template>
  </Tile>
</template>

<style scoped>
.file { max-inline-size: 46rem; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
</style>
