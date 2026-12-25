<script setup>
/* Tasks that stopped because nobody allowed the money for them, or because a limit has no room left. */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import OpenableName from '../../OpenableName.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { formatDate, formatDateTime } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { pageOfEmployee, pageOfOrder } from '../../../lib/workforce/cost.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ orders: { type: Array, required: true } });
const { t, locale } = useI18n();
const say = (key) => t(`workforce.cost.waits.${key}`);
const columns = computed(() => ['task', 'who', 'why', 'since', 'due'].map((key) => ({ key, label: say(key), nowrap: ['since', 'due'].includes(key), prose: key === 'why' })));
</script>

<template>
  <WorkforceRegion :title="say('title')" :is-empty="() => orders.length === 0" :empty="say('none')" framed>
    <template #actions><slot name="actions" /></template>
    <DataTable :columns="columns" :rows="orders" row-key="order" :most="5">
      <template #cell-task="{ row }"><OpenableName :to="pageOfOrder(row.order)"><bdi>{{ row.title ?? t('workforce.cost.numbered.order', { n: row.order }) }}</bdi></OpenableName></template>
      <template #cell-who="{ row }"><OpenableName v-if="row.deployment" :to="pageOfEmployee(row.deployment)"><bdi>{{ inLocale(row, 'employee', locale) }}</bdi></OpenableName><template v-else>{{ say('nobody') }}</template></template>
      <template #cell-why="{ row }">{{ inLocale(row.said, 'text', locale) }}</template>
      <template #cell-since="{ row }">{{ row.since ? formatDateTime(row.since, locale) : say('noTime') }}</template>
      <template #cell-due="{ row }">{{ row.due_at ? formatDate(row.due_at, locale) : say('noDue') }}</template>
    </DataTable>
  </WorkforceRegion>
</template>
