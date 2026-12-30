<script setup>
/* Said above every page about companies whose work somebody stopped: what is shown is what was there then. The page that says who stopped it, why, and lets it go on is one press away. */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import AlertBanner from '../AlertBanner.vue';
import OpenableLink from '../legal/OpenableLink.vue';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { formatList } from '../../lib/format.js';
import { useCompaniesInView } from '../../composables/useEnterpriseView.js';
import { useI18n } from '../../i18n/index.js';

const { t, tn, locale } = useI18n();
const route = useRoute();
const AT = '/enterprise/settings/stops';
const inView = useCompaniesInView();
const companies = computed(() => inView.value.filter(({ state }) => state === 'stopped'));
const names = computed(() => companies.value.map((one) => asWritten(inLocale(one, 'name', locale.value))));
</script>

<template>
  <AlertBanner v-if="companies.length > 0" :body="tn('enterprise.base.area.stopped', companies.length, { companies: formatList(names, locale) })">
    <template v-if="route.path !== AT" #actions><OpenableLink class="stopped__way" :to="{ path: AT, query: { entity: companies[0].id } }">{{ t('enterprise.center.stops.now') }}</OpenableLink></template>
  </AlertBanner>
</template>

<style scoped>
.stopped__way { display: inline-flex; align-items: center; min-block-size: 32px; font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text); text-decoration-line: underline; text-underline-offset: 4px; }
</style>
