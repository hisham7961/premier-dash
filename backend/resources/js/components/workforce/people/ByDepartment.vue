<script setup>
/* The same people and employees by department: who leads each, who stands over it, and who works in it. */
import { computed } from 'vue';
import StateMark from '../shared/StateMark.vue';
import WhoLine from '../shared/WhoLine.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    nodes: { type: Array, required: true },
    departments: { type: Array, required: true },
});

const { t, locale } = useI18n();
const word = (key) => t(`workforce.people.organisation.${key}`);
const byId = computed(() => Object.fromEntries(props.nodes.map((one) => [one.id, one])));
const names = computed(() => Object.fromEntries(props.departments.map((one) => [one.id, inLocale(one, 'name', locale.value)])));
const groups = computed(() => [...props.departments.map((one) => ({
    ...one, name: names.value[one.id], under: names.value[one.under] ?? null, over: byId.value[one.manager] ?? null,
    // Whoever leads it stands first.
    team: props.nodes.filter(({ department_id: of }) => of === one.id).sort((a, b) => (b.id === one.lead) - (a.id === one.lead)),
})), { id: null, name: word('noDepartment'), under: null, over: null, lead: null, team: props.nodes.filter(({ department_id: of }) => of === null) }].filter(({ id, team }) => id !== null || team.length > 0));
</script>

<template>
  <div class="groups">
    <section v-for="one in groups" :key="one.id ?? 'none'" class="group">
      <header>
        <h3><bdi>{{ one.name }}</bdi></h3>
        <p v-if="one.under"><bdi>{{ t('workforce.people.department.under') }} {{ one.under }}</bdi></p>
        <p v-if="one.over">{{ word('managedBy') }} <bdi>{{ inLocale(one.over, 'name', locale) }}</bdi></p>
      </header>
      <ul v-if="one.team.length > 0">
        <li v-for="who in one.team" :key="who.id"><WhoLine :who="{ ...who, department: null, department_ar: null }" :size="32" /><span v-if="who.id === one.lead" class="group__lead">{{ word('leads') }}</span><StateMark v-if="who.being === 'ai' && who.state !== 'active'" of="deployment" :state="who.state" /></li>
      </ul>
      <p v-else class="group__none">{{ word('nobodyHere') }}</p>
    </section>
  </div>
</template>

<style scoped>
.groups { columns: 2 250px; column-gap: var(--space-3); }
.group { min-width: 0; margin-block-end: var(--space-3); padding: var(--space-3); break-inside: avoid; border-radius: var(--corner-inner); background: var(--fill); }
.group header { padding-block-end: var(--space-1); }
.group h3 { margin: 0; font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-figure); }
.group header p, .group__lead, .group__none { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.group ul { margin: 0; padding: 0; list-style: none; }
.group li { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); padding-block: var(--space-1); }
.group li > :first-child { flex: 1 1 170px; }
@media (max-width: 640px) { .groups { columns: 1; } }
</style>
