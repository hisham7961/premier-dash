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
const stopped = computed(() => companies.value.map((one) => asWritten(inLocale(one, 'name', locale.value))));
/* A name that ends in a stop ("W.L.L.") closes the sentence it stands at the end of. */
const names = computed(() => formatList(stopped.value, locale.value).replace(/\.(?=[\u2066-\u2069\u200e\u200f]*$)/, ''));
</script>

<template>
  <AlertBanner v-if="stopped.length > 0" :body="tn('enterprise.base.area.stopped', stopped.length, { companies: names })">
    <template v-if="route.path !== AT" #actions><OpenableLink class="stopped__way" :to="{ path: AT, query: { entity: companies[0].id } }">{{ t('enterprise.center.stops.now') }}</OpenableLink></template>
  </AlertBanner>
</template>

<style scoped>
.stopped__way { display: inline-flex; align-items: center; min-block-size: 32px; font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text); text-decoration-line: underline; text-underline-offset: 4px; }
</style>
