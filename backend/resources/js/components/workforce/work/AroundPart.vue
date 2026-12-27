<script setup>
/* The work around one piece of it: what it is a part of, its parts, what it waits for and what waits for it. */
import { computed } from 'vue';
import FirstFew from '../../FirstFew.vue';
import OrderRow from '../shared/OrderRow.vue';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ order: { type: Object, required: true } });

const { t } = useI18n();
const groups = computed(() => [['parent', props.order.parent ? [props.order.parent] : []], ['needs', props.order.needs], ['children', props.order.children], ['holds_up', props.order.holds_up]].filter(([, rows]) => rows.length > 0));
const told = (one) => ({ ...one, noSteps: one.steps_known === null, ...(one.is_closed_to_you ? { title: t('workforce.work.closedTitle') } : {}) });
</script>

<template>
  <div class="around">
    <section v-for="[name, rows] in groups" :key="name">
      <h3>{{ t(`workforce.work.around.${name}`) }}</h3>
      <FirstFew v-slot="{ rows: shown }" :rows="rows" :most="6"><ul><OrderRow v-for="one in shown" :key="one.id" :order="told(one)" compact /></ul></FirstFew>
    </section>
  </div>
</template>

<style scoped>
.around { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
.around h3 { margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: 500; color: var(--text-muted); }
.around ul { list-style: none; margin: 0; padding: var(--space-1) var(--space-4); background: var(--surface); border-radius: var(--radius-lg); }
</style>
