<script setup>
/* Tasks that stopped because nobody allowed the money for them, or because a limit has no room left. */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import OpenableName from '../../OpenableName.vue';
import DueDay from '../shared/DueDay.vue';
import UiButton from '../../UiButton.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { pageOfEmployee, pageOfOrder } from '../../../lib/workforce/cost.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';

defineProps({
    orders: { type: Array, required: true },
    /** How many there are, where the list shows the first of them. */
    all: { type: Number, required: true },
    /** Some may need a right its reader lacks. They are neither listed nor counted. */
    mayBeMore: { type: Boolean, default: false },
    /** Whether this reader may ask for the money. */
    mayAsk: { type: Boolean, default: false },
});
const { t, locale } = useI18n();
const opens = useOpenable();
const way = computed(() => opens('/workforce/costs/budgets'));
const say = (key, words) => t(`workforce.cost.waits.${key}`, words);
const count = (value) => formatNumber(value, { locale: locale.value });
const columns = computed(() => ['task', 'who', 'why', 'since', 'due'].map((key) => ({ key, label: say(key), nowrap: ['since', 'due'].includes(key), prose: key === 'why' })));
</script>

<template>
  <WorkforceRegion :title="say('title')" :subtitle="mayBeMore ? t('workforce.cost.load.more') : null" :is-empty="() => orders.length === 0" :empty="say('none')" framed>
    <template v-if="mayAsk && way" #actions><UiButton variant="signal" :to="way">{{ t('workforce.cost.off.set') }}</UiButton></template>
    <DataTable :columns="columns" :rows="orders" row-key="order" :most="5">
      <template #cell-task="{ row }"><OpenableName :to="pageOfOrder(row.order)"><bdi>{{ row.title ?? t('workforce.cost.numbered.order', { n: row.order }) }}</bdi></OpenableName></template>
      <template #cell-who="{ row }"><OpenableName v-if="row.deployment" :to="pageOfEmployee(row.deployment)"><bdi>{{ inLocale(row, 'employee', locale) }}</bdi></OpenableName><bdi v-else-if="row.person">{{ row.person }}</bdi><template v-else>{{ say('nobody') }}</template></template>
      <template #cell-why="{ row }">{{ inLocale(row.said, 'text', locale) }}</template>
      <template #cell-since="{ row }">{{ row.since ? formatDateTime(row.since, locale) : say('noTime') }}</template>
      <template #cell-due="{ row }"><DueDay alone :on="row.due_on" :late="row.is_overdue" :none="say('noDue')" /></template>
    </DataTable>
    <p v-if="all > orders.length" class="note">{{ say('some', { shown: count(orders.length), all: count(all) }) }}</p>
  </WorkforceRegion>
</template>

<style scoped>
.note { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
