<script setup>
/* Said above every page about companies whose work somebody stopped: what is shown is what was there then. */
import { computed } from 'vue';
import AlertBanner from '../AlertBanner.vue';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { formatList } from '../../lib/format.js';
import { useCompaniesInView } from '../../composables/useEnterpriseView.js';
import { useI18n } from '../../i18n/index.js';

const { tn, locale } = useI18n();
const inView = useCompaniesInView();
const stopped = computed(() => inView.value.filter(({ state }) => state === 'stopped').map((one) => asWritten(inLocale(one, 'name', locale.value))));
</script>

<template>
  <AlertBanner v-if="stopped.length > 0" :body="tn('enterprise.base.area.stopped', stopped.length, { companies: formatList(stopped, locale) })" />
</template>
