<script setup>
/*
 * What waits for a decision in an office: first what this reader can answer, then every request with who
 * asked and why it is not theirs. What law and strategy ask stands in the same list and is answered on
 * their own pages.
 */
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import ApprovalRow from '../../../components/workforce/shared/ApprovalRow.vue';
import TablePager from '../../../components/TablePager.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { asRow } from '../../../lib/workforce/gov.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceList } from '../../../composables/useWorkforceList.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, tn, locale } = useI18n();
const router = useRouter();
const word = (key, values) => t(`workforce.gov.approvals.${key}`, values);

const mine = useWorkforceResource((ask) => ask('/approvals', { for: 'me', per_page: 100 }));
const waits = computed(() => mine.data.value?.data ?? []);
const beyond = computed(() => Math.max(0, (mine.data.value?.meta.total ?? 0) - waits.value.length));
const list = useWorkforceList((ask, params) => ask('/approvals', params), ['status', 'of']);
const everything = computed(() => list.rows.value.filter((one) => one.status !== 'pending' || !waits.value.some(({ id }) => id === one.id)));
const isLast = computed(() => everything.value.length === 0 && !list.isNarrowed.value && (list.meta.value?.last_page ?? 1) === 1);

const open = (id) => router.push(`/workforce/approvals/${id}`);
const choices = (keys, name) => [{ value: '', label: word(`${name}.all`) }, ...keys.map((key) => ({ value: key, label: name === 'status' ? t(`workforce.parts.states.approval.${key}`) : word(`${name}.${key}`) }))];
const states = computed(() => choices(['pending', 'approved', 'rejected', 'withdrawn', 'superseded'], 'status'));
const centers = computed(() => choices(['workforce', 'law', 'strategy', 'enterprise', 'business'], 'of'));
</script>

<template>
  <WorkforcePage :title="t('workforce.gov.pages.approvals')" :subtitle="word('subtitle')">
    <WorkforceRegion :title="word('mine')" :resource="mine" :is-empty="() => waits.length === 0" :empty="word('mineNone')" :rows="3">
      <ul class="rows"><ApprovalRow v-for="one in waits" :key="one.id" :approval="asRow(one, t, locale)" @open="open" /></ul>
      <p v-if="beyond > 0" class="more">{{ tn('workforce.gov.approvals.beyond', beyond) }}</p>
    </WorkforceRegion>

    <WorkforceRegion class="others" :title="word('others')" :subtitle="word('othersNote')" :resource="list.resource" :is-empty="() => everything.length === 0" :empty="word(list.isNarrowed.value ? 'noneOfThese' : isLast ? 'othersNone' : 'pageNone')">
      <template #actions>
        <div class="narrow">
          <UiField :label="word('status.label')" for-id="approvals-status"><UiSelect id="approvals-status" :model-value="list.filters.value.status" :options="states" @update:model-value="(status) => list.set({ status })" /></UiField>
          <UiField :label="word('of.label')" for-id="approvals-of"><UiSelect id="approvals-of" :model-value="list.filters.value.of" :options="centers" @update:model-value="(of) => list.set({ of })" /></UiField>
        </div>
      </template>
      <ul class="rows"><ApprovalRow v-for="one in everything" :key="one.id" :approval="asRow(one, t, locale)" @open="open" /></ul>
    </WorkforceRegion>
    <TablePager v-if="list.meta.value" :meta="list.meta.value" @page="(page) => list.set({ page })" @per-page="(size) => list.set({ per_page: size })" />
  </WorkforcePage>
</template>

<style scoped>
.rows { margin: 0; padding: 0; list-style: none; }
.more { margin: var(--space-2) 0 0; font-size: var(--type-1); color: var(--text-muted); }
.narrow { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-2) var(--space-3); inline-size: 400px; max-inline-size: 100%; }
</style>
