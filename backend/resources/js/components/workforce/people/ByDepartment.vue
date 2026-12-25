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
        <li v-for="who in one.team" :key="who.id"><WhoLine :who="who" :size="32" /><span v-if="who.id === one.lead" class="group__lead">{{ word('leads') }}</span><StateMark v-if="who.being === 'ai'" of="deployment" :state="who.state" /></li>
      </ul>
      <p v-else class="group__none">{{ word('nobodyHere') }}</p>
    </section>
  </div>
</template>

<style scoped>
.groups { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 320px), 1fr)); gap: 16px; align-items: start; }
.group { min-width: 0; border: 1px solid var(--border); border-radius: var(--radius-lg); background: var(--surface); overflow: hidden; }
.group header { padding: 12px 16px; border-block-end: 1px solid var(--border); background: var(--surface-sunken); }
.group h3 { margin: 0; font-size: 15px; line-height: 1.5; font-weight: 650; color: var(--text); }
.group header p { margin: 0; font-size: 12.5px; line-height: 1.6; color: var(--text-muted); }
.group ul { margin: 0; padding: 0; list-style: none; }
.group li { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 12px; padding: 10px 16px; }
.group li > :first-child { flex: 1 1 170px; }
.group li + li { border-block-start: 1px solid var(--border); }
.group__lead { font-size: 12.5px; font-weight: 600; color: var(--text-muted); }
.group__none { margin: 0; padding: 14px 16px; font-size: 13.5px; color: var(--text-muted); }
</style>
