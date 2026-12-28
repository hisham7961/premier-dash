<script setup>
/* What hangs on the plan: opportunities, findings and decisions by the theme, objective or work they belong to; its analyses; and the tasks given for it. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import DecisionBar from '../DecisionBar.vue';
import RowList from '../../legal/RowList.vue';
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
const takeOff = computed(() => [{ key: 'off', label: word('takeOff'), body: word('takeOffBody'), said: word('takenOff') }]);
</script>

<template>
  <div class="links">
    <CenterRegion :title="word('title')" :subtitle="word('subtitle')" :resource="links" :is-empty="() => hanging.length === 0" :empty="word(canHang ? 'none' : 'noneYet')">
      <template v-if="canHang" #actions><UiButton size="sm" :loading="forms.dialog.opening.value === 'link'" @click="forms.link(items)">{{ word('add') }}</UiButton></template>
      <RowList :rows="hanging">
        <template v-if="mayPrepare" #acts="{ row }"><DecisionBar :acts="takeOff" :act="() => center.delete(`/plans/${plan.id}/links/${row.one.id}`)" @done="links.load()" /></template>
      </RowList>
    </CenterRegion>
    <CenterRegion :title="word('analyses')" :resource="analyses" :is-empty="() => studied.length === 0" :empty="word('noAnalyses')"><RowList :rows="studied" /></CenterRegion>
    <CenterRegion :title="word('tasks')" :resource="tasks" :is-empty="() => given.length === 0" :empty="word('noTasks')"><RowList :rows="given" /></CenterRegion>
  </div>
</template>

<style scoped>
.links { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
</style>
