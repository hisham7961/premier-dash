<script setup>
/*
 * How much lies open in an office and who has room for it: the open tasks lead, a disc each at the stage it stands in, with the late ones beside
 * them in coral and those that wait for money under these in amber. Then what comes next, the most pressing first, and every AI employee under
 * how many tasks more each of them takes.
 */
import { computed } from 'vue';
import CostTabs from '../../../components/workforce/cost/CostTabs.vue';
import DotCount from '../../../components/layout/DotCount.vue';
import FigureText from '../../../components/ui/FigureText.vue';
import LeadArea from '../../../components/layout/LeadArea.vue';
import LineRows from '../../../components/workforce/shared/LineRows.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import OpenableName from '../../../components/OpenableName.vue';
import OrderRow from '../../../components/workforce/shared/OrderRow.vue';
import DueDay from '../../../components/workforce/shared/DueDay.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RoomOfEach from '../../../components/workforce/cost/RoomOfEach.vue';
import StateMark from '../../../components/workforce/shared/StateMark.vue';
import StagesDrawn from '../../../components/workforce/cost/StagesDrawn.vue';
import Tile from '../../../components/layout/Tile.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { pageOfEmployee, pageOfOrder } from '../../../lib/workforce/cost.js';
import { toldAs } from '../../../lib/workforce/states.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, tn, locale } = useI18n();
const say = (key, words) => t(`workforce.cost.load.${key}`, words);
const load = useWorkforceResource((ask) => ask('/costs/load'));
const now = computed(() => load.data.value?.data ?? null);
const counted = (value) => ({ state: 'ok', value: String(value) });
const waitsForMoney = computed(() => now.value.waits_for_a_budget_in_all > 0);
const next = computed(() => now.value.next.map((row) => ({
    id: row.order, title: row.title ?? t('workforce.cost.numbered.order', { n: row.order }), to: pageOfOrder(row.order), stage: row.stage, why: row.said, priority: row.priority, due: row.due_on, is_overdue: row.is_overdue,
    who: row.deployment ? { id: `d${row.deployment}`, being: 'ai', name: row.employee, name_ar: row.employee_ar, to: pageOfEmployee(row.deployment) } : row.person ? { id: `u${row.order}`, being: 'human', name: row.person } : null,
})));
/** What stands in the queue and what waits for something else are read apart, each in its order, and the word is said once over them. */
const groups = computed(() => [...new Set(next.value.map(({ stage }) => stage))].map((stage) => ({ stage, word: t(`workforce.parts.states.order.${toldAs('order', stage).key}`), rows: next.value.filter((row) => row.stage === stage) })).map((group) => ({ ...group, held: Math.max(group.rows.length, now.value.by_stage[group.stage] ?? 0) })));
/** Of what is late only what still waits to begin is named by the answer. */
const late = computed(() => next.value.filter((row) => row.is_overdue));
/** The others have begun, which is known where all that wait to begin are there. */
const begun = computed(() => (next.value.length === now.value.waiting ? now.value.overdue - late.value.length : 0));
</script>

