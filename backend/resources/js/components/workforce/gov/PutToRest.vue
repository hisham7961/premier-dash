<script setup>
/*
 * What can be put to rest here, by how far it reaches: a band for each, from every office to one piece of work, each shorter than the one it
 * lies in. Paying for work reaches across them and stands apart. Which one is chosen in the dialog, that says what it would do.
 */
import { computed } from 'vue';
import StateBlock from '../../StateBlock.vue';
import LeadArea from '../../layout/LeadArea.vue';
import UiButton from '../../UiButton.vue';
import { formatList } from '../../../lib/format.js';
import { nameOf } from '../../../lib/workforce/gov.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const props = defineProps({
    /** The scopes this reader may put to rest. */
    may: { type: Array, required: true },
    standing: { type: Array, required: true },
    /** Whether this reader may stop every office at once. */
    all: Boolean,
});
/** `put(scope, kind, choices)` */
defineEmits(['put']);

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.gov.emergency.${key}`, values);
const LISTS = { department: 'departments', employee: 'employees', run: 'runs' };
const targets = useWorkforceResource((ask) => ask('/emergency/targets'), { ready: () => Object.keys(LISTS).some((scope) => props.may.includes(scope)), also: () => props.standing.map(({ id }) => id).join() });
const rests = (scope, id = null) => props.standing.some((one) => one.scope.key === scope && (id === null || one.about?.id === id));
const isStopped = computed(() => props.standing.some((one) => one.scope.key === 'office' && one.kind.key === 'stop'));

const calledOf = (one) => nameOf(one, locale.value) ?? one.title ?? word('kept', { n: String(one.id) });
const rows = computed(() => ['office', 'department', 'employee', 'run', 'budget'].filter((scope) => props.may.includes(scope)).map((scope) => {
    const all = LISTS[scope] ? (targets.data.value?.data[LISTS[scope]] ?? null) : null;
    const choices = all?.filter((one) => !rests(scope, one.id)).map((one) => ({ value: one.id, label: calledOf(one) })) ?? null;

    return { scope, choices, isNamed: !LISTS[scope], isEmpty: choices?.length === 0, rests: !LISTS[scope] && rests(scope) };
}));
/** Of what there is none now, that is said once and by name, and no row stands for it. */
const here = computed(() => rows.value.filter(({ isEmpty }) => !isEmpty));
const without = computed(() => rows.value.filter(({ isEmpty }) => isEmpty));
</script>

<template>
  <LeadArea :label="word('put')" :statement="word('putLead')" form="step" stacked>
    <template #change>{{ word('putNote') }}</template>
    <ul class="reach">
      <li v-if="all" class="reach__band">
        <div><h3>{{ word('everything') }}</h3><p>{{ word('everythingNote') }}</p></div>
        <div class="reach__acts"><UiButton size="sm" variant="danger" @click="$emit('put', 'everything', 'stop')">{{ word('stopEverything') }}</UiButton></div>
      </li>
      <li v-for="(one, n) in here" :key="one.scope" class="reach__band" :class="{ 'reach__band--apart': one.scope === 'budget' }" :style="{ '--in': one.scope === 'budget' ? 0 : n + (all ? 1 : 0) }">
        <div><h3>{{ word(`scopes.${one.scope}.name`) }}</h3><p>{{ word(`scopes.${one.scope}.says`) }}</p></div>
        <div class="reach__acts">
          <p v-if="one.rests && (one.scope !== 'office' || isStopped)">{{ word('restsAlready') }}</p>
          <UiButton v-else-if="!one.rests && (one.isNamed || one.choices)" size="sm" @click="$emit('put', one.scope, 'pause', one.choices)">{{ word(`scopes.${one.scope}.act`) }}</UiButton>
          <UiButton v-if="one.scope === 'office' && !isStopped" size="sm" variant="danger" @click="$emit('put', 'office', 'stop')">{{ word('stopOffice') }}</UiButton>
        </div>
      </li>
    </ul>
    <!-- Without their names no department, employee or piece of work can be put to rest: that is said, with the way to ask again. -->
    <StateBlock v-if="targets.data.value === null && ['error', 'offline', 'forbidden'].includes(targets.state.value)" :state="targets.state.value" @retry="targets.load()" />
    <p v-if="without.length > 0" class="reach__without">{{ without.length === 1 ? word(`scopes.${without[0].scope}.none`) : word('noneOf', { names: formatList(without.map(({ scope }) => word(`scopes.${scope}.name`)), locale) }) }}</p>
    <template #beside="{ grips }"><slot name="beside" :grips="grips" /></template>
  </LeadArea>
</template>

<style scoped>
.reach { display: grid; gap: var(--space-2); inline-size: 100%; margin: 0; padding: 0; list-style: none; container-type: inline-size; }
.reach__band { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: var(--space-2) var(--space-4); align-items: center; min-block-size: 72px; margin-inline-start: calc(var(--in, 0) * 6%); padding: var(--space-3) var(--space-4); background: var(--up); border-radius: var(--corner-inner); }
.reach__band--apart { margin-block-start: var(--space-3); background: none; border: 1px dashed var(--edge); }
.reach h3 { margin: 0; font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-name); }
.reach p, .reach__without { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.reach__acts { display: flex; flex-wrap: wrap; justify-content: end; gap: var(--space-2); }
@container (max-width: 560px) { .reach__band { grid-template-columns: minmax(0, 1fr); margin-inline-start: calc(var(--in, 0) * 3%); } .reach__acts { justify-content: start; } }
</style>
