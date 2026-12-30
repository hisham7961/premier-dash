<script setup>
/* What can be put to rest here, from the whole office to one piece of work. Which one is chosen in the dialog, that says what it would do. */
import { computed } from 'vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import UiButton from '../../UiButton.vue';
import { formatList } from '../../../lib/format.js';
import { nameOf } from '../../../lib/workforce/gov.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const props = defineProps({
    /** The scopes this reader may put to rest. */
    may: { type: Array, required: true },
    standing: { type: Array, required: true },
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
  <WorkforceRegion :title="word('put')" :subtitle="word('putNote')">
    <ul class="scopes">
      <li v-for="one in here" :key="one.scope">
        <div><h3>{{ word(`scopes.${one.scope}.name`) }}</h3><p>{{ word(`scopes.${one.scope}.says`) }}</p></div>
        <div class="scopes__acts">
          <p v-if="one.rests && (one.scope !== 'office' || isStopped)" class="scopes__none">{{ word('restsAlready') }}</p>
          <UiButton v-else-if="!one.rests && (one.isNamed || one.choices)" size="sm" @click="$emit('put', one.scope, 'pause', one.choices)">{{ word(`scopes.${one.scope}.act`) }}</UiButton>
          <UiButton v-if="one.scope === 'office' && !isStopped" size="sm" variant="danger" @click="$emit('put', 'office', 'stop')">{{ word('stopOffice') }}</UiButton>
        </div>
      </li>
    </ul>
    <p v-if="without.length > 0" class="scopes__without">{{ without.length === 1 ? word(`scopes.${without[0].scope}.none`) : word('noneOf', { names: formatList(without.map(({ scope }) => word(`scopes.${scope}.name`)), locale) }) }}</p>
  </WorkforceRegion>
</template>

<style scoped>
.scopes { margin: 0; padding: 0; list-style: none; }
.scopes > li { display: grid; gap: var(--space-2) var(--space-5); align-items: center; padding: var(--space-3) 0; }
.scopes h3 { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); }
.scopes p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.scopes__without { margin: 0; padding-block-start: var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.scopes__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
@media (min-width: 760px) { .scopes > li { grid-template-columns: minmax(0, 1fr) auto; } .scopes__acts { justify-content: flex-end; } }
</style>
