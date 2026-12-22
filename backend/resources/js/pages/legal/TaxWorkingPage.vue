<script setup>
/*
 * A working somebody kept. Its figures are the ones it was kept with, whatever the books and the
 * rules say now; it is done again from its own steps each time it is opened, and says whether it
 * still comes to them.
 */
import { computed } from 'vue';
import BackLink from '../../components/legal/BackLink.vue';
import FactList from '../../components/legal/FactList.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ResourceState from '../../components/ResourceState.vue';
import UiButton from '../../components/UiButton.vue';
import WorkingBody from '../../components/legal/tax/WorkingBody.vue';
import { exportsApi, taxFigures as api } from '../../api/endpoints.js';
import { useDownload } from '../../composables/useDownload.js';
import { useRecordId } from '../../composables/useLegalScope.js';
import { useResource } from '../../composables/useResource.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { tokenOf } from '../../lib/download.js';
import { formatDate, formatDateRange, formatNumber } from '../../lib/format.js';
import { resultOf } from '../../lib/taxWorking.js';
import { useAuthStore } from '../../stores/auth.js';
import { useI18n } from '../../i18n/index.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const id = useRecordId('working');
const opened = useResource((signal) => api.opened(id.value, signal), { immediate: true });
const kept = computed(() => opened.data.value.data);
const word = (key, params) => t(`legal.taxWork.working.${key}`, params);

const title = computed(() => (opened.data.value
    ? word('keptTitle', { what: t(`legal.taxWork.kind.${kept.value.kind}`), period: formatDateRange(kept.value.from, kept.value.to, locale.value) })
    : t('legal.tax.title')));
const company = computed(() => auth.companies.find((one) => one.id === kept.value.company_id)?.name ?? inLocale(kept.value.legal_entity, 'name', locale.value));
const day = (on) => formatDate(on, locale.value);
const facts = computed(() => [
    { key: 'entity', label: word('entity'), value: asWritten(inLocale(kept.value.legal_entity, 'name', locale.value)) },
    { key: 'books', label: t('legal.filing.books'), value: company.value },
    { key: 'kept', label: word('kept'), sentence: true, value: word('keptOn', { on: day(kept.value.kept_at), name: asWritten(kept.value.kept_by ?? '') }) },
]);
const moved = computed(() => Object.values(kept.value.again).filter(({ agrees }) => !agrees).length);

const { fetching, download } = useDownload();
const makeWorkpaper = () => download(
    async () => exportsApi.download(tokenOf((await api.makeWorkpaper(id.value)).data.download_url)),
    `tax-workpaper-${id.value}`, 'workpaper',
);
</script>

<template>
  <LegalPage :title="title" :subtitle="word('keptSubtitle')">
    <template #actions>
      <UiButton v-if="opened.data.value?.data.may_export" size="sm" :loading="fetching === 'workpaper'" :title="word('workpaperBody')" @click="makeWorkpaper">{{ word('workpaper') }}</UiButton>
    </template>
    <BackLink :to="{ name: 'legal.taxWorkings' }" :label="word('back')" />

    <ResourceState :resource="opened" :rows="8">
      <LeadFigure :label="word('lead')" :metric="resultOf(kept.working)">
        <template #answer>
          <p class="again" :class="{ 'again--moved': moved > 0 }">{{ moved === 0 ? word('agrees') : tn('legal.taxWork.working.disagrees', moved, { n: formatNumber(moved, { locale }) }) }}</p>
        </template>
        <FactList :facts="facts" />
      </LeadFigure>
      <p v-if="kept.may_export" class="note">{{ word('workpaperBody') }}</p>
      <WorkingBody :working="kept.working" :company="company" :rules="kept.rules" />
    </ResourceState>
  </LegalPage>
</template>

<style scoped>
.again { margin: 8px 0 0; font-size: 14px; font-weight: 600; color: var(--positive-text); }
.again--moved { color: var(--danger-text); }
.note { margin: 0; font-size: 13px; line-height: 1.7; color: var(--text-muted); }
</style>
