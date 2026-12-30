<script setup>
/*
 * The reports an adviser was given: those they draw up themselves from the registers of the business, and under them the finished ones that
 * were handed over as a file, each with the days it may be read on. Where nothing of the first kind was given the files lead.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import AskedDays from '../../components/legal/portal/AskedDays.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PaperSheets from '../../components/legal/portal/PaperSheets.vue';
import PortalFrame from '../../components/legal/portal/PortalFrame.vue';
import ReportsPanel from '../../components/legal/compliance/panels/ReportsPanel.vue';
import Tile from '../../components/layout/Tile.vue';
import TileGrid from '../../components/layout/TileGrid.vue';
import UiButton from '../../components/UiButton.vue';
import { formatDate } from '../../lib/format.js';
import { inLocale } from '../../lib/bilingual.js';
import { myEngagement as api } from '../../api/endpoints.js';
import { useComplianceActions } from '../../composables/useComplianceActions.js';
import { useDownload } from '../../composables/useDownload.js';
import { useMyEngagement } from '../../composables/useMyEngagement.js';
import { useI18n } from '../../i18n/index.js';

const { t, locale } = useI18n();
const route = useRoute();
const mine = useMyEngagement();
const drawsUp = computed(() => (mine.engagement.value?.pages ?? []).some((one) => one.startsWith('report:')));
const begins = computed(() => (typeof route.query.report === 'string' ? route.query.report : null));
const actions = useComplianceActions(() => {});

const start = mine.asks((entity, signal) => api.start(entity, signal));
const { fetching, download } = useDownload();
const files = computed(() => (start.data.value?.data.assigned ?? []).filter(({ kind }) => kind === 'report').map((one) => ({
    key: one.id,
    of: one,
    name: inLocale(one, 'title', locale.value) ?? t('legal.adviser.assign.nameWithheld'),
    isShut: !one.copies,
    about: [
        one.purpose,
        !one.copies && t('legal.adviser.assign.toRead'),
    ],
})));
</script>

<template>
  <PortalFrame :title="t('legal.portal.tabs.reports')" :mine="mine" :resource="start" form="step">
    <ReportsPanel v-if="drawsUp" :key="`${mine.entityId.value} ${begins}`" :entity="mine.entityId.value" :actions="actions" :begins="begins" />
    <TileGrid v-if="files.length > 0">
      <Tile :rank="drawsUp ? null : 'lead'" :title="t('legal.portal.reportFiles')" :wide="drawsUp ? 12 : 8">
        <PaperSheets class="files" :rows="files" hue="teal" fills>
          <template #days="{ row: { of: one } }">
            <AskedDays :from="one.given_at" :begins="t('legal.portal.papers.given', { date: formatDate(one.given_at, locale) })" :until="one.until" :ends="t('legal.adviser.assign.until', { date: formatDate(one.until, locale) })" />
          </template>
          <template #acts="{ row: { of: one } }">
            <UiButton v-if="one.copies" size="sm" variant="secondary" :loading="fetching === one.id" @click="download(() => api.reportFile(mine.entityId.value, one.subject_id), inLocale(one, 'title', locale), one.id)">{{ t('legal.portal.papers.take') }}</UiButton>
          </template>
        </PaperSheets>
      </Tile>
      <Tile v-if="!drawsUp" hue="petrol" :title="t('legal.portal.ask.title')" :to="{ name: 'legal.portal.requests', query: { entity: mine.entityId.value } }" :wide="4"><p class="ask">{{ t('legal.portal.assigned.askFor') }}</p></Tile>
    </TileGrid>
    <NothingYet v-if="!drawsUp && files.length === 0" :text="t('legal.portal.assigned.none')" />
  </PortalFrame>
</template>

<style scoped>
.ask { margin: 0; font-size: var(--type-4); line-height: var(--leading-head); }
.files :deep(.asked) { --mark: var(--teal-hue); }
</style>
