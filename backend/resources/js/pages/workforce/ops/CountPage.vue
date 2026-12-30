<script setup>
/* The list behind one number of the tower, by the very query it was counted with: how it is worked out, how many there are now, and each of them. */
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import ApprovalRow from '../../../components/workforce/shared/ApprovalRow.vue';
import DotCount from '../../../components/layout/DotCount.vue';
import FigureText from '../../../components/ui/FigureText.vue';
import LineRows from '../../../components/workforce/shared/LineRows.vue';
import OneLine from '../../../components/workforce/shared/OneLine.vue';
import OrderRow from '../../../components/workforce/shared/OrderRow.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import ScheduleRow from '../../../components/workforce/ops/ScheduleRow.vue';
import SinceWhen from '../../../components/workforce/shared/SinceWhen.vue';
import StateMark from '../../../components/workforce/shared/StateMark.vue';
import TablePager from '../../../components/TablePager.vue';
import Tile from '../../../components/layout/Tile.vue';
import WhoHolds from '../../../components/workforce/ops/WhoHolds.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { asRow, hereOf } from '../../../lib/workforce/gov.js';
import { asWritten, inLocale, saidIn } from '../../../lib/bilingual.js';
import { formatDateTime, formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { heldBy, keyOf } from '../../../lib/workforce/way.js';
import { theUsual } from '../../../lib/sameForAll.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceList } from '../../../composables/useWorkforceList.js';

const { t, locale } = useI18n();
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
/** With whom they lie is drawn of the whole list and never of one page of it. */
const held = computed(() => (meta.value && meta.value.total === rows.value.length ? heldBy(rows.value, kind.value, employeeOf) : []));
const chosen = ref(null);
const shown = computed(() => (held.value.some(({ key }) => key === chosen.value) ? rows.value.filter((row) => keyOf(row, kind.value) === chosen.value) : rows.value));
/** What came of the last time of a schedule, where nothing else hangs on it: a time that became work is told with its work. */
const lastOf = ({ last }) => (last && !last.order && !last.project ? JSON.stringify([last.came_to, last.why]) : null);
/** What every row says, or nearly every one, is said once under them. */
const usual = computed(() => {
    const all = (value) => (rows.value.length > 1 && new Set(rows.value.map((row) => JSON.stringify(value(row) ?? null))).size === 1 ? value(rows.value[0]) ?? null : null);
    if (kind.value === 'work') return { of: 'order', stage: all(({ stage }) => stage), why: all(({ stage }) => stage) ? inLocale(all(({ why }) => why), 'text', locale.value) : null, isAll: true };
    if (kind.value === 'schedules') { const key = theUsual(rows.value.map(lastOf)); return { key, last: key === null ? null : rows.value.find((row) => lastOf(row) === key).last, isAll: rows.value.every((row) => lastOf(row) === key) }; }
    const state = theUsual(rows.value.map((row) => row.state ?? null));

    return { of: { employees: 'deployment', quality: 'look', projects: 'project' }[kind.value], state, isAll: rows.value.every((row) => row.state === state) };
});
const employeeOf = (row) => ({ ...row, id: `d${row.id}`, being: 'ai', department: row.department?.name ?? null, department_ar: row.department?.name_ar ?? null, look: { cast: row.look?.cast ?? null }, to: `/workforce/employees/${row.id}` });
</script>

<template>
  <WorkforcePage :title="title" :subtitle="isKnown ? t(`workforce.ops.how.${count}`) : null">
    <RecordState :resource="resource" :rows="6" :title="t('workforce.ops.pages.count')" :body="word('notThere')">
      <Tile v-if="meta" rank="lead" :title="word('now')" :period="isolateFigures(t('workforce.parts.when.asOf', { when: formatDateTime(meta.as_of, locale) }))" class="lead" :class="{ 'lead--low': held.length === 0 }">
        <div class="total">
          <strong class="total__many"><FigureText :value="meta.total" kind="count" /></strong>
          <WhoHolds v-if="held.length > 0" v-model="chosen" :held="held" :label="word(kind === 'employees' ? 'byDepartment' : 'withWhom')" class="total__held" />
          <DotCount v-else-if="meta.total > 0" :count="meta.total" :lines="2" class="total__held" />
        </div>
      </Tile>
      <WorkforceRegion quiet :title="title" :is-empty="() => rows.length === 0" :empty="word('none')">
        <LineRows :label="title" :two="['employees', 'quality', 'projects'].includes(kind)">
          <template v-if="kind === 'work'"><OrderRow v-for="row in shown" :key="row.id" :order="orderOf(row)" :usual="usual"><p v-if="row.others?.length > 0" class="others">{{ isolateFigures(word('others', { names: othersOf(row) })) }}</p></OrderRow></template>
          <template v-else-if="kind === 'approvals'"><ApprovalRow v-for="row in rows" :key="row.id" :approval="asRow(row, t, locale)" @open="toRequest" /></template>
          <template v-else-if="kind === 'schedules'"><ScheduleRow v-for="row in shown" :key="row.id" :schedule="row" :last-is-usual="usual.last !== null && lastOf(row) === usual.key" /></template>
          <OneLine v-for="row in kind === 'employees' ? shown : []" :key="row.id" :who="employeeOf(row)" :name="inLocale(row, 'name', locale)" :to="employeeOf(row).to">
            <template #under><bdi v-for="one in [inLocale(row, 'title', locale), inLocale(row.department, 'name', locale)].filter(Boolean)" :key="one">{{ one }}</bdi></template>
            <template #end><StateMark of="deployment" :state="row.state" :class="{ 'sr-only': usual.state === row.state }" /></template>
          </OneLine>
          <OneLine v-for="row in ['quality', 'projects'].includes(kind) ? rows : []" :key="row.id" :name="saidIn(row.title, locale) ?? word('closedLook')" :to="saidIn(row.title, locale) ? hereOf(row.to) : null">
            <template v-if="row.at" #under><SinceWhen :since="row.at" /></template>
            <template #end><StateMark :of="kind === 'quality' ? 'look' : 'project'" :state="row.state" :class="{ 'sr-only': usual.state === row.state }" /></template>
          </OneLine>
        </LineRows>
        <p v-if="usual.stage || usual.state || usual.last" class="usual">{{ word(usual.isAll ? 'eachIs' : 'mostAre') }} <StateMark v-if="usual.last" of="turn" :state="usual.last.came_to" :why="saidIn(usual.last.why, locale)" /><StateMark v-else :of="usual.of" :state="usual.stage ?? usual.state" :why="usual.why" /></p>
        <TablePager v-if="meta && meta.total > 25" :meta="meta" @page="(page) => set({ page })" @per-page="(size) => set({ per_page: size })" />
      </WorkforceRegion>
    </RecordState>
  </WorkforcePage>
</template>

<style scoped>
.total { display: flex; flex-wrap: wrap; align-items: flex-start; gap: var(--space-3) var(--space-7); }
.lead--low .total { align-items: center; }
.total__many { font-size: var(--type-7); line-height: var(--leading-tight); font-weight: var(--weight-lead); }
.total__held { flex: 1 1 300px; min-inline-size: 0; }
.usual { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-2); margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.others { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
</style>
