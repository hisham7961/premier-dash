<script setup>
/* The work around one piece of it: what it is a part of, its parts, what it waits for and what waits for it. */
import { computed } from 'vue';
import FirstFew from '../../FirstFew.vue';
import LineRows from '../shared/LineRows.vue';
import OrderRow from '../shared/OrderRow.vue';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ order: { type: Object, required: true } });

const { t } = useI18n();
/** A part that this work also waits for stands once, under a name that says both. */
const groups = computed(() => {
    const { parent, needs, children, holds_up } = props.order;
    const both = children.filter(({ id }) => needs.some((one) => one.id === id));
    const apart = (rows) => rows.filter(({ id }) => !both.some((one) => one.id === id));

    return [['parent', parent ? [parent] : []], ['awaited', both], ['needs', apart(needs)], ['children', apart(children)], ['holds_up', holds_up]].filter(([, rows]) => rows.length > 0);
});
const told = (one) => ({ ...one, noSteps: one.steps_known === null, ...(one.is_closed_to_you ? { title: t('workforce.work.closedTitle') } : {}) });
</script>

<template>
  <div class="around">
    <section v-for="[name, rows] in groups" :key="name">
      <h3>{{ t(`workforce.work.around.${name}`) }}</h3>
      <FirstFew v-slot="{ rows: shown }" :rows="rows" :most="6"><LineRows :label="t(`workforce.work.around.${name}`)"><OrderRow v-for="one in shown" :key="one.id" :order="told(one)" /></LineRows></FirstFew>
    </section>
  </div>
</template>

<style scoped>
.around { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
.around h3 { margin: 0; font-size: var(--type-1); font-weight: 500; color: var(--text-3); }
</style>
