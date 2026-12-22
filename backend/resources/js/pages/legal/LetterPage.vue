<script setup>
import LegalPage from '../../components/legal/LegalPage.vue';
import { useI18n } from '../../i18n/index.js';

const { t } = useI18n();
</script>

<template>
  <LegalPage :title="t('legal.letter.title')" :subtitle="t('legal.letter.subtitle')" entity />
</template>
