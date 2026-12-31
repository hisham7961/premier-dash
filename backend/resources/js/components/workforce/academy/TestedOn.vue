<script setup>
/*
 * Every exercise of one employee round its face, by skill, as the last answers left them. A part leads to its exercise under it.
 * Beside it the skills it may use and those still to be shown.
 */
import { computed } from 'vue';
import SkillNames from './SkillNames.vue';
import TaskArc from '../../marks/TaskArc.vue';
import WhoFace from '../shared/WhoFace.vue';
import { useI18n } from '../../../i18n/index.js';
import { glide } from '../../../lib/motion.js';
import { whoOf } from '../../../lib/workforce/staff.js';

const props = defineProps({
    /** The answer of `GET academy/employees/{deployment}`. */
    one: { type: Object, required: true },
    missing: { type: Array, required: true },
});
const { t, locale } = useI18n();
const word = (key) => t(`workforce.academy.employee.${key}`);
const partOf = (group) => ({ key, title, last }) => ({ key, name: title[locale.value], state: last?.state.key ?? 'none', stateName: last?.state[locale.value] ?? word('last.none'), group });
const items = computed(() => [...props.one.skills.flatMap(({ skill, exercises }) => exercises.map(partOf(skill.key))), ...props.one.gates.map(partOf('gates'))]);
const open = (key) => {
    const row = document.getElementById(`ex-${key}`);
    row?.querySelector('details')?.setAttribute('open', '');
    row?.scrollIntoView({ block: 'center', behavior: glide() });
    row?.querySelector('summary')?.focus({ preventScroll: true });
};
</script>

<template>
  <div class="on">
    <TaskArc v-if="items.length > 0" class="on__arc" :label="word('exercises')" :items="items" :size="300" :thick="34" whole @pick="open"><WhoFace :who="whoOf(one.employee)" :size="150" /></TaskArc>
    <div class="on__says">
      <section><h3>{{ word('may') }}</h3><SkillNames v-if="one.holds.covers.length > 0" :skills="one.holds.covers" /><p v-else class="on__none">{{ word('nothingYet') }}</p></section>
      <section v-if="missing.length > 0"><h3>{{ word('not') }}</h3><SkillNames :skills="missing" open /></section>
      <slot />
    </div>
  </div>
</template>

<style scoped>
.on { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-5) var(--space-6); }
.on__arc { flex: 0 1 300px; }
.on__says { display: grid; flex: 1 1 14rem; align-content: center; gap: var(--space-4); min-width: 0; }
.on h3 { margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
/* That it may use none yet is the answer of the page, and as large as one. */
.on .on__none { margin: 0; font-size: var(--figure-middle); font-weight: var(--weight-lead); line-height: var(--leading-head); }
@media (max-width: 640px) { .on__arc { margin-inline: auto; max-inline-size: 260px; } }
</style>
