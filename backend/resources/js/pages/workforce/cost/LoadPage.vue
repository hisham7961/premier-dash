<script setup>
/* What waits in an office and who has room for it: the open tasks by where they stand, the next ones, and every AI employee at work. */
import { computed } from 'vue';
import CostTabs from '../../../components/workforce/cost/CostTabs.vue';
import DataTable from '../../../components/DataTable.vue';
import FigureStrip from '../../../components/FigureStrip.vue';
import LeadFigure from '../../../components/LeadFigure.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import OpenableName from '../../../components/OpenableName.vue';
import ResourceState from '../../../components/ResourceState.vue';
import DueDay from '../../../components/workforce/shared/DueDay.vue';
import StateMark from '../../../components/workforce/shared/StateMark.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { formatDateTime, formatList, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { pageOfEmployee, pageOfOrder } from '../../../lib/workforce/cost.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, locale } = useI18n();
const say = (key, words) => t(`workforce.cost.load.${key}`, words);
const load = useWorkforceResource((ask) => ask('/costs/load'));
const now = computed(() => load.data.value?.data ?? null);
const count = (value) => formatNumber(value, { locale: locale.value });
const counted = (key, value, tone) => ({ key, label: say(key), kind: 'count', tone, metric: { state: 'ok', value: String(value) } });

const figures = computed(() => [counted('waiting', now.value.waiting), counted('overdue', now.value.overdue, 'danger'), { ...counted('forMoney', now.value.waits_for_a_budget_in_all, 'warning'), to: '/workforce/costs' }]);
const stages = computed(() => Object.entries(now.value.by_stage).map(([stage, orders]) => ({ id: stage, stage, orders })));
const numeric = (key, label = key) => ({ key, label: say(label), numeric: true, align: 'end' });
const stageColumns = computed(() => [{ key: 'stage', label: say('stage') }, numeric('orders', 'tasks')]);
const nextColumns = computed(() => [{ key: 'title', label: t('workforce.cost.waits.task') }, { key: 'who', label: t('workforce.cost.waits.who') }, { key: 'stage', label: say('stage') }, { key: 'priority', label: say('priority') }, { key: 'due_on', label: t('workforce.cost.waits.due'), nowrap: true }]);
const columns = computed(() => [{ key: 'name', label: say('name') }, { key: 'state', label: say('standing') }, numeric('running'), numeric('waiting', 'queue'), { ...numeric('free'), sentence: true }, { key: 'skills', label: say('skills'), prose: true }]);
const skillsOf = (row) => row.skills.map((one) => inLocale(one, 'name', locale.value) ?? t('workforce.cost.unnamed'));
</script>

<template>
  <WorkforcePage :title="t('workforce.cost.pages.load')" :subtitle="say('subtitle')">
    <CostTabs />
    <ResourceState :resource="load" :rows="6">
      <NothingYet v-if="now && now.open === 0 && now.employees.length === 0" shape="columns" :text="`${say('nothingOpen')}.`" :means="say('noEmployees')"><OpenableLink to="/workforce/studio">{{ t('workforce.office.toStudio') }}</OpenableLink></NothingYet>
      <div v-else-if="now" class="parts">
        <section class="lead" :aria-label="say('open')">
          <LeadFigure :label="say('open')" kind="count" :metric="now.open > 0 ? { state: 'ok', value: String(now.open) } : null" :statement="now.open > 0 ? null : say('nothingOpen')">
            <template v-if="now.waiting_since || now.may_be_more" #answer>
              <p v-if="now.waiting_since" class="note">{{ isolateFigures(say('since', { when: formatDateTime(now.waiting_since, locale) })) }}</p>
              <p v-if="now.may_be_more" class="note">{{ say('more') }}</p>
            </template>
          </LeadFigure>
          <FigureStrip v-if="now.open > 0" :figures="figures" />
        </section>

        <WorkforceRegion :title="say('next')" :subtitle="say('order')" :is-empty="() => now.next.length === 0" :empty="say('noNext')" framed>
          <DataTable :columns="nextColumns" :rows="now.next" row-key="order">
            <template #cell-title="{ row }"><OpenableName :to="pageOfOrder(row.order)"><bdi>{{ row.title ?? t('workforce.cost.numbered.order', { n: row.order }) }}</bdi></OpenableName></template>
            <template #cell-who="{ row }"><OpenableName v-if="row.deployment" :to="pageOfEmployee(row.deployment)"><bdi>{{ inLocale(row, 'employee', locale) }}</bdi></OpenableName><bdi v-else-if="row.person">{{ row.person }}</bdi><template v-else>{{ t('workforce.cost.waits.nobody') }}</template></template>
            <template #cell-stage="{ row }"><StateMark of="order" :state="row.stage" :why="row.said" /></template>
            <template #cell-priority="{ row }">{{ say(`priorities.${row.priority}`) }}</template>
            <template #cell-due_on="{ row }"><DueDay alone :on="row.due_on" :late="row.is_overdue" :none="t('workforce.cost.waits.noDue')" /></template>
          </DataTable>
        </WorkforceRegion>

        <WorkforceRegion :title="say('employees')" :is-empty="() => now.employees.length === 0" :empty="say('noEmployees')" framed>
          <DataTable :columns="columns" :rows="now.employees" row-key="deployment" :most="10">
            <template #cell-name="{ row }"><OpenableName :to="pageOfEmployee(row.deployment)"><bdi>{{ inLocale(row, 'name', locale) }}</bdi></OpenableName></template>
            <template #cell-state="{ row }"><StateMark of="deployment" :state="row.state" /></template>
            <template v-for="key in ['running', 'waiting']" :key="key" #[`cell-${key}`]="{ row }">{{ count(row[key]) }}</template>
            <template #cell-free="{ row }">{{ row.free > 0 ? count(row.free) : say('full') }}</template>
            <template #cell-skills="{ row }">{{ row.skills.length > 0 ? formatList(skillsOf(row), locale) : say('noSkills') }}</template>
          </DataTable>
        </WorkforceRegion>

        <WorkforceRegion v-if="stages.length > 0" :title="say('stages')" framed>
          <DataTable :columns="stageColumns" :rows="stages">
            <template #cell-stage="{ row }"><StateMark of="order" :state="row.stage" /></template>
            <template #cell-orders="{ row }">{{ count(row.orders) }}</template>
          </DataTable>
        </WorkforceRegion>
      </div>
    </ResourceState>
  </WorkforcePage>
</template>

<style scoped>
.parts { display: grid; gap: var(--space-5); }
.parts > * { min-width: 0; }
.lead { display: grid; gap: var(--space-3); }
.note { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
