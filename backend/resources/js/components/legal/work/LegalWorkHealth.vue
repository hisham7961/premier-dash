<script setup>
/*
 * Whether the legal work is running: what is counted every hour, the number somebody is told from and
 * who that is, and the work that gave up after its last try.
 *
 * What cannot be counted says so. A nought would say that all is well.
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import PageSection from '../../PageSection.vue';
import ResourceState from '../../ResourceState.vue';
import RowList from '../RowList.vue';
import StatusChip from '../../StatusChip.vue';
import { admin } from '../../../api/endpoints.js';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { said } from '../../../lib/legalDuty.js';
import { useI18n } from '../../../i18n/index.js';
import { useResource } from '../../../composables/useResource.js';

const { t, tn, locale } = useI18n();
const words = (key, values) => t(`admin.errors.legalWork.${key}`, values);
const number = (value) => formatNumber(value, { locale: locale.value });

const watched = useResource((signal) => admin.legalWork(signal), { immediate: true });
const rows = computed(() => watched.data.value?.data ?? []);
const days = computed(() => watched.data.value?.meta.days ?? 0);

const columns = computed(() => [
    { key: 'name', label: words('what'), primary: true, prose: true },
    { key: 'count', label: words('now'), numeric: true },
    { key: 'told_from', label: words('from'), numeric: true },
    { key: 'told_to', label: words('who'), prose: true },
]);

const gaveUp = computed(() => (watched.data.value?.gave_up ?? []).map((one) => ({
    key: `${one.work.key}:${one.on}`,
    name: said(one.work, locale.value),
    about: [`${tn('admin.errors.legalWork.times', one.times)}. ${words('last', { when: formatDateTime(one.last_at, locale.value) })}.`],
})));
</script>

<template>
  <PageSection :title="words('title')" :subtitle="words('subtitle')" framed>
    <ResourceState :resource="watched" :rows="5">
      <DataTable :columns="columns" :rows="rows" row-key="key">
        <template #cell-name="{ row }">
          <span class="what">{{ said(row.name, locale) }}</span>
          <span class="quiet">{{ said(row.counts, locale) }}</span>
          <span v-if="row.of_your_entities && row.none_because === null" class="quiet">{{ words('yours') }}</span>
        </template>
        <template #cell-count="{ row }">
          <span v-if="row.count === null" class="quiet">{{ words(row.none_because === 'withheld' ? 'withheld' : 'cannotBeCounted') }}</span>
          <template v-else>
            <bdi>{{ number(row.count) }}</bdi>
            <StatusChip v-if="row.over" tone="danger" :label="words('over')" class="over" />
          </template>
        </template>
        <template #cell-told_from="{ row }"><bdi>{{ number(row.told_from) }}</bdi></template>
        <template #cell-told_to="{ row }">{{ said(row.told_to, locale) }}</template>
      </DataTable>
    </ResourceState>
  </PageSection>

  <PageSection v-if="watched.isReady.value" :title="words('gaveUp')" :subtitle="tn(gaveUp.length > 0 ? 'admin.errors.legalWork.gaveUpBody' : 'admin.errors.legalWork.nobodyGaveUp', days)">
    <RowList v-if="gaveUp.length > 0" :rows="gaveUp" />
  </PageSection>
</template>

<style scoped>
.what { display: block; font-weight: 500; color: var(--text); }
.quiet { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.over { margin-inline-start: var(--space-2); }
</style>
