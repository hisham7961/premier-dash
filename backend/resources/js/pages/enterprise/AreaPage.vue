<script setup>
/*
 * One of the nine areas of the center. The server says whether it is open to this reader and what stands in it; while
 * nothing does, the page says why and where the first step is. The tower shows the other areas and the companies as well.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import AreasOfTheCenter from '../../components/enterprise/AreasOfTheCenter.vue';
import CompaniesOfTheCenter from '../../components/enterprise/CompaniesOfTheCenter.vue';
import EnterprisePage from '../../components/enterprise/EnterprisePage.vue';
import OpenableLink from '../../components/legal/OpenableLink.vue';
import StateBlock from '../../components/StateBlock.vue';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { formatList } from '../../lib/format.js';
import { useCompaniesInView } from '../../composables/useEnterpriseView.js';
import { useEnterpriseStore } from '../../stores/enterprise.js';
import { useI18n } from '../../i18n/index.js';

const { t, locale } = useI18n();
const store = useEnterpriseStore();
const { key } = useRoute().meta.page;
const inView = useCompaniesInView();

const area = computed(() => store.told?.data?.areas.find((one) => one.key === key) ?? null);
const isTower = key === 'tower';
const companies = computed(() => formatList(inView.value.map((one) => asWritten(inLocale(one, 'name', locale.value))), locale.value));
const hasSource = computed(() => inView.value.some(({ sources }) => sources > 0));
const said = (words) => words?.[locale.value] ?? words?.en ?? null;
</script>

<template>
  <EnterprisePage :title="t(`enterprise.base.pages.${key}`)" :subtitle="said(area?.about)">
    <StateBlock v-if="area === null" state="missing" :title="t('enterprise.base.area.missing')" />
    <StateBlock v-else-if="area.state === 'closed'" state="forbidden" :title="t('enterprise.base.area.closed')" :body="said(area.needs)" />
    <StateBlock
      v-else-if="area.state === 'empty'" state="empty" :title="t('enterprise.base.area.emptyTitle')"
      :body="t(hasSource ? 'enterprise.base.area.noView' : 'enterprise.base.area.noSource', { companies })"
    >
      <OpenableLink v-if="!hasSource && key !== 'integrations'" class="area__way" to="/enterprise/integrations">{{ t('enterprise.base.area.toIntegrations') }}</OpenableLink>
    </StateBlock>
    <ul v-else class="area__views">
      <li v-for="view in area.views" :key="view.key"><h2>{{ said(view.title) }}</h2><p>{{ said(view.about) }}</p></li>
    </ul>

    <template v-if="isTower && store.told">
      <AreasOfTheCenter :areas="store.told.data.areas" />
      <CompaniesOfTheCenter :companies="store.companies" />
    </template>
  </EnterprisePage>
</template>

<style scoped>
.area__way { display: inline-flex; align-items: center; min-height: 40px; color: var(--brand-ink); font-weight: 600; }
.area__views { list-style: none; margin: 0; padding: 0; }
.area__views li { padding: 12px 0; border-block-start: 1px solid var(--border); }
.area__views h2 { margin: 0; font-size: 15px; font-weight: 600; color: var(--text); }
.area__views p { margin: 4px 0 0; font-size: 13.5px; line-height: 1.6; color: var(--text-muted); }
</style>
