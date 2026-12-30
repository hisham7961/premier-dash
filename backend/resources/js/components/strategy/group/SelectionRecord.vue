<script setup>
/* A choice of companies that is kept: who is in it, each by its name and a way to what is known of it. */
import Gripping from '../../layout/Gripping.vue';
import OpenableName from '../../OpenableName.vue';
import Tile from '../../layout/Tile.vue';
import { formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { pageOf } from '../../../lib/strategy/group.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ record: { type: Object, required: true } });
const { t, locale } = useI18n();
</script>

<template>
  <Gripping form="step" :wide="8" :rows="[320, 0]">
    <template #lead="{ grips }">
      <Tile rank="lead" :title="t('strategy.group.record.companies')" :period="formatNumber(record.companies.length, { locale })" :wide="12" :grips="grips">
        <ul class="chosen"><li v-for="one in record.companies" :key="one.id"><OpenableName :to="pageOf('/strategy/knowledge', one.id)"><bdi>{{ inLocale(one, 'name', locale) }}</bdi></OpenableName></li></ul>
      </Tile>
    </template>
    <template #beside="{ grips }"><slot name="beside" :grips="grips" /></template>
  </Gripping>
</template>

<style scoped>
.chosen { display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; font-size: var(--type-5); font-weight: var(--weight-name); line-height: var(--leading-head); }
.chosen li { overflow-wrap: anywhere; }
@media (max-width: 719px) { .chosen { font-size: var(--type-4); } }
</style>
