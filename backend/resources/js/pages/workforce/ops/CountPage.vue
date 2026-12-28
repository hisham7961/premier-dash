<script setup>
/* The list behind one number of the tower, by the very query it was counted with: how it is worked out, how many there are now, and each of them. */
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import ApprovalRow from '../../../components/workforce/shared/ApprovalRow.vue';
import FigureText from '../../../components/ui/FigureText.vue';
import LineRows from '../../../components/workforce/shared/LineRows.vue';
import OneLine from '../../../components/workforce/shared/OneLine.vue';
import OrderRow from '../../../components/workforce/shared/OrderRow.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import ScheduleRow from '../../../components/workforce/ops/ScheduleRow.vue';
import SinceWhen from '../../../components/workforce/shared/SinceWhen.vue';
import StateMark from '../../../components/workforce/shared/StateMark.vue';
import TablePager from '../../../components/TablePager.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { asRow, hereOf } from '../../../lib/workforce/gov.js';
import { asWritten, inLocale, saidIn } from '../../../lib/bilingual.js';
import { formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceList } from '../../../composables/useWorkforceList.js';

const { t, tn, locale } = useI18n();
const router = useRouter();
const openable = useOpenable();
const toRequest = (id) => { const to = openable(`/workforce/approvals/${id}`); if (to) router.push(to); };
const { count } = useRoute().params;
const word = (key, words) => t(`workforce.ops.list.${key}`, words);
const list = useWorkforceList(async (ask, params) => {
    const { data, meta } = await ask(`/tower/${count}`, params);

    return { data, meta: { ...meta, last_page: meta.pages, per_page: Number(params.per_page ?? 25) } };
});
const { rows, meta, set, resource } = list;
const kind = computed(() => meta.value?.kind);
const isKnown = computed(() => t(`workforce.ops.how.${count}`) !== `workforce.ops.how.${count}`);
const title = computed(() => (isKnown.value ? `${t(`workforce.ops.counts.groups.${count.split('.')[0]}`)}: ${t(`workforce.ops.counts.${count}`)}` : t('workforce.ops.pages.count')));
/** Work that is closed to its reader is counted nowhere; a title the server keeps back all the same is said to be kept back. */
const orderOf = (row) => ({ ...row, title: row.title ?? word('closed'), to: row.title ? hereOf(row.to) : null });
const othersOf = (row) => formatList((row.others ?? []).map((one) => asWritten(inLocale(one, 'name', locale.value))), locale.value);
const employeeOf = (row) => ({ ...row, id: `d${row.id}`, being: 'ai', department: row.department?.name ?? null, department_ar: row.department?.name_ar ?? null, look: { cast: row.look?.cast ?? null }, to: `/workforce/employees/${row.id}` });
</script>

<template>
  <WorkforcePage :title="title" :subtitle="isKnown ? t(`workforce.ops.how.${count}`) : null">
    <RecordState :resource="resource" :rows="6" :title="t('workforce.ops.pages.count')" :body="word('notThere')">
      <header v-if="meta" class="total"><strong class="total__many"><FigureText :value="meta.total" kind="count" /></strong><p>{{ isolateFigures(tn('workforce.ops.list.total', meta.total)) }} <SinceWhen :as-of="meta.as_of" /></p></header>
      <WorkforceRegion quiet :title="title" :is-empty="() => rows.length === 0" :empty="word('none')">
        <LineRows :label="title">
          <template v-if="kind === 'work'"><OrderRow v-for="row in rows" :key="row.id" :order="orderOf(row)"><p v-if="row.others?.length > 0" class="others">{{ isolateFigures(word('others', { names: othersOf(row) })) }}</p></OrderRow></template>
          <template v-else-if="kind === 'approvals'"><ApprovalRow v-for="row in rows" :key="row.id" :approval="asRow(row, t, locale)" @open="toRequest" /></template>
          <template v-else-if="kind === 'schedules'"><ScheduleRow v-for="row in rows" :key="row.id" :schedule="row" /></template>
          <OneLine v-for="row in kind === 'employees' ? rows : []" :key="row.id" :who="employeeOf(row)" :name="inLocale(row, 'name', locale)" :to="employeeOf(row).to">
            <template #under><bdi v-for="one in [inLocale(row, 'title', locale), inLocale(row.department, 'name', locale)].filter(Boolean)" :key="one">{{ one }}</bdi></template>
            <template #end><StateMark of="deployment" :state="row.state" /></template>
          </OneLine>
          <OneLine v-for="row in ['quality', 'projects'].includes(kind) ? rows : []" :key="row.id" :name="saidIn(row.title, locale) ?? word('closedLook')" :to="saidIn(row.title, locale) ? hereOf(row.to) : null">
            <template v-if="row.at" #under><SinceWhen :since="row.at" /></template>
            <template #end><StateMark :of="kind === 'quality' ? 'look' : 'project'" :state="row.state" /></template>
          </OneLine>
        </LineRows>
        <TablePager v-if="meta && meta.total > 25" :meta="meta" @page="(page) => set({ page })" @per-page="(size) => set({ per_page: size })" />
      </WorkforceRegion>
    </RecordState>
  </WorkforcePage>
</template>

<style scoped>
.total { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-4); }
.total p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.total__many { font-size: var(--type-6); line-height: var(--leading-tight); font-weight: 300; }
.others { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
</style>
