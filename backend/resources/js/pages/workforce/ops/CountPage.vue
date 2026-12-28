<script setup>
/* The list behind one number of the tower, by the very query it was counted with: how it is worked out, how many there are now, and each of them. */
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import ApprovalRow from '../../../components/workforce/shared/ApprovalRow.vue';
import OrderRow from '../../../components/workforce/shared/OrderRow.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import ScheduleRow from '../../../components/workforce/ops/ScheduleRow.vue';
import SinceWhen from '../../../components/workforce/shared/SinceWhen.vue';
import StateMark from '../../../components/workforce/shared/StateMark.vue';
import OpenableName from '../../../components/OpenableName.vue';
import TablePager from '../../../components/TablePager.vue';
import WhoLine from '../../../components/workforce/shared/WhoLine.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { asRow, hereOf } from '../../../lib/workforce/gov.js';
import { asWritten, inLocale, saidIn } from '../../../lib/bilingual.js';
import { formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceList } from '../../../composables/useWorkforceList.js';

const { t, tn, locale } = useI18n();
const router = useRouter();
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
      <p v-if="meta" class="total"><strong>{{ isolateFigures(tn('workforce.ops.list.total', meta.total)) }}</strong> <SinceWhen :as-of="meta.as_of" /></p>
      <WorkforceRegion quiet :title="title" :is-empty="() => rows.length === 0" :empty="word('none')">
        <ul class="rows">
          <template v-if="kind === 'work'"><OrderRow v-for="row in rows" :key="row.id" :order="orderOf(row)"><p v-if="row.others?.length > 0" class="others">{{ isolateFigures(word('others', { names: othersOf(row) })) }}</p></OrderRow></template>
          <template v-else-if="kind === 'approvals'"><ApprovalRow v-for="row in rows" :key="row.id" :approval="asRow(row, t, locale)" @open="(id) => router.push(`/workforce/approvals/${id}`)" /></template>
          <template v-else-if="kind === 'schedules'"><ScheduleRow v-for="row in rows" :key="row.id" :schedule="row" /></template>
          <li v-for="row in kind === 'employees' ? rows : []" :key="row.id" class="line"><WhoLine :who="employeeOf(row)" /><StateMark of="deployment" :state="row.state" /></li>
          <li v-for="row in ['quality', 'projects'].includes(kind) ? rows : []" :key="row.id" class="line">
            <OpenableName v-if="saidIn(row.title, locale)" :to="hereOf(row.to)"><bdi>{{ saidIn(row.title, locale) }}</bdi></OpenableName><span v-else>{{ word('closedLook') }}</span>
            <span class="line__more"><StateMark :of="kind === 'quality' ? 'look' : 'project'" :state="row.state" /><SinceWhen v-if="row.at" :since="row.at" /></span>
          </li>
        </ul>
        <TablePager v-if="meta && meta.total > 25" :meta="meta" @page="(page) => set({ page })" @per-page="(size) => set({ per_page: size })" />
      </WorkforceRegion>
    </RecordState>
  </WorkforcePage>
</template>

<style scoped>
.total { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-4); margin: 0 0 var(--space-3); font-size: var(--type-2); line-height: var(--leading-body); color: var(--text); }
.rows { margin: 0; padding: var(--space-1) var(--space-4); list-style: none; background: var(--surface); border-radius: var(--radius-lg); }
.others { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.line { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); padding: var(--space-3) 0; border-block-end: 1px solid var(--border); font-size: var(--type-2); line-height: var(--leading-body); overflow-wrap: anywhere; }
.line:last-child { border-block-end: 0; }
.line__more { display: inline-flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); }
</style>