<template>
  <WorkforcePage parted :title="t('workforce.cost.pages.load')" :subtitle="say('subtitle')">
    <CostTabs />
    <ResourceState :resource="load" :rows="6">
      <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" form="step" :rows="[300, 260]" @retry="again" /></template>
      <NothingYet v-if="now && now.open === 0 && now.employees.length === 0" shape="columns" :text="`${say('nothingOpen')}.`" :means="[say('noEmployees'), now.may_be_more ? say('more') : null].filter(Boolean).join(' ')"><OpenableLink to="/workforce/studio">{{ t('workforce.office.toStudio') }}</OpenableLink></NothingYet>
      <div v-else-if="now" class="parts">
        <LeadArea :label="say('open')" :metric="now.open > 0 ? counted(now.open) : null" :statement="now.open > 0 ? null : say('nothingOpen')" kind="count" form="step" stacked>
          <template v-if="now.waiting_since || now.may_be_more" #change>
            <p v-if="now.waiting_since" class="note">{{ isolateFigures(say('since', { when: formatDateTime(now.waiting_since, locale) })) }}</p>
            <p v-if="now.may_be_more" class="note">{{ say('more') }}</p>
          </template>
          <StagesDrawn v-if="now.open > 0" :stages="now.by_stage" />
          <template v-if="now.overdue > 0 || waitsForMoney" #beside="{ grips }">
            <Tile v-if="now.overdue === 0" hue="amber" :title="say('forMoney')" to="/workforce/costs" :grips="grips"><p class="late__n"><FigureText :metric="counted(now.waits_for_a_budget_in_all)" kind="count" /></p><DotCount :count="now.waits_for_a_budget_in_all" :large="3" /></Tile>
            <Tile v-else hue="coral" :title="say('overdue')" :grips="grips">
              <p class="late__n"><FigureText :metric="counted(now.overdue)" kind="count" /></p>
              <p class="late__discs" aria-hidden="true"><i v-for="n in Math.min(24, now.overdue)" :key="n" /></p>
              <ul v-if="late.length > 0" class="late">
                <li v-for="row in late.slice(0, 3)" :key="row.id"><OpenableName :to="row.to"><bdi>{{ row.title }}</bdi></OpenableName> <DueDay :on="row.due" late /></li>
              </ul>
              <p v-if="begun > 0" class="late__all"><OpenableName to="/workforce/work?as=list">{{ tn('workforce.cost.load.lateBegun', begun, { n: formatNumber(begun, { locale }) }) }}</OpenableName></p>
            </Tile>
          </template>
          <template v-if="now.overdue > 0 && waitsForMoney" #others>
            <Tile hue="amber" :title="say('forMoney')" to="/workforce/costs"><p class="late__n"><FigureText :metric="counted(now.waits_for_a_budget_in_all)" kind="count" /></p><DotCount :count="now.waits_for_a_budget_in_all" :lines="2" /></Tile>
          </template>
        </LeadArea>

        <Tile :title="say('next')" :period="now.waiting > 0 ? tn('workforce.cost.load.nWaiting', now.waiting, { n: formatNumber(now.waiting, { locale }) }) : null">
          <p v-if="next.length === 0" class="note">{{ say('noNext') }}</p>
          <template v-else><div class="next"><section v-for="group in groups" :key="group.stage" :aria-label="group.word">
            <h3 class="next__head"><StateMark of="order" :state="group.stage" /> <b>{{ formatNumber(group.held, { locale }) }}</b></h3>
            <LineRows :label="group.word"><OrderRow v-for="row in group.rows" :key="row.id" :order="row" :usual="{ stage: group.stage }" /></LineRows>
          </section></div><p class="note note--foot">{{ say('order') }}</p></template>
        </Tile>

        <Tile :title="say('employees')">
          <p v-if="now.employees.length === 0" class="note">{{ say('noEmployees') }}</p>
          <RoomOfEach v-else :employees="now.employees" />
        </Tile>
      </div>
    </ResourceState>
  </WorkforcePage>
</template>

<style scoped>
.parts { display: flex; flex-direction: column; gap: var(--space-4); }
.parts > * { min-width: 0; }
.note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.note--foot { margin-block-start: var(--space-3); }
.next { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 340px), 1fr)); gap: var(--space-5) var(--space-7); align-items: start; }
.next__head { display: flex; align-items: center; gap: var(--space-3); margin: 0 0 var(--space-1); font-size: var(--type-1); }
.next__head b { font-size: var(--type-3); font-weight: var(--weight-figure); }
.late__n { margin: 0; font-size: var(--type-7); line-height: var(--leading-tight); font-weight: var(--weight-lead); }
.late__discs { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: var(--space-3) 0 var(--space-4); }
.late__discs i { inline-size: 24px; block-size: 24px; border-radius: var(--corner-pill); background: currentColor; }
.late__all { margin: var(--space-3) 0 0; font-size: var(--type-2); }
.late { display: grid; gap: var(--space-3); margin: auto 0 0; padding: 0; list-style: none; font-size: var(--type-2); }
.late li { display: grid; padding-block-start: var(--space-2); border-block-start: 1px solid currentColor; }
</style>
