<script setup>
/* What hangs on the plan: opportunities, findings and decisions by the theme, objective or work they belong to; its analyses; and the tasks given for it. */
import { computed } from 'vue';
import DecisionBar from '../DecisionBar.vue';
import ResourceState from '../../ResourceState.vue';
import RowList from '../../legal/RowList.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { analysisAt } from '../../../lib/strategy/plans.js';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';

const props = defineProps({
    plan: { type: Object, required: true },
    /** `usePlanForms`. */
    forms: { type: Object, required: true },
    /** Changes whenever something was done in a form, so that this is asked again. */
    turn: { type: Number, default: 0 },
});

const { t, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const word = (key, values) => t(`strategy.plans.links.${key}`, values);
const mayPrepare = computed(() => auth.can('strategy.prepare'));
const also = () => [props.plan.id, props.turn];
const links = useStrategyResource((ask) => ask(`/plans/${props.plan.id}/links`), { also });
const material = useStrategyResource((ask) => ask('/plan-material'), { ready: () => mayPrepare.value });
const analyses = useStrategyResource((ask) => ask('/analyses', { plan: props.plan.id }), { also: () => props.plan.id });
const tasks = useStrategyResource((ask) => ask(`/plans/${props.plan.id}/tasks`), { also });

/** As long as no part of the center has records that can hang here, nothing is offered that cannot be done. */
const canHang = computed(() => mayPrepare.value && (material.data.value?.data.can_hang.length ?? 0) > 0);
const items = computed(() => links.data.value?.data.items ?? []);
const nameOf = ({ item, item_key: key }) => items.value.find((one) => one.item === item && one.key === key)?.name ?? word('goneItem');
const hanging = computed(() => (links.data.value?.data.links ?? []).map((one) => ({
    key: one.id, one, name: one.record?.title ?? word('withheld'), to: one.record?.link ?? null, state: sentenceOf(one.role.label, locale.value), tone: { serves: 'positive', threatens: 'warning', led_to: 'info' }[one.role.value],
    about: [`${t(`strategy.plans.items.${one.item}`)}: ${asWritten(nameOf(one))}`, sentenceOf(one.record?.about, locale.value)].filter(Boolean), quote: one.because,
})));
const studied = computed(() => (analyses.data.value?.data ?? []).map((one) => ({ key: one.id, name: one.name, to: analysisAt(one.id), about: [sentenceOf(one.kind.label, locale.value)] })));
const given = computed(() => (tasks.data.value?.data ?? []).map((one) => ({
    key: one.id, name: one.title, state: word(`taskStates.${one.state}`), tone: one.state === 'done' ? 'positive' : 'info',
    about: [one.assigned_to?.name ?? one.assigned_to ? word('taskFor', { name: asWritten(one.assigned_to?.name ?? one.assigned_to) }) : word('taskForNobody'), one.target_on ? word('taskDue', { day: formatDate(one.target_on, locale.value) }) : null].filter(Boolean),
})));
/** What has nothing yet is said in one line for all of it. */
const nothing = computed(() => [[links, hanging.value, canHang.value ? 'none' : 'noneYet'], [analyses, studied.value, 'noAnalyses'], [tasks, given.value, 'noTasks']].filter(([read, rows]) => read.data.value && rows.length === 0).map(([, , key]) => word(key)));
const takeOff = computed(() => [{ key: 'off', label: word('takeOff'), body: word('takeOffBody'), said: word('takenOff') }]);
/** What does not come says which of the two it is. */
const hasFailed = ({ state }) => ['error', 'offline', 'forbidden'].includes(state.value);
</script>

<template>
  <Tile :title="word('title')" :wide="12">
    <template v-if="canHang" #acts><UiButton size="sm" :loading="forms.dialog.opening.value === 'link'" @click="forms.link(items)">{{ word('add') }}</UiButton></template>
    <p class="links__none">{{ word('subtitle') }}</p>
    <ResourceState :resource="links" :rows="3">
      <RowList v-if="hanging.length > 0" :rows="hanging">
        <template v-if="mayPrepare" #acts="{ row }"><DecisionBar :acts="takeOff" :act="() => center.delete(`/plans/${plan.id}/links/${row.one.id}`)" :about="row.name" @done="links.load()" /></template>
      </RowList>
    </ResourceState>
    <section v-if="studied.length > 0 || analyses.state.value !== 'ready'"><h3 v-if="studied.length > 0 || hasFailed(analyses)">{{ word('analyses') }}</h3><ResourceState :resource="analyses" :rows="2"><RowList v-if="studied.length > 0" :rows="studied" /></ResourceState></section>
    <section v-if="given.length > 0 || tasks.state.value !== 'ready'"><h3 v-if="given.length > 0 || hasFailed(tasks)">{{ word('tasks') }}</h3><ResourceState :resource="tasks" :rows="2"><RowList v-if="given.length > 0" :rows="given" /></ResourceState></section>
    <p v-if="nothing.length > 0" class="links__none">{{ nothing.join(' ') }}</p>
  </Tile>
</template>

<style scoped>
.links__none { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
h3 { margin: var(--space-4) 0 var(--space-2); font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-name); }
.links__none + .links__none { margin-block-start: var(--space-3); }
</style>
