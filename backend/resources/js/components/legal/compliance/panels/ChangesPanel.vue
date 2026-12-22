<script setup>
/* Published texts that no longer read as they did when they were approved, and that nobody has read again. */
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import DataTable from '../../../DataTable.vue';
import LeadFigure from '../../../LeadFigure.vue';
import PageSection from '../../../PageSection.vue';
import ResourceState from '../../../ResourceState.vue';
import { compliance as api } from '../../../../api/endpoints.js';
import { useEntityResource } from '../../../../composables/useLegalScope.js';
import { useI18n } from '../../../../i18n/index.js';
import { isBuilt, said } from '../../../../lib/compliance.js';
import { formatDateTime } from '../../../../lib/format.js';

defineProps({ entity: { type: Number, required: true } });

const { t, locale } = useI18n();
const router = useRouter();

const changes = useEntityResource((entity, signal) => api.changesInTheLaw(signal));
const waiting = computed(() => ({ state: 'ok', value: String(changes.data.value?.data.length ?? 0) }));

const columns = computed(() => [
    { key: 'source', label: t('legal.compliance.change.source'), primary: true },
    { key: 'checked_at', label: t('legal.compliance.change.seen') },
]);
</script>

<template>
  <ResourceState :resource="changes" :rows="3">
    <LeadFigure :label="t('legal.compliance.change.waiting')" :metric="waiting" kind="count">
      <p class="line">{{ t('legal.compliance.change.notAFinding') }}</p>
      <p v-if="isBuilt(router, '/legal/sources')" class="line"><router-link :to="{ path: '/legal/sources', query: { entity } }" class="link">{{ t('legal.compliance.change.review') }}</router-link></p>
    </LeadFigure>
    <PageSection v-if="changes.data.value.data.length > 0" :title="t('legal.compliance.change.list')" framed>
      <DataTable :columns="columns" :rows="changes.data.value.data">
        <template #cell-source="{ row }"><bdi>{{ said(row.source, locale, 'name') }}</bdi></template>
        <template #cell-checked_at="{ value }">{{ formatDateTime(value, locale) }}</template>
      </DataTable>
    </PageSection>
  </ResourceState>
</template>

<style scoped>
.line { margin: 0; }
.link { color: var(--brand-ink); }
</style>
